<?php
declare(strict_types=1);

namespace AvadaMcp\Avada;

use InvalidArgumentException;
use RuntimeException;

/**
 * Immutable, byte-oriented shortcode document. This is an internal preview
 * engine, not a WordPress shortcode evaluator, HTML parser or write API.
 *
 * A source partition preserves text, comments, whitespace, exact attributes,
 * escaped syntax and unknown tags. A second pass links balanced tag pairs.
 * Ambiguous documents are readable but not editable. Only explicitly supplied
 * editable tags and explicitly supplied attribute names may be patched.
 */
final class LosslessDocument {
    private const MAX_BYTES = 2_000_000;
    private const MAX_TOKENS = 20_000;
    private const MAX_DEPTH = 128;

    private string $source;
    private array $tokens = [];
    private array $diagnostics = [];
    private array $editable;
    private array $standalone;
    private bool $complete = true;

    /**
     * @param array<string,list<string>> $editable Explicit tag => attribute allowlist.
     * @param list<string> $standalone Explicitly known bare, non-enclosing tags.
     */
    public static function parse(string $source, array $editable = [], array $standalone = []): self {
        if (strlen($source) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Source exceeds parser size limit.');
        }
        return new self($source, $editable, $standalone);
    }

    private function __construct(string $source, array $editable, array $standalone) {
        $this->source = $source;
        $this->editable = $editable;
        $this->standalone = array_fill_keys($standalone, true);
        $this->scan();
        $this->link();
    }

    public function hash(): string {
        return hash('sha256', $this->source);
    }

    public function serialize(): string {
        return implode('', array_column($this->tokens, 'raw'));
    }

    /** Flat source-order spans. Start inclusive, end exclusive; byte offsets. */
    public function tokens(): array {
        return $this->tokens;
    }

    public function diagnostics(): array {
        return $this->diagnostics;
    }

    public function is_editable(): bool {
        return $this->complete && $this->diagnostics === [];
    }

    private function issue(string $code, int $offset): void {
        if (count($this->diagnostics) < 100) {
            $this->diagnostics[] = ['code' => $code, 'offset' => $offset];
        }
    }

    private function add(string $kind, int $start, int $end, array $data = []): void {
        if ($start === $end) {
            return;
        }
        $this->tokens[] = $data + [
            'kind' => $kind, 'start' => $start, 'end' => $end,
            'raw' => substr($this->source, $start, $end - $start),
        ];
    }

    private function scan(): void {
        $s = $this->source;
        $n = strlen($s);
        $i = 0;
        $raw_start = 0;
        while ($i < $n) {
            if (count($this->tokens) >= self::MAX_TOKENS - 2) {
                $this->complete = false;
                $this->issue('token_limit', $i);
                break;
            }
            // Skip ordinary text quickly. Markup and shortcode candidates need
            // individual inspection; none of the skipped bytes are discarded.
            $i += strcspn($s, '[<', $i);
            if ($i >= $n) {
                break;
            }
            if ($s[$i] === '<') {
                $end = $this->markup_end($i);
                if ($end !== null) {
                    $i = $end;
                } else {
                    ++$i;
                }
                continue;
            }

            // Simple escaped shortcode: [[name ...]].
            // More complex escaped enclosing syntax is preserved but blocks edits.
            if (substr($s, $i, 2) === '[[') {
                $end = strpos($s, ']]', $i + 2);
                $this->add('raw', $raw_start, $i);
                if ($end === false) {
                    $this->issue('ambiguous_escape', $i);
                    $this->add('raw', $i, $n);
                    $raw_start = $n;
                    $i = $n;
                    break;
                }
                $interior = substr($s, $i + 2, $end - $i - 2);
                if (strpos($interior, '[') !== false || strpos($interior, ']') !== false) {
                    $this->issue('ambiguous_escape', $i);
                }
                $i2 = $end + 2;
                $this->add('escaped', $i, $i2);
                $i = $raw_start = $i2;
                continue;
            }

            // Recognize the broad WordPress shortcode name character class, including
            // punctuation and Unicode names. Unknown shortcode
            // candidates cannot silently become editable.
            if (!preg_match('/\G\[(\/?)([^\x00-\x20<>&\/\[\]=]+)(?=[\s\/\]])/', $s, $m, 0, $i)) {
                ++$i;
                continue;
            }
            $tag = $m[2];
            $closing = $m[1] === '/';
            $attr_start = $i + strlen($m[0]);
            $end = $this->bracket_end($attr_start, $i);
            if ($end === null) {
                $this->issue('unterminated_shortcode', $i);
                // Keep the rest as raw and reject any edits.
                break;
            }
            $body = substr($s, $attr_start, $end - $attr_start - 1);
            $trimmed = rtrim($body);
            $self_closing = !$closing && $trimmed !== '' && substr($trimmed, -1) === '/';
            if ($closing && trim($body) !== '') {
                $this->issue('invalid_close', $i);
            }
            if ($self_closing) {
                $body = substr($trimmed, 0, -1);
            }
            $this->add('raw', $raw_start, $i);
            $kind = $closing ? 'close' : ($self_closing || isset($this->standalone[$tag]) ? 'single' : 'open');
            $this->add($kind, $i, $end, [
                'tag' => $tag,
                'attribute_source' => $closing ? '' : $body,
                'attribute_start' => $attr_start,
                'explicit_self_closing' => $self_closing,
                'parent' => null,
                'pair' => null,
                'targetable' => false,
            ]);
            $i = $raw_start = $end;
        }
        $this->add('raw', $raw_start, $n);
    }

