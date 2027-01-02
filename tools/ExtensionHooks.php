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
    private const CACHE_API = [
        'wp_cache_init', 'wp_cache_get', 'wp_cache_get_multiple', 'wp_cache_add', 'wp_cache_add_multiple',
        'wp_cache_set', 'wp_cache_set_multiple', 'wp_cache_delete', 'wp_cache_delete_multiple',
        'wp_cache_replace', 'wp_cache_incr', 'wp_cache_decr', 'wp_cache_flush', 'wp_cache_flush_group',
        'wp_cache_flush_runtime', 'wp_cache_supports', 'wp_cache_add_global_groups',
        'wp_cache_add_non_persistent_groups', 'wp_cache_switch_to_blog', 'wp_cache_reset', 'wp_cache_close',
    ];

    private array $categories = ['save'=>0, 'metadata'=>0, 'revision'=>0, 'cache'=>0, 'other_literal'=>0, 'dynamic'=>0];
    private array $issues = ['unsupported'=>0, 'limit'=>0, 'unreadable'=>0, 'syntax'=>0];
    private array $effects = ['save'=>0, 'metadata'=>0, 'outbound'=>0, 'database'=>0, 'cache'=>0, 'file_write'=>0, 'indirect'=>0];
    private int $files = 0, $bytes = 0, $entries = 0;
    private bool $stop = false;
    private array $declarations = [], $conditional = [];

    private function __construct(private int $deadline, private bool $cacheMode = false) {}

    public static function scan(string $root): array {
        return self::fromPath(rtrim($root, '/'),false)->report();
    }

    /** One PHP drop-in only. Declarations do not establish runtime support. */
    public static function cacheSurface(string $absoluteFile): array {
        $audit = self::fromPath($absoluteFile,true);
        $complete = !array_sum($audit->issues);
        return [
            'authorized'=>false, 'runtime_verified'=>false, 'status'=>$complete ? 'review_required' : 'incomplete',
            'files'=>$audit->files, 'bytes'=>$audit->bytes, 'issues'=>$audit->issues,
            'declarations'=>$complete ? $audit->declarations : [],
            'conditional'=>$complete ? $audit->conditional : [],
            'missing'=>$complete ? array_keys($audit->declarations,0,true) : [],
        ];
    }

    private static function fromPath(string $path, bool $cacheMode): self {
        $audit = new self(hrtime(true) + self::TIME_NS,$cacheMode);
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
        return $audit;
    }

    /** One untagged PHP body, already selected by an authorized caller. Never evaluate it. */
    public static function snippet(string $body): array {
        $audit = new self(hrtime(true) + self::TIME_NS);
        if (strlen($body) > self::FILE_BYTES) {
            ++$audit->issues['limit'];
        } elseif (PHP_SAPI !== 'cli' || !function_exists('token_get_all') || trim($body) === ''
            || str_starts_with(ltrim($body),'<?') || str_contains($body,"\0")) {
            ++$audit->issues['unsupported'];
        } else {
            $audit->files = 1;
            $audit->bytes = strlen($body);
            try {
                $audit->count(@token_get_all('<?php '.$body,TOKEN_PARSE),true);
            } catch (Throwable $e) {
                ++$audit->issues['syntax'];
            }
        }
        return $audit->report() + ['effects'=>$audit->effects];
    }

    private function report(): array {
        return [
            'authorized'=>false,
            'status'=>array_sum($this->issues) || $this->categories['dynamic'] || $this->effects['indirect']
                ? 'incomplete' : 'review_required',
            'files'=>$this->files, 'bytes'=>$this->bytes, 'registrations'=>array_sum($this->categories),
            'categories'=>$this->categories, 'issues'=>$this->issues,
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
            || ($this->cacheMode && ($type !== 0100000 || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'php'))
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
            $tokens = @token_get_all($source,TOKEN_PARSE);
            if ($this->cacheMode) {
                $this->countCache($tokens);
            } else {
                $this->count($tokens);
            }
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

    private function countCache(array $tokens): void {
        $this->declarations = $this->conditional = array_fill_keys(self::CACHE_API,0);
        $i = -1;
        $php = $named = false;
        $base = $depth = $paren = $alternative = 0;
        $classes = $pending = $controls = [];
        while (($token = self::next($tokens,$i)) !== null) {
            if (hrtime(true) >= $this->deadline) {
                ++$this->issues['limit'];
                return;
            }
            $type = is_array($token) ? $token[0] : $token;
            $j = $i;
            if ($type === T_OPEN_TAG) {
                $php = true;
            } elseif ($type === T_HALT_COMPILER || $type === T_OPEN_TAG_WITH_ECHO ||
                ($type === T_INLINE_HTML && !$php && trim($token[1]) !== '')) {
                ++$this->issues['unsupported'];
                return;
            } elseif ($type === T_NAMESPACE) {
                $named = self::next($tokens,$j) !== '{';
                $base = $named ? 0 : 1;
            } elseif (in_array($type,[T_CLASS,T_TRAIT,T_INTERFACE,T_ENUM],true)) {
                $pending[$paren] = true;
            } elseif ($type === '{') {
                ++$depth;
                if (isset($pending[$paren])) {
                    $classes[$depth] = true;
                    unset($pending[$paren]);
                }
            } elseif (in_array($type,[T_CURLY_OPEN,T_DOLLAR_OPEN_CURLY_BRACES],true)) {
                ++$depth;
            } elseif ($type === '}') {
                unset($classes[$depth]);
                --$depth;
            } elseif (in_array($type,[T_IF,T_FOR,T_FOREACH,T_WHILE,T_SWITCH,T_DECLARE],true)) {
                $controls[$paren] = true;
            } elseif ($type === '(') {
                ++$paren;
            } elseif ($type === ')') {
                --$paren;
                if (isset($controls[$paren]) && self::next($tokens,$j) === ':') ++$alternative;
                unset($controls[$paren]);
            } elseif (in_array($type,[T_ENDIF,T_ENDFOR,T_ENDFOREACH,T_ENDWHILE,T_ENDSWITCH,T_ENDDECLARE],true)) {
                --$alternative;
            } elseif ($type === T_FUNCTION && !$named && !isset($classes[$depth])) {
                $name = self::next($tokens,$j);
                if (($name[0] ?? null) === T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG) $name = self::next($tokens,$j);
                // Exclude anonymous functions and imports such as "use function ...".
                if (($name[0] ?? null) !== T_STRING || self::next($tokens,$j) !== '(') continue;
                $label = strtolower($name[1]);
                if (!isset($this->declarations[$label])) continue;
                ++$this->declarations[$label];
                if ($depth > $base || $alternative > 0) ++$this->conditional[$label];
            }
        }
        if (!$php) ++$this->issues['unsupported'];
    }

    private function count(array $tokens, bool $snippet = false): void {
        $i = -1;
        $prior = null;
        $shell = false;
        while (($token = self::next($tokens,$i)) !== null) {
            $previous = $prior;
            $prior = is_array($token) ? $token[0] : $token;
            if ($snippet) {
                if (hrtime(true) >= $this->deadline) {
                    ++$this->issues['limit'];
                    return;
                }
                if (in_array($prior,[T_CLOSE_TAG,T_INLINE_HTML,T_OPEN_TAG_WITH_ECHO,T_HALT_COMPILER],true)) {
                    ++$this->issues['unsupported'];
                    return;
                }
                if ($prior === '`') {
                    $shell = !$shell;
                    if ($shell) ++$this->effects['indirect'];
                }
                if (in_array($prior,[T_INCLUDE,T_INCLUDE_ONCE,T_REQUIRE,T_REQUIRE_ONCE,T_EVAL],true)
                    || ($previous === T_NEW && $prior === T_VARIABLE)) {
                    ++$this->effects['indirect'];
                }
            }
            $dynamic = $snippet && in_array($prior,[T_VARIABLE,T_CONSTANT_ENCAPSED_STRING,')',']','}','"'],true);
            if ((!$dynamic && !in_array($prior,[T_STRING,T_NAME_FULLY_QUALIFIED],true))
                || in_array($previous,[T_FUNCTION,T_NEW,T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG],true)) {
                continue;
            }
            $name = $dynamic ? '' : strtolower(ltrim($token[1],'\\'));
            $registration = in_array($name,['add_action','add_filter'],true);
            if (!$snippet && !$registration) continue;
            $j = $i;
            if (self::next($tokens,$j) !== '(') {
                continue;
            }
            $method = in_array($previous,[T_OBJECT_OPERATOR,T_NULLSAFE_OBJECT_OPERATOR,T_DOUBLE_COLON],true);
            if ($method && $registration) {
                ++$this->issues['unsupported'];
                continue;
            }
            $first = self::next($tokens,$j);
            $after = self::next($tokens,$j);
            if (($first[0] ?? null) === T_ELLIPSIS && $after === ')') {
                continue; // First-class callable reference.
            }
            if (!$registration) {
                $effect = $dynamic ? 'indirect' : self::effect($name,$method);
                if ($effect !== null) ++$this->effects[$effect];
                continue;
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

    /** Candidate call sites only. Method receivers and branch reachability are unknown. */
    private static function effect(string $name, bool $method): ?string {
        if ($method) {
            return match ($name) {
                'query','insert','update','replace','delete','get_var','get_row','get_col','get_results',
                'exec','execute','multi_query','real_query'=>'database',
                'request','send','sendmail'=>'outbound',
                'put_contents','write','fwrite','unlink'=>'file_write',
                'invoke','invokeargs','call'=>'indirect',
                default=>null,
            };
        }
        return match (true) {
            preg_match('/^(?:wp_(?:(?:insert|update|publish|delete|trash|untrash)_post|(?:save|restore|delete)_post_revision|'
                .'create_post_autosave|autosave|(?:insert|delete)_attachment|set_(?:post_terms|post_categories|object_terms))|'
                .'edit_post|bulk_edit_posts|write_post)$/D',$name) === 1 => 'save',
            preg_match('/^(?:(?:add|update|delete)_(?:(?:post|user|term|comment|blog)_meta|metadata(?:_by_mid)?)|'
                .'delete_post_meta_by_key|(?:set|delete)_post_thumbnail|wp_update_attachment_metadata)$/D',$name) === 1 => 'metadata',
            preg_match('/^(?:wp_(?:(?:safe_)?remote_(?:request|get|post|head)|mail)|mail|curl_(?:multi_)?exec|'
                .'p?fsockopen|stream_socket_client|socket_connect|ftp_(?:ssl_)?connect|download_url|media_sideload_image)$/D',$name) === 1 => 'outbound',
            preg_match('/^(?:(?:add|update|delete)_(?:(?:site|network|blog)_)?option|mysqli_(?:(?:multi_|real_)?query|stmt_execute)|'
                .'wp_(?:schedule_single_event|schedule_event|reschedule_event|clear_scheduled_hook)|as_(?:enqueue_async_action|schedule_\w+_action))$/D',$name) === 1 => 'database',
            preg_match('/^(?:wp_cache_(?:add|set|delete|incr|decr|replace|flush)(?:_\w+)?|clean_\w+_cache|'
                .'(?:set|delete)_(?:site_)?transient)$/D',$name) === 1 => 'cache',
            in_array($name,['file_put_contents','fopen','fputs','fwrite','fprintf','fputcsv','ftruncate','copy','rename',
                'unlink','touch','mkdir','rmdir','chown','chgrp','chmod','link','symlink','move_uploaded_file','wp_handle_upload',
                'wp_handle_sideload','wp_upload_bits','wp_mkdir_p','wp_delete_file','error_log'],true) => 'file_write',
            in_array($name,['call_user_func','call_user_func_array','forward_static_call','forward_static_call_array',
                'register_shutdown_function','register_tick_function','spl_autoload_register','array_map','array_filter',
                'array_walk','array_walk_recursive','array_reduce','usort','uasort','uksort','preg_replace_callback',
                'preg_replace_callback_array','do_action','do_action_ref_array','apply_filters','apply_filters_ref_array',
                'do_shortcode','exec','system','shell_exec','passthru','proc_open','popen','pcntl_exec'],true) => 'indirect',
            default => null,
        };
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
