<?php
/** Offline hook contracts only. No grants, WordPress database, or licensed code. */
declare(strict_types=1);

namespace AvadaMcp\Rehearsal {
    final class RehearsalStore {
        public static bool $active = false;
        public static function claimed(int $id): bool { return self::$active && $id === 42; }
    }
}

namespace {
    use AvadaMcp\Rehearsal\Quarantine;
    use AvadaMcp\Rehearsal\RehearsalStore;

    if (PHP_SAPI !== 'cli' || defined('ABSPATH')) {
        exit(1);
    }
    require_once dirname(__DIR__,2).'/lab/rehearsal/Quarantine.php';

    function expect(bool $ok, string $case): void {
        if (!$ok) {
            throw new RuntimeException('Quarantine check failed for '.$case);
        }
    }
    function add_filter($tag, $cb, $priority, $argc = 1): void {
        $GLOBALS['hooks'][$tag] = $cb;
    }
    function add_action(...$args): void { add_filter(...$args); }
    function hook($tag, ...$args): mixed { return $GLOBALS['hooks'][$tag](...$args); }
    function wp_is_post_revision($id): int|false { return [43=>42, 82=>81][$id] ?? false; }
    function get_metadata_by_mid($type, $mid): object|false {
        $id = [55=>42, 56=>43, 57=>81][$mid] ?? null;
        return $id ? (object) ['post_id'=>$id] : false;
    }
    function current_user_can($cap, ...$args): bool { return $GLOBALS['can']; }
    function wp_doing_ajax(): bool { return $GLOBALS['ajax']; }
    function wp_unslash($v): string { return stripslashes($v); }
    function get_queried_object_id(): int { return $GLOBALS['queried']; }
    function nocache_headers(): void {}
    function wp_send_json($data, $status): never {
        expect($status === 409 && $data['reason'] === 'draft_quarantined', 'HTTP conflict');
        throw new RuntimeException('denied');
    }
    final class WP_Error {
        public function __construct(public $code, public $message, public $data) {}
    }
    function is_wp_error($data): bool { return $data instanceof WP_Error; }
    function refused(callable $fn, string $reason): bool {
        try { $fn(); }
        catch (RuntimeException $e) {
            if ($e->getMessage() !== $reason) {
                throw $e;
            }
            return true;
        }
        return false;
    }
    function route(string $script, array $fields): bool {
        $GLOBALS['pagenow'] = $script;
        $GLOBALS['ajax'] = $script === 'admin-ajax.php';
        $_GET = $_POST = [];
        $_REQUEST = $fields;
        return refused(static fn()=>hook('wp_loaded'), 'denied');
    }
    function rest(string $method, string $path, array $params = [], mixed $prior = null): mixed {
        $request = new class($method,$path,$params) {
            public function __construct(private $method, private $path, private $params) {}
            public function get_method() { return $this->method; }
            public function get_route() { return $this->path; }
            public function get_param($key) { return $this->params[$key] ?? null; }
        };
        return hook('rest_pre_dispatch', $prior, null, $request);
    }