    /**
     * Do not treat shortcode-like bytes in HTML attributes, comments or
     * script/style/pre/code/textarea bodies as editable builder elements.
     */
    private function markup_end(int $start): ?int {
        $s = $this->source;
        $n = strlen($s);
        if (substr($s, $start, 4) === '<!--') {
            $end = strpos($s, '-->', $start + 4);
            if ($end === false) {
                $this->issue('unterminated_comment', $start);
                return $n;
            }
            return $end + 3;
        }
        if (!preg_match('/\G<(\/?)([A-Za-z][A-Za-z0-9:_-]*)(?=[\s\/>])/', $s, $m, 0, $start)) {
            // Declarations/processing instructions can hide bracket syntax;
            // handle conservatively rather than attempting to interpret them.
            if (substr($s, $start, 2) === '<!' || substr($s, $start, 2) === '<?') {
                $end = strpos($s, '>', $start + 2);
                $this->issue('opaque_markup_declaration', $start);
                return $end === false ? $n : $end + 1;
            }
            return null;
        }
        $quote = null;
        $end = null;
        for ($j = $start + strlen($m[0]); $j < $n; ++$j) {
            $c = $s[$j];
            if ($quote !== null) {
                if ($c === $quote) {
                    $quote = null;
                }
            } elseif ($c === '"' || $c === "'") {
                $quote = $c;
            } elseif ($c === '>') {
                $end = $j + 1;
                break;
            } elseif ($c === '<') {
                $this->issue('ambiguous_markup', $start);
                return $n;
            }
        }
        if ($end === null) {
            $this->issue('unterminated_markup', $start);
            return $n;
        }
        $tag = strtolower($m[2]);
        if ($m[1] === '' && in_array($tag, ['script', 'style', 'pre', 'code', 'textarea'], true)) {
            if (preg_match('~</' . preg_quote($tag, '~') . '\s*>~i', $s, $close, PREG_OFFSET_CAPTURE, $end)) {
                return $close[0][1] + strlen($close[0][0]);
            }
            $this->issue('unterminated_opaque_markup', $start);
            return $n;
        }
        return $end;
    }

