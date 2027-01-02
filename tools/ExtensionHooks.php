<?php
declare(strict_types=1);

namespace AvadaMcp\Tools;

use DirectoryIterator;
use Throwable;

/** Read one explicit local extension as data. Never load it or call its functions. */
final class ExtensionHooks {
    private const ENTRIES = 8192;
    private const FILES = 768;
    private const BYTES = 8388608;
    private const FILE_BYTES = 262144;
    private const DEPTH = 12;
    private const TIME_NS = 2000000000;

    private array $categories = ['save'=>0, 'metadata'=>0, 'revision'=>0, 'cache'=>0, 'other_literal'=>0, 'dynamic'=>0];
    private array $issues = ['unsupported'=>0, 'limit'=>0, 'unreadable'=>0, 'syntax'=>0];
    private int $files = 0, $bytes = 0, $entries = 0;
    private bool $stop = false;

    private function __construct(private int $deadline) {}

    public static function scan(string $root): array {
        $audit = new self(hrtime(true) + self::TIME_NS);
        $path = rtrim($root, '/');
        try {
            if (PHP_SAPI !== 'cli' || !function_exists('token_get_all') || !str_starts_with($path, '/')
                || str_starts_with($path, '//') || str_contains($path, '/.') || str_contains($path,"\0")
                || strlen($path) > 4096 || @realpath($path) !== $path) {
                ++$audit->issues['unsupported'];
            } else {
                $audit->visit($path, 0, null);
            }
        } catch (Throwable $e) {
            ++$audit->issues['unreadable'];
        }
        if (!$audit->files && !array_sum($audit->issues)) {
            ++$audit->issues['unsupported'];
        }
        return [
            'authorized'=>false,
            'status'=>array_sum($audit->issues) || $audit->categories['dynamic'] ? 'incomplete' : 'review_required',
            'files'=>$audit->files, 'bytes'=>$audit->bytes, 'registrations'=>array_sum($audit->categories),
            'categories'=>$audit->categories, 'issues'=>$audit->issues,
        ];
    }

