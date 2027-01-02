<?php
declare(strict_types=1);

namespace AvadaMcp\Lab;

use AvadaMcp\Lab\DraftStore as Edit;
use RuntimeException;
use Throwable;

/**
 * One selected page per operation on the isolated PHP server only. The ordinary WP/Avada
 * callbacks still perform authorization, sanitization and persistence.
 * Start before admin_init, consume only the two reviewed terminal responses.
 */
final class Guard {
    private static bool $transaction = false;
    private static $generation;
    private static array $before, $intent, $token, $outcomes = [];
    private static string $request, $intentHash;
    private static bool $committing = false;
    private static int $buffer = 0, $writing = 0;

    private static function check(bool $ok, string $code): void {
        if (!$ok) {
            throw new RuntimeException($code);
        }
    }

    private static function sql(string $statement): void {
        global $wpdb;
        self::check($wpdb->query($statement) !== false && !$wpdb->last_error, 'transaction_error');
    }

    private static function begin(int $id, bool $save = false): array {
        global $wpdb;
        self::check(Runtime::permitted($id), 'unsupported_runtime');
        self::$generation = Runtime::holdGeneration();
        self::check($wpdb->get_var("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()
            AND table_type='BASE TABLE' AND engine <> 'InnoDB'") === '0', 'storage_engine');
        self::sql('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        self::sql('START TRANSACTION');
        self::$transaction = true;
        register_shutdown_function([self::class, 'rollback']);
        self::sql('SAVEPOINT ca_native');
        if ($save) {
            do_action('classic_avada_before_draft_lock', $id);
        }
        $state = Edit::native_snapshot($id, true);
        clean_post_cache($id);
        return $state;
    }

    private static function commit(): void {
        self::sql('RELEASE SAVEPOINT ca_native');
        self::sql('COMMIT');
        self::$transaction = false;
    }

    public static function rollback(): bool {
        if (!self::$transaction) {
            return !self::$committing;
        }
        try {
            self::sql('ROLLBACK');
            self::$transaction = false;
            wp_cache_flush(); // This lab rejects persistent object caches.
            if (self::$buffer && isset(self::$before)) {
                // A successful ROLLBACK alone cannot establish what a hook
                // already committed. Require a fresh check after dispatch.
                $id = self::$writing;
                return Edit::native_snapshot($id) === self::$before &&
                    get_post($id)->post_content === self::$before['post']['post_content'];
            }
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    private static function respond(array $data, int $status): never {
        self::$writing = 0;
        while (self::$buffer && ob_get_level() >= self::$buffer) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            header_remove('Location');
            nocache_headers();
            status_header($status);
            header('Content-Type: application/json; charset=UTF-8');
        }
        echo wp_json_encode($data);
        exit;
    }

    private static function refuse(Throwable $e): never {
        $verified = self::rollback();
        $internal = $e instanceof DraftStorageError || in_array($e->getFile(),
            [__FILE__, __DIR__.'/Runtime.php'], true);
        $code = $internal && $e instanceof RuntimeException && preg_match('/^[a-z_]{2,60}$/D', $e->getMessage())
            ? $e->getMessage() : 'review_required';
        if (self::$committing || !$verified) {
            self::respond(['status'=>'needs_review','reason'=>'unverified_persistence'], 503);
        }
        self::respond(['status'=>'conflict','reason'=>$code,'message'=>Edit::CONFLICT], 409);
    }

    /** The signed operation and native form each cover exactly one page. */
    public static function command(int $id, callable $run): mixed {
        self::check(!self::$writing && Runtime::permitted($id), 'invalid_target');
        self::$writing = $id;
        try {
            return $run();
        } finally {
            self::$writing = 0;
        }
    }

    private static function protectedPost(int $id): bool {
        if (!$id) {
            return false;
        }
        $parent = wp_is_post_revision($id);
        return Runtime::selected($parent ?: $id);
    }

    /** Deny unreviewed WordPress edit paths before an enrolled parent can change. */
    private static function barriers(): void {
        add_action('shutdown', static function () {
            // WP runs shutdown callbacks before PHP's registered shutdown handlers.
            self::rollback();
            self::$writing = 0;
        }, PHP_INT_MIN);
        add_filter('rest_pre_dispatch', static function ($result, $server, $request) {
            if (!in_array($request->get_method(), ['GET','HEAD','OPTIONS'], true) &&
                preg_match('~^/wp/v2/pages/([0-9]+)(?:/|$)~i', $request->get_route(), $matches) &&
                Runtime::selected((int) $matches[1])) {
                return new \WP_Error('guarded_draft', Edit::CONFLICT, ['status'=>409]);
            }
            return $result;
        }, PHP_INT_MIN, 3);
        foreach (['pre_delete_post','pre_trash_post'] as $hook) {
            add_filter($hook, static function ($result, $post) {
                return self::protectedPost((int) $post->ID) ? false : $result;
            }, PHP_INT_MAX, 2);
        }
        add_filter('wp_insert_post_empty_content', static function ($empty, $post) {
            $id = (int) ($post['ID'] ?? 0);
            $parent = (int) ($post['post_parent'] ?? 0);
            if (($post['post_type'] ?? '') === 'revision' && Runtime::selected($parent)) {
                // Never replace a previous revision, including a stale autosave.
                return $id || self::$writing !== $parent || $empty;
            }
            return (self::protectedPost($id) && $id !== self::$writing) || $empty;
        }, PHP_INT_MAX, 2);
        foreach (['update','delete'] as $method) {
            add_filter($method.'_post_metadata_by_mid', static function ($result, $mid) {
                $meta = get_metadata_by_mid('post', $mid);
                $id = (int) ($meta->post_id ?? 0);
                if (self::protectedPost($id) && (wp_is_post_revision($id) ?: $id) !== self::$writing) {
                    return false;
                }
                return $result;
            }, PHP_INT_MAX, 2);
        }
        foreach (['add','update','delete'] as $method) {
            add_filter($method.'_post_metadata', static function ($result, $id, $key) {
                $id = (int) $id;
                if ($key !== '_edit_lock' && self::protectedPost($id)
                    && (wp_is_post_revision($id) ?: $id) !== self::$writing) {
                    return false;
                }
                return $result;
            }, PHP_INT_MAX, 3);
        }
    }

    public static function route(): void {
        global $pagenow;
        self::barriers();
        try {
            $action = $_REQUEST['action'] ?? '';
            $posted = $_SERVER['REQUEST_METHOD'] === 'POST';
            if (wp_doing_ajax()) {
                if ($action === 'heartbeat') {
                    self::heartbeat(wp_unslash($_POST['data'] ?? []));
                } elseif ($action === 'fusion_app_save_post_content') {
                    self::save('live');
                } elseif (in_array($action, ['update_page_template_post_meta','inline-save','autosave',
                    'delete-post','trash-post','add-meta','delete-meta','set-post-thumbnail'], true)) {
                    throw new RuntimeException('unsupported_route');
                }
                return;
            }
            if ($pagenow === 'post.php' && is_admin()) {
                if ($posted || $action === 'editpost') {
                    self::save('backend');
                } elseif (Runtime::selected((int) ($_GET['post'] ?? 0))) {
                    self::check($action === 'edit', 'unsupported_route');
                    self::open('backend', (int) $_GET['post']);
                }
            } elseif (!$posted && isset($_GET['fb-edit']) && Runtime::selected((int) ($_GET['page_id'] ?? 0))) {
                self::open('live', (int) $_GET['page_id']);
            } elseif (is_admin() && (($pagenow === 'revision.php' && $action === 'restore')
                || ($pagenow === 'edit.php' && ($posted || array_intersect(['edit','trash','delete'],
                    [$action, $_REQUEST['action2'] ?? '']))))) {
                throw new RuntimeException('unsupported_route');
            }
        } catch (Throwable $e) {
            self::refuse($e);
        }
    }

    private static function heartbeat(array $data): void {
        $wp = $data['wp-refresh-post-lock']['post_id'] ?? null;
        $live = $data['fusion-post-lock-id'] ?? null;
        self::check(!isset($data['wp_autosave']), 'autosave_disabled');
        if (!$wp && !$live) {
            return;
        }
        $id = (int) ($wp ?: $live);
        self::check(!($wp && $live) && (string) ($wp ?: $live) === (string) $id && Runtime::selected($id),
            'lock_target');
        $state = self::begin($id);
        Runtime::verify($state, $live ? 'live' : 'backend', json_decode($data['ca_token'] ?? '', true) ?: []);
        self::commit();
        // Continue with the original WordPress nonce checks and lock renewal.
        // A heartbeat cannot issue a new proof, even after reauthentication.
    }

    private static function options(array $state): array {
        $meta = array_column($state['meta'], 'meta_value','meta_key');
        self::check(($meta['_wp_page_template'] ?? '') === '100-width.php' && isset($meta['_fusion']),
            'unsupported_template');
        $options = unserialize($meta['_fusion'], ['allowed_classes'=>false]);
        self::check(is_array($options) && serialize($options) === $meta['_fusion'], 'invalid_options');
        return $options;
    }

    private static function open(string $mode, int $id): void {
        $state = self::begin($id);
        $options = self::options($state);
        $cfg = ['mode'=>$mode, 'token'=>Runtime::token($state, $mode),
            'recoveryScope'=>hash('sha256', wp_json_encode([WP_HOME, get_current_blog_id(), get_current_user_id(), $id])),
            'baseline'=>['content'=>$state['post']['post_content'], 'template'=>'100-width.php',
                'builderStatus'=>'active','layout'=>$options['layout'] ?? 'default'],
            'ajaxUrl'=>admin_url('admin-ajax.php'), 'editUrl'=>admin_url("post.php?post=$id&action=edit"),
            'liveUrl'=>home_url("/?page_id=$id&fb-edit=1"), 'previewUrl'=>home_url("/?page_id=$id&preview=true")];
        self::commit();
        nocache_headers();
        $inject = static function () use ($cfg, $state, $id, $mode) {
            static $done = false;
            if ($done) {
                return;
            }
            $done = true;
            try {
                // Never attach a newer proof to an older WordPress buffer.
                self::check(get_post($id)->post_content === $state['post']['post_content']
                    && get_post_meta($id, '_fusion', true) === self::options($state)
                    && get_post_meta($id, '_wp_page_template', true) === '100-width.php'
                    && get_post_meta($id, 'fusion_builder_status', true) === 'active', 'stale_load');
                Runtime::verify(Edit::native_snapshot($id), $mode, $cfg['token']);
                echo '<style>', file_get_contents(__DIR__.'/adapter.css'), '</style>',
                    '<script>window.ClassicAvadaLab=', wp_json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP), ';',
                    file_get_contents(__DIR__.'/source-coverage.js'),
                    file_get_contents(__DIR__.'/recovery.js'),
                    file_get_contents(__DIR__.'/adapter.js'), '</script>';
            } catch (Throwable $e) {
                self::refuse($e);
            }
        };
        add_action($mode === 'backend' ? 'admin_head' : 'wp_head', $inject, 0);
        if ($mode === 'live') {
            add_action('wp_print_scripts', $inject, 0);
        }
    }

    private static function save(string $mode): void {
        $p = wp_unslash($_POST);
        $id = (int) ($p[$mode === 'live' ? 'post_id' : 'post_ID'] ?? 0);
        self::check($_SERVER['REQUEST_METHOD'] === 'POST' && !$_GET &&
            ($_SERVER['HTTP_ORIGIN'] ?? '') === WP_HOME &&
            preg_match('/^[0-9a-f]{32}$/D', $p['ca_request'] ?? '') === 1 &&
            in_array($p['ca_mode'] ?? '', $mode === 'live' ? ['save','exit'] : ['save','preview','transition'], true),
            'unverified_dispatch');
        self::check(!$_FILES, 'unexpected_upload');
        self::$request = $p['ca_request'];
        self::$token = json_decode($p['ca_token'] ?? '', true) ?: [];
        self::$before = self::begin($id, true);
        Runtime::verify(self::$before, $mode, self::$token);
        require_once ABSPATH.'wp-admin/includes/post.php';
        self::check(!wp_check_post_lock($id), 'locked');
        self::$intent = json_decode($p['ca_intent'] ?? '', true) ?: [];
        self::$intentHash = hash('sha256', $p['ca_intent'] ?? '');
        $body = self::$intent['content'] ?? null;
        self::check(is_string($body) && $body !== '' && strlen($body) <= 131072, 'content_size_limit');
        self::check(count(self::$intent) === 4 && (self::$intent['template'] ?? '') === '100-width.php'
            && (self::$intent['builderStatus'] ?? '') === 'active'
            && in_array(self::$intent['layout'] ?? '', ['default','wide','boxed'], true), 'invalid_intent');
        self::validateContent(self::$before['post']['post_content'], $body);
        $layout = self::options(self::$before)['layout'] ?? 'default';
        if ($mode === 'backend') {
            // Fail before the native handler can act on an unrelated object,
            // a featured image, custom CSS, attachment or publication request.
            $allowed = '_wpnonce _wp_http_referer user_ID action originalaction post_author post_type ' .
                'original_post_status referredby post_ID meta-box-order-nonce closedpostboxesnonce ' .
                'post_title samplepermalinknonce content fusion_settings_nonce fusion_use_builder wp-preview ' .
                'hidden_post_status post_status hidden_post_password hidden_post_visibility visibility post_password ' .
                'mm jj aa hh mn ss hidden_mm cur_mm hidden_jj cur_jj hidden_aa cur_aa hidden_hh cur_hh ' .
                'hidden_mn cur_mn original_publish parent_id page_template menu_order _thumbnail_id ' .
                'fusion_builder_nonce _fusion _fusion_builder_custom_css _fusion_google_fonts avada_media ' .
                'meta _ajax_nonce metakeyselect metakeyinput metavalue _ajax_nonce-add-meta advanced_view ' .
                'post_name post_author_override hue saturation lightness alpha container_hundred_percent_animation_speed ' .
                'save ca_token ca_request ca_mode ca_intent';
            $post = self::$before['post'];
            foreach (['mm','jj','aa','hh','mn'] as $part) {
                self::check(isset($p[$part], $p['hidden_'.$part])
                    && is_string($p[$part]) && ctype_digit($p[$part])
                    && is_string($p['hidden_'.$part]) && ctype_digit($p['hidden_'.$part])
                    && (int) $p[$part] === (int) $p['hidden_'.$part], 'unsupported_date_edit');
            }
            self::check(!array_diff(array_keys($p), explode(' ', $allowed))
                && ($p['user_ID'] ?? '') === $post['post_author'] && ($p['original_post_status'] ?? '') === 'draft'
                && ($p['post_name'] ?? null) === $post['post_name'] && ($p['menu_order'] ?? '') === $post['menu_order']
                && ($p['_thumbnail_id'] ?? '') === '-1' && ($p['_fusion_builder_custom_css'] ?? '') === ''
                && ($p['metakeyselect'] ?? '') === '#NONE#' && ($p['avada_media'] ?? '') === '""'
                && ($p['_fusion_google_fonts'] ?? '') === '""' && ($p['_fusion']['layout'] ?? 'default') === $layout,
                'unsupported_backend_fields');
            $mid = array_column(self::$before['meta'],'meta_id','meta_key')['fusion_builder_status'];
            self::check(($p['action'] ?? '') === 'editpost' && ($p['post_ID'] ?? '') === (string) $id
                && ($p['post_type'] ?? '') === 'page' && ($p['post_status'] ?? '') === 'draft'
                && ($p['post_title'] ?? null) === $post['post_title'] && ($p['content'] ?? null) === $body
                && ($p['page_template'] ?? '') === '100-width.php' && ($p['fusion_use_builder'] ?? '') === 'active'
                && ($p['post_author'] ?? '') === $post['post_author'] && ($p['post_author_override'] ?? '') === $post['post_author']
                && in_array($p['parent_id'] ?? null, ['', '0'], true) && empty($p['post_password']) && empty($p['wp-preview'])
                && empty($p['metakeyinput']) && empty($p['metavalue']) && !isset($p['publish'])
                && ($p['meta'] ?? []) === [$mid=>['key'=>'fusion_builder_status','value'=>'active']]
                && self::$intent['layout'] === $layout && wp_verify_nonce($p['_wpnonce'] ?? '', "update-post_$id"),
                'backend_form');
            add_filter('wp_redirect', [self::class,'backendDone'], PHP_INT_MAX, 2);
        } else {
            $keys = ['action','post_id','fusion_load_nonce','custom','builder_id','query','post_content',
                'option_name','meta_values','ca_mode','ca_intent','ca_token','ca_request'];
            self::check(!array_diff(array_keys($p), $keys) && ($p['post_id'] ?? '') === (string) $id
                && ($p['query'] ?? []) === ['page_id'=>(string) $id] && ($p['custom'] ?? null) === ''
                && ($p['option_name'] ?? null) === 'fusion_options'
                && preg_match('/^[a-f0-9]{32}$/D', $p['builder_id'] ?? '')
                && ($p['post_content'] ?? self::$before['post']['post_content']) === $body, 'live_form');
            if (isset($p['post_content'])) {
                self::$outcomes[] = 'content';
            }
            if (isset($p['meta_values'])) {
                parse_str($p['meta_values'], $meta);
                self::check(!array_diff(array_keys($meta), ['_fusion','fusion_builder_status','_wp_page_template'])
                    && ($meta['_fusion']['layout'] ?? 'default') === self::$intent['layout']
                    && ($meta['_wp_page_template'] ?? '100-width.php') === '100-width.php'
                    && ($meta['fusion_builder_status'] ?? 'active') === 'active', 'live_metadata');
                self::$outcomes[] = 'page_options';
            } else {
                self::check(self::$intent['layout'] === $layout, 'unsubmitted_layout');
            }
            self::check((bool) self::$outcomes, 'empty_live_save');
            add_filter('wp_die_ajax_handler', static fn() => [self::class,'liveDone'], PHP_INT_MAX);
        }
        self::$writing = $id;
        ob_start();
        self::$buffer = ob_get_level();
    }

    private static function validateContent(string $before, string $body): void {
        // This version only supports native text edits on the primed fixture.
        // Preserve every shortcode and attribute. No new shortcode, script or URL.
        $parts = static fn($s) => preg_split('/(\[[^\[\]]+\])/', $s, -1, PREG_SPLIT_DELIM_CAPTURE);
        $a = $parts($before);
        $b = $parts($body);
        self::check(count($a) === count($b), 'structure_changed');
        foreach ($b as $i=>$part) {
            if ($a[$i] !== $part) {
                // This exact opening tag is the unstyled Text Block expanded by
                // the licensed backend settings dialog. Do not generalize to
                // arbitrary attributes, custom HTML or styled blocks.
                if ($a[$i] === '[fusion_text]' &&
                    hash('sha256', $part) === '3f87d538c0361775f4257fb7d186e357e7c51fced69c0b5a96e1160c7242c735') {
                    continue;
                }
                self::check($i > 0 && $i % 2 === 0 && preg_match('/^\[fusion_(text|title)[\s\]]/', $a[$i-1])
                    && !strpbrk($part, '[]') && trim(wp_strip_all_tags($part)) !== ''
                    && wp_kses($part, ['p'=>[], 'br'=>[], 'strong'=>[], 'em'=>[], 'b'=>[], 'i'=>[]]) === $part,
                    'unsupported_content');
            }
        }
    }

    public static function backendDone(string $location, int $status): never {
        try {
            parse_str((string) wp_parse_url($location, PHP_URL_QUERY), $params);
            self::check($status === 302 && wp_parse_url($location, PHP_URL_PATH) === '/wp-admin/post.php'
                && ($params['post'] ?? '') === (string) self::$writing
                && ($params['action'] ?? '') === 'edit', 'unexpected_redirect');
            self::finish();
        } catch (Throwable $e) {
            self::refuse($e);
        }
    }

    public static function liveDone(): never {
        try {
            self::check(http_response_code() === 200 && ob_get_level() === self::$buffer, 'unexpected_response');
            $json = json_decode(ob_get_contents(), true);
            $results = $json['data']['success'] ?? null;
            self::check(($json['success'] ?? null) === true && count($json) === 2 && is_array($results)
                && array_keys($json['data']) === ['success'] && count($results) === count(self::$outcomes),
                'live_scope_failure');
            foreach (self::$outcomes as $key) {
                self::check(is_string($results[$key] ?? null) && trim($results[$key]) !== '', 'missing_ack');
            }
            self::finish();
        } catch (Throwable $e) {
            self::refuse($e);
        }
    }

    private static function finish(): never {
        $id = self::$writing;
        $after = Edit::native_snapshot($id, true);
        self::verifySave($after);
        $expected = Edit::advance_native_version($id, $after);
        self::$committing = true;
        self::commit();
        clean_post_cache($id);
        wp_cache_delete(Edit::VERSION_PREFIX.$id, 'options');
        self::check(Edit::native_snapshot($id) === $expected, 'unverified_commit');
        self::respond(['status'=>'saved','page_id'=>$id,'session_id'=>self::$token['session_id'],
            'request_id'=>self::$request,'base_snapshot'=>self::$token['snapshot'],
            'generation'=>self::$token['generation'],'version'=>(int) $expected['version']['option_value'],
            'source_hash'=>hash('sha256', $after['post']['post_content']), 'intent_hash'=>self::$intentHash,
            'verified'=>true], 200);
    }

    private static function verifySave(array $after): void {
        $before = self::$before;
        $post = $after['post'];
        $expected = $before['post'];
        $expected['post_content'] = self::$intent['content'];
        // WordPress may advance a floating draft date to the save time.
        // Never acknowledge a scheduled date or a changed GMT date.
        if ($post['post_date'] !== $expected['post_date']) {
            self::check($post['post_date_gmt'] === '0000-00-00 00:00:00'
                && $post['post_date'] === $post['post_modified'], 'unsupported_date_edit');
            $expected['post_date'] = $post['post_date'];
        }
        foreach (['post_modified','post_modified_gmt'] as $key) {
            $expected[$key] = $post[$key];
        }
        self::check($expected === $post, 'parent_changed');
        foreach (['settings','record','version','generation','scope_hash'] as $key) {
            self::check($before[$key] === $after[$key], 'protected_state_changed');
        }
        $fixed = static fn($s) => array_values(array_filter($s['meta'],
            static fn($m)=>!in_array($m['meta_key'], ['_edit_lock','_fusion'], true)));
        self::check($fixed($before) === $fixed($after), 'metadata_changed');
        $options = self::options($before);
        // The two native serializers differ only in these seven default
        // omissions on this primed fixture. Preserve other option values.
        $options['layout'] = self::$intent['layout'];
        $normalize = static function ($options) {
            foreach (['layout','bg_repeat','displayed_menu','page_title_bar','content_bg_repeat','sidebar_sticky'] as $k) {
                if (($options[$k] ?? null) === 'default') {
                    unset($options[$k]);
                }
            }
            foreach (['page_transitions','container_hundred_percent_animation'] as $k) {
                if (($options[$k] ?? null) === '') {
                    unset($options[$k]);
                }
            }
            ksort($options);
            return $options;
        };
        self::check($normalize($options) === $normalize(self::options($after)), 'page_options_changed');
        $n = count($before['revisions']);
        self::check(array_slice($after['revisions'], 0, $n) === $before['revisions'] &&
            array_slice($after['revision_meta'], 0, $n, true) === $before['revision_meta'], 'prior_revision_changed');
        $delta = count($after['revisions']) - $n;
        self::check($delta === ($post['post_content'] === $before['post']['post_content'] ? 0 : 1), 'revision_count');
        if ($delta) {
            $revision = $after['revisions'][$n];
            self::check($revision['post_status'] === 'inherit' && $revision['post_content'] === $post['post_content']
                && $revision['post_title'] === $post['post_title'] && !wp_is_post_autosave((int) $revision['ID']),
                'revision_mismatch');
        }
    }
}