    /**
     * Retain quoted bracket content byte-for-byte, but mark it ambiguous:
     * WordPress shortcode evaluation need not agree with quote-aware lexing.
     */
    private function bracket_end(int $start, int $tag_start): ?int {
        $s = $this->source;
        $n = strlen($s);
        $quote = null;
        for ($i = $start; $i < $n; ++$i) {
            $c = $s[$i];
            if ($quote !== null) {
                if ($c === $quote) {
                    $quote = null;
                } elseif ($c === '[' || $c === ']') {
                    $this->issue('bracket_in_attribute', $tag_start);
                } elseif ($c === '\\') {
                    $this->issue('backslash_in_attribute', $tag_start);
                }
            } elseif ($c === '"' || $c === "'") {
                $quote = $c;
            } elseif ($c === ']') {
                return $i + 1;
            } elseif ($c === '[') {
                $this->issue('nested_open_bracket', $tag_start);
                return null;
            }
        }
        return null;
    }

    private function link(): void {
        $stack = [];
        $unknown_depth = 0;
        foreach ($this->tokens as $i => $token) {
            $kind = $token['kind'];
            if (!in_array($kind, ['open', 'single', 'close'], true)) {
                continue;
            }
            $tag = $token['tag'];
            $known = isset($this->editable[$tag]);
            $parent = $stack === [] ? null : $stack[count($stack) - 1];
            $this->tokens[$i]['parent'] = $parent;

            if ($kind === 'close') {
                if ($parent === null || $this->tokens[$parent]['tag'] !== $tag) {
                    $this->issue('unmatched_or_crossed_close', $token['start']);
                    continue;
                }
                array_pop($stack);
                $this->tokens[$i]['pair'] = $parent;
                $this->tokens[$parent]['pair'] = $i;
                $this->tokens[$i]['parent'] = $this->tokens[$parent]['parent'];
                if (!$known) {
                    --$unknown_depth;
                }
                continue;
            }

            $this->tokens[$i]['targetable'] = $known && $unknown_depth === 0;
            if ($kind === 'open') {
                $stack[] = $i;
                if (!$known) {
                    ++$unknown_depth;
                }
                if (count($stack) > self::MAX_DEPTH) {
                    $this->issue('depth_limit', $token['start']);
                    $this->complete = false;
                    break;
                }
            }
        }
        foreach ($stack as $i) {
            $this->issue('unclosed_shortcode', $this->tokens[$i]['start']);
        }
    }

    /**
     * Parse only simple named attributes. Reject positional, duplicate,
     * malformed or backslash-containing attributes rather than normalize them.
     * Values are returned with their original quote wrapper and byte span.
     */
    private function attributes(array $token): array {
        $s = $token['attribute_source'];
        if (str_contains($token['raw'], "\0")) {
            throw new RuntimeException('Cannot edit a tag containing a null byte.');
        }
        $n = strlen($s);
        $i = 0;
        $out = [];
        $pattern = "~\\G\\s+([A-Za-z0-9_-]+)\\s*=\\s*(?:\"([^\"]*)\"|'([^']*)'|([^\\s'\"=<>\\x60]+))~";
        while ($i < $n) {
            if (strspn($s, " \t\r\n\v\f", $i) === $n - $i) {
                break;
            }
            if (!preg_match($pattern, $s, $m, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL, $i)) {
                throw new RuntimeException('Cannot edit a tag with ambiguous attributes.');
            }
            $name = strtolower($m[1][0]);
            if (isset($out[$name])) {
                throw new RuntimeException('Cannot edit duplicate attributes.');
            }
            $group = $m[2][0] !== null ? 2 : ($m[3][0] !== null ? 3 : 4);
            $value = $m[$group][0];
            if (strpbrk($value, "[]\\") !== false) {
                throw new RuntimeException('Cannot edit ambiguous attribute encoding.');
            }
            $offset = $token['attribute_start'] + $m[$group][1];
            $out[$name] = [
                'start' => $offset, 'end' => $offset + strlen($value),
                'quote' => $group === 2 ? '"' : ($group === 3 ? "'" : ''),
            ];
            $i += strlen($m[0][0]);
        }
        return $out;
    }

