<?php
declare(strict_types=1);
namespace AvadaMcp\Tools;

/**
 * Short-lived observer for disposable local WordPress tests. Reports dispatch
 * counts and listener presence at entry, never arguments or callback identities.
 */
final class LocalHookTrace {
    private const GROUPS = [
        'content'=>['content_save_pre','wp_insert_post_data','pre_post_update','post_updated',
            'save_post_page','save_post','wp_insert_post','wp_after_insert_post','transition_post_status'],
        'revision'=>['save_post_revision','wp_save_post_revision_check_for_changes','wp_revisions_to_keep',
            'wp_restore_post_revision','wp_creating_autosave'],
        'metadata_read'=>['get_post_metadata','default_post_metadata'],
        'metadata_change'=>['add_post_metadata','update_post_metadata','delete_post_metadata',
            'added_post_meta','updated_post_meta','deleted_post_meta'],
        'option_change'=>['pre_update_option','added_option','updated_option','deleted_option'],
        'cache'=>['clean_post_cache','clean_page_cache','clean_object_term_cache','clean_term_cache'],
        'outbound'=>['pre_http_request','pre_wp_mail','wp_mail'],
        'schedule'=>['pre_schedule_event','pre_reschedule_event','pre_unschedule_event'],
    ];
    private array $counts = [];
    private array $groupOf = [];
    private bool $running = false;
    private bool $incomplete = false;
    private int $events = 0;
    private int $listeners = 0;

    private function __construct(private array $roots) {
        foreach (self::GROUPS as $group=>$tags) {
            foreach ($tags as $tag) $this->groupOf[$tag] = $group;
            $this->counts[$group] = ['dispatches'=>0,'with_selected'=>0,'unresolved'=>0];
        }
    }

    /** Select plugin directory basenames explicitly, outside any HTTP input. */
    public static function begin(array $directories): self {
        if (!defined('ABSPATH') || !defined('WP_PLUGIN_DIR') || !defined('WP_ENVIRONMENT_TYPE')
            || WP_ENVIRONMENT_TYPE !== 'local' || wp_get_environment_type() !== 'local' || is_multisite()
            || !in_array(PHP_SAPI,['cli','cli-server'],true)
            || (PHP_SAPI === 'cli-server' && (($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
                || ($_SERVER['SERVER_NAME'] ?? '') !== '127.0.0.1'))
            || !$directories || count($directories)>32 || !array_is_list($directories)) {
            throw new \RuntimeException('Local trace unavailable.');
        }
        $roots = [];
        foreach ($directories as $dir) {
            if (!is_string($dir) || !preg_match('/^[a-zA-Z0-9_-]{1,128}$/D',$dir)) {
                throw new \RuntimeException('Invalid trace selection.');
            }
            $root = WP_PLUGIN_DIR.'/'.$dir;
            if (realpath($root) !== $root || !is_dir($root)) {
                throw new \RuntimeException('Trace directory unavailable.');
            }
            $roots[] = $root.'/';
        }
        $trace = new self($roots);
        $trace->running = true;
        add_action('all',[$trace,'observe'],PHP_INT_MIN,1);
        return $trace;
    }

    /** WordPress supplies the hook name first. Do not retain other parameters. */
    public function observe(mixed $tag): void {
        global $wp_filter;
        if (!$this->running || !is_string($tag) || !isset($this->groupOf[$tag])) return;
        if (++$this->events > 20000 || $this->listeners > 100000) {
            $this->incomplete = true;
            return;
        }
        $row = &$this->counts[$this->groupOf[$tag]];
        ++$row['dispatches'];
        $selected = false;
        try {
            foreach (($wp_filter[$tag]->callbacks ?? []) as $bucket) {
                foreach ($bucket as $entry) {
                    if (++$this->listeners > 100000) {
                        $this->incomplete = true;
                        return;
                    }
                    $file = self::source($entry['function'] ?? null);
                    if ($file === null) {
                        ++$row['unresolved'];
                        $this->incomplete = true;
                        continue;
                    }
                    foreach ($this->roots as $root) {
                        if (str_starts_with($file,$root)) $selected = true;
                    }
                }
            }
        } catch (\Throwable $ignored) {
            $this->incomplete = true;
        }
        if ($selected) ++$row['with_selected'];
    }

    /** No callable invocation or autoload of a target class. */
    private static function source(mixed $callback): ?string {
        try {
            if (is_string($callback) && str_contains($callback,'::')) $callback = explode('::',$callback,2);
            if (is_object($callback) && !$callback instanceof \Closure) $callback = [$callback,'__invoke'];
            if (is_array($callback)) {
                [$object,$method] = [$callback[0] ?? null,$callback[1] ?? null];
                if (!is_string($method) || !(is_object($object) || (is_string($object) && class_exists($object,false)))) {
                    return null;
                }
                $reflection = new \ReflectionMethod($object,$method);
            } elseif ($callback instanceof \Closure || (is_string($callback) && function_exists($callback))) {
                $reflection = new \ReflectionFunction($callback);
            } else {
                return null;
            }
            if ($reflection->isInternal()) return '';
            $file = $reflection->getFileName();
            return is_string($file) && str_starts_with($file,'/') && !str_contains($file,"eval()'d code") ? $file : null;
        } catch (\Throwable $ignored) {
            return null;
        }
    }

    public function finish(): array {
        if ($this->running) {
            remove_action('all',[$this,'observe'],PHP_INT_MIN);
            $this->running = false;
        }
        return ['authorized'=>false,'status'=>$this->incomplete ? 'incomplete' : 'review_required','groups'=>$this->counts];
    }
}