    private function visit(string $path, int $depth, ?int $device): void {
        if (++$this->entries > self::ENTRIES || hrtime(true) >= $this->deadline) {
            ++$this->issues['limit'];
            $this->stop = true;
            return;
        }
        if ($depth > self::DEPTH) {
            ++$this->issues['limit'];
            return;
        }
        $stat = @lstat($path);
        if (!$stat) {
            ++$this->issues['unreadable'];
            return;
        }
        $type = $stat['mode'] & 0170000;
        if (($device !== null && $device !== $stat['dev']) || str_starts_with(basename($path), '.')
            || !in_array($type,[0040000,0100000],true)) {
            ++$this->issues['unsupported'];
            return;
        }
        if ($type === 0040000) {
            foreach (new DirectoryIterator($path) as $entry) {
                if (!$entry->isDot()) {
                    $this->visit($entry->getPathname(),$depth + 1,$stat['dev']);
                    if ($this->stop) {
                        return;
                    }
                }
            }
            return;
        }
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($extension,['php','inc','phtml'],true)) {
            if (!$depth || $extension === 'phar') {
                ++$this->issues['unsupported'];
            }
            return;
        }
        if ($stat['nlink'] !== 1 || @realpath($path) !== $path) {
            ++$this->issues['unsupported'];
            return;
        }
        $size = $stat['size'];
        if ($size > self::FILE_BYTES || $size + $this->bytes > self::BYTES || $this->files >= self::FILES) {
            ++$this->issues['limit'];
            $this->stop = $size <= self::FILE_BYTES;
            return;
        }
        $stream = @fopen($path, 'rb');
        if (!$stream) {
            ++$this->issues['unreadable'];
            return;
        }
        try {
            $opened = @fstat($stream);
            if (!$opened || $opened['dev'] !== $stat['dev'] || $opened['ino'] !== $stat['ino']
                || $opened['size'] !== $size || $opened['nlink'] !== 1) {
                ++$this->issues['unreadable'];
                return;
            }
            $source = @stream_get_contents($stream, $size + 1);
        } finally {
            fclose($stream);
        }
        if ($source === false || strlen($source) !== $size) {
            ++$this->issues['unreadable'];
            return;
        }
        ++$this->files;
        $this->bytes += $size;
        try {
            $this->count(@token_get_all($source,TOKEN_PARSE));
        } catch (Throwable $e) {
            ++$this->issues['syntax'];
        }
    }

    private static function next(array $tokens, int &$index): array|string|null {
        while (isset($tokens[++$index])) {
            $token = $tokens[$index];
            if (!is_array($token) || !in_array($token[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true)) {
                return $token;
            }
        }
        return null;
    }

    private function count(array $tokens): void {
        $i = -1;
        $prior = null;
        while (($token = self::next($tokens,$i)) !== null) {
            $previous = $prior;
            $prior = is_array($token) ? $token[0] : $token;
            if (!in_array($prior,[T_STRING,T_NAME_FULLY_QUALIFIED],true)
                || !in_array(strtolower(ltrim($token[1],'\\')),['add_action','add_filter'],true)
                || in_array($previous,[T_FUNCTION,T_NEW,T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG],true)) {
                continue;
            }
            $j = $i;
            if (self::next($tokens,$j) !== '(') {
                continue;
            }
            if (in_array($previous,[T_OBJECT_OPERATOR,T_NULLSAFE_OBJECT_OPERATOR,T_DOUBLE_COLON],true)) {
                ++$this->issues['unsupported'];
                continue;
            }
            $first = self::next($tokens,$j);
            $after = self::next($tokens,$j);
            if (($first[0] ?? null) === T_ELLIPSIS && $after === ')') {
                continue; // First-class callable reference.
            }
            if (($first[0] ?? null) === T_STRING && $first[1] === 'hook_name' && $after === ':') {
                $first = self::next($tokens,$j);
                $after = self::next($tokens,$j);
            }
            $category = 'dynamic';
            if (($first[0] ?? null) === T_CONSTANT_ENCAPSED_STRING && $after === ','
                && !str_contains($first[1],'\\') && in_array($first[1][0],['"',"'"],true)) {
                $category = self::category(substr($first[1],1,-1));
            }
            ++$this->categories[$category];
        }
    }

    private static function category(string $hook): string {
        if ($hook === 'all' || $hook === '') {
            return 'dynamic';
        }
        if (preg_match('/(?:^|_)(?:revisions?|autosave)(?:_|$)/iD',$hook)) {
            return 'revision';
        }
        if (preg_match('/(?:^|[_-])(?:cache|caching|cached|purge|invalidate)(?:[_-]|$)/iD',$hook)) {
            return 'cache';
        }
        if (preg_match('/(?:^|_)(?:post_?meta(?:data)?|page_template|page_options)(?:_|$)/iD',$hook)) {
            return 'metadata';
        }
        if (preg_match('/^(?:save_post|edit_post|pre_post_update|wp_(?:insert|update|after_insert)_post|post_updated|'
            .'(?:pre_|before_|after_)?(?:delete|deleted|trash|trashed|untrash|untrashed)_post|wp_(?:trash|untrash)_post|'
            .'pre_post_(?:content|title|excerpt)|(?:content|title|excerpt|content_filtered)_save_pre|'
            .'transition_post_status|(?:new|auto-draft|draft|pending|private|publish|future|trash)_(?:to_[a-z-]+|page)|'
            .'rest_(?:pre_|after_)?insert_page|heartbeat_received|wp_ajax_(?:heartbeat|inline-save|fusion_app_save_post_content))'
            .'(?:_|$)/iD',$hook)) {
            return 'save';
        }
        return 'other_literal';
    }
}