    /** WordPress treats these Unicode spaces as attribute separators. */
    public static function protected_context(string $raw, bool $inspectBinding = false): bool {
        $raw = str_replace(["\xc2\xa0", "\xe2\x80\x8b"], ' ', $raw);
        return strpbrk($raw,'{}') !== false ||
            preg_match('/(?:^|\s)(?:[a-z0-9_-]*global[a-z0-9_-]*|library_id|template_id|element_id)\s*=/i',$raw) ||
            (!$inspectBinding && preg_match('/(?:^|\s)(?:dynamic_params|dynamic_data)\s*=/i',$raw));
    }

    /** Read exact attribute value spans on an approved original token. */
    public function attribute_spans(int $offset):array {
        if(!$this->is_editable()){throw new RuntimeException('Ambiguous document.');}
        foreach($this->tokens as $token){
            if($token['start']===$offset&&($token['targetable']??false)&&in_array($token['kind'],['open','single'],true)){
                return $this->attributes($token);
            }
        }
        throw new RuntimeException('Unapproved element offset.');
    }

    /** Only static design literals or the one reviewed native binding. */
    private function validate_addition(int $index, array $spans, string $name, string $value): void {
        if ($name === 'dynamic_params') {
            $token = $this->tokens[$index];
            if ($token['kind'] !== 'open' || $token['pair'] !== $index + 2 ||
                $this->tokens[$index + 1]['kind'] !== 'raw' || $value !== DynamicBindings::encodePostTitle()) {
                throw new InvalidArgumentException('Unsupported dynamic binding.');
            }
            $attrs = [];
            foreach ($spans as $key => $span) {
                $attrs[$key] = substr($this->source, $span['start'], $span['end'] - $span['start']);
            }
            if (!DynamicBindings::canBindPostTitle($token['tag'], $attrs, $this->tokens[$index + 1]['raw'])) {
                throw new RuntimeException('Element cannot safely accept a dynamic binding.');
            }
            return;
        }
        if (!preg_match('/^(?:[a-z0-9_.-]+%?|#[a-f0-9]{3,8}|var\(--awb-color[0-9]{1,4}\)|rgba?\([0-9., ]+\))$/iD', $value)) {
            throw new InvalidArgumentException('Unsupported inserted attribute literal.');
        }
    }