    expect(refused(static fn()=>Quarantine::boot(0), 'invalid_quarantine_target'), 'positive pin required');
    Quarantine::boot(42);
    expect(refused(static fn()=>Quarantine::boot(81), 'invalid_quarantine_target'), 'immutable pin');
    foreach ([42=>true, 81=>false] as $id=>$deny) {
        foreach ([
            ['post.php', ['action'=>'edit','post'=>$id]],
            ['post.php', ['action'=>'editpost','post_ID'=>$id]],
            ['post.php', ['post_ID'=>$id,'wp-preview'=>'dopreview']],
            ['index.php', ['page_id'=>$id,'fb-edit'=>1]],
            ['index.php', ['p'=>$id,'preview'=>1]],
            ['revision.php', ['action'=>'restore','revision'=>$id+1]],
            ['edit.php', ['action'=>'edit','post'=>[83, (string) $id]]],
            ['edit.php', ['action2'=>'trash','ids'=>'83,0'.$id]],
            ['admin-ajax.php', ['action'=>'heartbeat','data'=>['wp-refresh-post-lock'=>['post_id'=>$id]]]],
            ['admin-ajax.php', ['action'=>'heartbeat','data'=>['fusion-post-lock-id'=>$id]]],
            ['admin-ajax.php', ['action'=>'heartbeat','data'=>['wp_autosave'=>['post_ID'=>$id],
                'wp-refresh-post-lock'=>['post_id'=>81]]]],
            ['admin-ajax.php', ['action'=>'fusion_app_save_post_content','query'=>['page_id'=>$id]]],
            ['admin-ajax.php', ['action'=>'delete-meta','id'=>$deny ? 55 : 57]],
            ['admin-ajax.php', ['action'=>'delete-post','id'=>$id]],
            ['admin-ajax.php', ['action'=>'inline-save','post_ID'=>$id]],
            ['admin-ajax.php', ['action'=>'update_page_template_post_meta','post_id'=>$id]],
            ['admin-ajax.php', ['action'=>'wp-remove-post-lock','post_ID'=>$id]],
            ['admin-ajax.php', ['action'=>'fusion_release_post_lock','post_id'=>$id]],
        ] as [$script,$fields]) {
            expect(route($script, $fields) === $deny, $script.' '.($fields['action'] ?? 'open'));
        }
        $GLOBALS['queried'] = $id;
        $_GET = ['fb-edit'=>1];
        expect(refused(static fn()=>hook('wp'),'denied') === $deny, 'pretty permalink');
        foreach (['','/autosaves','/revisions/'.($id+1)] as $suffix) {
            $reply = rest('POST', '/wp/v2/pages/0'.$id.$suffix);
            expect($deny ? ($reply instanceof WP_Error && $reply->data['status'] === 409) : $reply === null,
                'REST page and revision');
        }
        foreach (['pre_delete_post','pre_trash_post','pre_untrash_post'] as $filter) {
            foreach ([$id,$id+1] as $candidate) {
                expect(hook($filter,null,(object) ['ID'=>$candidate]) === ($deny ? false : null), $filter);
            }
        }
        foreach (['update','delete','add'] as $method) {
            foreach (['_edit_lock','_fusion','_wp_page_template'] as $key) {
                expect(hook($method.'_post_metadata', null, $id, $key, '', false) === ($deny ? false : null),
                    $method.' metadata');
            }
        }
    }
    $stale = addslashes(json_encode(['page_id'=>42], JSON_THROW_ON_ERROR));
    expect(route('post.php',['post_ID'=>81, 'ca_token'=>$stale]), 'old tagged editor');
    expect(route('admin-ajax.php',['action'=>'heartbeat','data'=>['ca_token'=>$stale]]), 'old heartbeat');
    expect(!route('admin-ajax.php',['action'=>'delete-tag','id'=>42]), 'unrelated object ID');
    expect(!route('edit.php',['ids'=>'42,81','trashed'=>2]), 'ordinary post list');
    expect(rest('GET','/wp/v2/pages/42') === null, 'REST read');
    expect(rest('POST','/wp/v2/pages/81',['id'=>42]) instanceof WP_Error, 'body target');
    $prior = new WP_Error('nonce_error','',['status'=>403]);
    expect(rest('POST','/wp/v2/pages/42',[],$prior) === $prior, 'preserve prior nonce error');

    foreach (['delete','update'] as $method) {
        foreach ([55=>false,56=>false,57=>null] as $mid=>$expected) {
            expect(hook($method.'_post_metadata_by_mid',null,$mid) === $expected, 'metadata row');
        }
    }
    $GLOBALS['wpdb'] = new class {
        public string $postmeta = 'meta', $posts = 'posts', $last_error = '';
        public function prepare($sql, $key, $a, $b) {
            expect($a === 42 && $b === 42, 'global delete scope');
            return $key;
        }
        public function get_var($key) { return $key === '_fusion' ? '1' : null; }
    };
    expect(hook('delete_post_metadata',null,0,'_fusion','',true) === false,'matching global key');
    expect(hook('delete_post_metadata',null,0,'other','',true) === null,'unrelated global key');
    $parent = ['ID'=>42,'post_type'=>'page','post_status'=>'draft'];
    $revision = ['post_parent'=>42,'post_type'=>'revision','post_status'=>'inherit'];
    $denied = static fn($post) => hook('wp_insert_post_empty_content',false,$post);
    expect($denied($parent) && $denied($revision) && !$denied(['ID'=>81]),'parent and isolated autosaves');
    $GLOBALS['can'] = true;
    $attempt = static fn()=>Quarantine::persist(42,static fn()=>true);
    expect(refused($attempt,'draft_quarantined'), 'claim required');
    RehearsalStore::$active = true;
    $GLOBALS['can'] = false;
    expect(refused($attempt,'draft_quarantined'), 'capability required');
    $GLOBALS['can'] = true;
    expect(refused(static fn()=>Quarantine::persist(81,static fn()=>true),'draft_quarantined'), 'wrong ID');
    $result = Quarantine::persist(42, static function () use ($parent,$revision,$attempt,$denied) {
        expect(!$denied($parent) && !$denied($revision), 'verified draft and revision');
        expect($denied(['post_status'=>'publish']+$parent), 'no publication');
        expect($denied(['ID'=>43]+$revision), 'no history rewrite');
        expect($denied(['post_name'=>'42-autosave-v1']+$revision), 'no autosave');
        expect(hook('wp_insert_post_empty_content',true,$parent), 'no prior refusal bypass');
        expect(refused($attempt,'draft_quarantined'), 'no nesting');
        return 42;
    });
    expect($result === 42 && $denied($parent), 'closed after return');
    expect(refused(static fn()=>Quarantine::persist(42,static fn()=>throw new RuntimeException('save_failed')),
        'save_failed') && $denied($parent), 'closed after exception');
    echo "Scoped draft quarantine hook contracts passed.\n";
}