    /**
     * Replace existing values by default. Only an explicit add with insertion
     * enabled may append an absent, approved attribute. The caller validates
     * design values against the native schema. All offsets refer to the same
     * original source, which remains immutable.
     *
     * @param list<array{offset:int,attribute:string,value:string,op?:'replace'|'add'}> $edits
     */
    public function preview_attributes(string $hash, array $edits, bool $allowInsert = false): string {
        if (!hash_equals($this->hash(), $hash)) {
            throw new RuntimeException('Stale source hash.');
        }
        if (!$this->is_editable()) {
            throw new RuntimeException('Ambiguous document; edits are disabled.');
        }
        if (!array_is_list($edits) || count($edits) > 100) {
            throw new InvalidArgumentException('Supply a list of at most 100 edits.');
        }
        $by_offset = [];
        foreach ($this->tokens as $index => $token) {
            if (($token['targetable'] ?? false) && in_array($token['kind'], ['open', 'single'], true)) {
                $by_offset[$token['start']] = $index;
            }
        }
        $patches = [];
        $insertions = [];
        $original = [];
        $expected = [];
        foreach ($edits as $edit) {
            if (!is_array($edit) || !is_int($edit['offset'] ?? null) ||
                !is_string($edit['attribute'] ?? null) || !is_string($edit['value'] ?? null) ||
                array_diff(array_keys($edit), ['offset', 'attribute', 'value', 'op'])) {
                throw new InvalidArgumentException('Invalid edit shape.');
            }
            $op = array_key_exists('op', $edit) ? $edit['op'] : 'replace';
            if ($op !== 'replace' && !($allowInsert && $op === 'add')) {
                throw new InvalidArgumentException('Unsupported attribute operation.');
            }
            $index = $by_offset[$edit['offset']] ?? null;
            $name = $edit['attribute'];
            $value = $edit['value'];
            if ($index === null || !preg_match('/^[a-z0-9_-]+$/D', $name) ||
                !in_array($name, $this->editable[$this->tokens[$index]['tag']], true) ||
                $name === 'dynamic_data' || ($name === 'dynamic_params' && $op !== 'add')) {
                throw new RuntimeException('Tag or attribute is not approved for editing.');
            }
            if (strlen($value) > 4096 || preg_match('//u', $value) !== 1 ||
                preg_match('/[\x00-\x1F\x7F]|%[0-9a-f]{2}/i', $value) || strpbrk($value, "[]\\<>{}&") !== false) {
                throw new InvalidArgumentException('Unsupported attribute encoding.');
            }
            if (isset($expected[$index][$name])) {
                throw new RuntimeException('Duplicate edit.');
            }
            if (isset($expected[$index]['dynamic_params']) || ($name === 'dynamic_params' && isset($expected[$index]))) {
                throw new RuntimeException('A binding must be the only edit to its element.');
            }
            $expected[$index][$name] = $value;
            $token = $this->tokens[$index];
            if (!isset($original[$index])) {
                for ($cur = $index; $cur !== null; $cur = $this->tokens[$cur]['parent']) {
                    if (self::protected_context($this->tokens[$cur]['attribute_source'])) {
                        throw new RuntimeException('Shared or dynamic attributes are protected.');
                    }
                }
                $original[$index] = $this->attributes($token);
            }
            $span = $original[$index][$name] ?? null;
            if ($op === 'add') {
                if ($span !== null) {
                    throw new RuntimeException('Attribute already exists.');
                }
                $this->validate_addition($index, $original[$index], $name, $value);
                // One zero-width patch per tag preserves request order and all
                // original trailing spaces, line breaks and self-closing syntax.
                $at = $token['attribute_start'] + strlen(rtrim($token['attribute_source'], " \t\r\n\v\f"));
                $insertions[$at] = ($insertions[$at] ?? '') . ' ' . $name . '="' . $value . '"';
                continue;
            }
            if ($span === null) {
                throw new RuntimeException('Attribute must already exist.');
            }
            $quote = $span['quote'];
            if (($quote !== '' && strpos($value, $quote) !== false) ||
                ($quote === '' && ($value === '' || preg_match('/[\s\'"=<>]/', $value) || substr($value, -1) === '/'))) {
                throw new InvalidArgumentException('Replacement is incompatible with original quoting.');
            }
            $patches[] = $span + ['value' => $value];
        }

        foreach ($insertions as $at => $addition) {
            $patches[] = ['start' => $at, 'end' => $at, 'value' => $addition];
        }
        usort($patches, static fn(array $a, array $b): int => $b['start'] <=> $a['start']);
        $result = $this->source;
        $previous_start = strlen($result) + 1;
        foreach ($patches as $patch) {
            if ($patch['end'] > $previous_start) {
                throw new RuntimeException('Overlapping edits.');
            }
            $result = substr_replace($result, $patch['value'], $patch['start'], $patch['end'] - $patch['start']);
            $previous_start = $patch['start'];
        }
        // Reparse before returning a preview. Never normalize or repair source.
        $reparsed = self::parse($result, $this->editable, array_keys($this->standalone));
        if (!$reparsed->is_editable() || $reparsed->serialize() !== $result || count($this->tokens) !== count($reparsed->tokens)) {
            throw new RuntimeException('Proposed edit is not structurally safe.');
        }
        foreach ($expected as $index => $values) {
            $token = $reparsed->tokens[$index];
            if (!($token['targetable'] ?? false) || $token['tag'] !== $this->tokens[$index]['tag'] ||
                $token['kind'] !== $this->tokens[$index]['kind']) {
                throw new RuntimeException('Proposed edit changed the target element.');
            }
            $attrs = $reparsed->attributes($token);
            foreach ($values as $name => $value) {
                $span = $attrs[$name] ?? null;
                if ($span === null || substr($result, $span['start'], $span['end'] - $span['start']) !== $value) {
                    throw new RuntimeException('Proposed attribute did not round trip.');
                }
            }
        }
        return $result;
    }
}
