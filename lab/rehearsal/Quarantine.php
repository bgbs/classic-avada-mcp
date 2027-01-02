<?php
declare(strict_types=1);

namespace AvadaMcp\Rehearsal;

use RuntimeException;

/**
 * One pinned disposable draft. Install from the MU loader independently
 * of consent. Closing, consuming or corrupting a grant must not release it.
 * No filter grants a capability or substitutes for a nonce check.
 */
final class Quarantine {
    private static int $page = 0;
    private static bool $writing = false;

    public static function boot(int $id): void {
        if ($id < 1 || self::$page !== 0) {
            throw new RuntimeException('invalid_quarantine_target');
        }
        self::$page = $id;
        add_action('shutdown', static function () { self::$writing = false; }, PHP_INT_MIN);
        add_action('wp_loaded', static function () {
            global $pagenow;
            foreach ([$_GET, $_POST, $_REQUEST] as $input) {
                if (self::blocked((string) $pagenow, wp_doing_ajax(), $input)) {
                    self::stop();
                }
            }
        }, PHP_INT_MIN);
        // A pretty permalink may not expose its post ID until the main query.
        add_action('wp', static function () {
            if (self::builder($_GET) && self::target(get_queried_object_id())) {
                self::stop();
            }
        }, PHP_INT_MIN);
        add_filter('rest_pre_dispatch', static function ($result, $server, $request) {
            if (is_wp_error($result) || in_array($request->get_method(), ['GET','HEAD','OPTIONS'], true)) {
                return $result;
            }
            if (preg_match('~^/wp/v2/pages/([0-9]+)(?:/|$)~i', $request->get_route(), $m)
                && (self::target($m[1]) || self::target($request->get_param('id'))
                    || self::target($request->get_param('parent')))) {
                return new \WP_Error('draft_quarantined', 'This test draft is protected. No changes were saved.', ['status'=>409]);
            }
            return $result;
        }, PHP_INT_MIN, 3);

        // WordPress API backstops also cover calls without a browser route.
        foreach (['pre_delete_post','pre_trash_post','pre_untrash_post'] as $hook) {
            add_filter($hook, static fn($result, $post) => self::target($post->ID) ? false : $result, PHP_INT_MAX, 2);
        }
        add_filter('wp_insert_post_empty_content', static function ($empty, $post) {
            $id = (int) ($post['ID'] ?? 0);
            if (self::target($id)) {
                return $empty || !self::$writing || $id !== self::$page || ($post['post_status'] ?? '') !== 'draft'
                    || ($post['post_type'] ?? '') !== 'page';
            }
            if (($post['post_type'] ?? '') === 'revision' && self::target($post['post_parent'] ?? 0)) {
                return $empty || !self::$writing || $id !== 0 || ($post['post_status'] ?? '') !== 'inherit'
                    || str_contains((string) ($post['post_name'] ?? ''), '-autosave-');
            }
            return $empty;
        }, PHP_INT_MAX, 2);
        foreach (['add','update','delete'] as $method) {
            add_filter($method.'_post_metadata', static function ($result, $id, $key, $value, $extra = false) use ($method) {
                if ($method === 'delete' && $extra && self::globalDeleteTouchesDraft($key)) {
                    return false;
                }
                return self::target($id) && (!self::$writing || $key === '_edit_lock') ? false : $result;
            }, PHP_INT_MAX, 5);
        }
        foreach (['update','delete'] as $method) {
            add_filter($method.'_post_metadata_by_mid', static function ($result, $mid) {
                // The approved structural writer never writes metadata by row ID.
                return self::metadataTarget($mid) ? false : $result;
            }, PHP_INT_MAX, 2);
        }
    }

    /** Only the store holding the live one-attempt claim may enter core persistence. */
    public static function persist(int $id, callable $fn): mixed {
        if ($id < 1 || $id !== self::$page || self::$writing || !RehearsalStore::claimed($id)
            || !current_user_can('manage_options') || !current_user_can('edit_post', $id)) {
            throw new RuntimeException('draft_quarantined');
        }
        self::$writing = true;
        try {
            return $fn();
        } finally {
            self::$writing = false;
        }
    }

    private static function target(mixed $value): bool {
        if (!is_int($value) && !is_string($value)) {
            return false;
        }
        $id = abs((int) $value);
        return $id > 0 && ($id === self::$page || (int) wp_is_post_revision($id) === self::$page);
    }

    private static function metadataTarget(mixed $mid): bool {
        $meta = get_metadata_by_mid('post', (int) $mid);
        return $meta && self::target($meta->post_id);
    }

    private static function globalDeleteTouchesDraft(string $key): bool {
        global $wpdb;
        // delete_metadata(..., true) ignores the submitted object ID.
        $found = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id
            WHERE m.meta_key=%s AND (p.ID=%d OR (p.post_parent=%d AND p.post_type='revision')) LIMIT 1",
            $key, self::$page, self::$page
        ));
        return $wpdb->last_error !== '' || $found !== null;
    }

    private static function builder(array $fields): bool {
        return isset($fields['fb-edit']) || isset($fields['fb_iframe']) || isset($fields['preview']);
    }

    private static function ids(array $fields): bool {
        foreach (['post_ID','post_id','post','page_id','p','preview_id'] as $field) {
            if (self::target($fields[$field] ?? null)) {
                return true;
            }
        }
        return false;
    }

    private static function tagged(mixed $token): bool {
        if (is_string($token)) {
            $token = json_decode(wp_unslash($token), true, 8);
        }
        return is_array($token) && self::target($token['page_id'] ?? null);
    }

    private static function blocked(string $script, bool $ajax, array $fields): bool {
        $action = $fields['action'] ?? '';
        $data = is_array($fields['data'] ?? null) ? $fields['data'] : [];
        if (self::tagged($fields['ca_token'] ?? null) || self::tagged($data['ca_token'] ?? null)) {
            return true;
        }
        if ($ajax) {
            if ($action === 'heartbeat') {
                foreach (['wp_autosave','wp-refresh-post-lock'] as $part) {
                    if (is_array($data[$part] ?? null) && self::ids($data[$part])) {
                        return true;
                    }
                }
                return self::target($data['fusion-post-lock-id'] ?? null);
            }
            if ($action === 'delete-meta') {
                return self::metadataTarget($fields['id'] ?? 0);
            }
            if (in_array($action, ['trash-post','delete-post','untrash-post','delete-page'], true)) {
                return self::target($fields['id'] ?? null) || self::ids($fields);
            }
            if (in_array($action, ['fusion_app_save_post_content','update_page_template_post_meta',
                'fusion_release_post_lock','fusion_get_post_lock_data','wp-remove-post-lock','inline-save',
                'autosave','add-meta','set-post-thumbnail','wp-fullscreen-save-post'], true)) {
                return self::ids($fields) || (is_array($fields['query'] ?? null) && self::ids($fields['query']));
            }
            return false;
        }
        if ($script === 'post.php' || self::builder($fields)) {
            return self::ids($fields);
        }
        if ($script === 'revision.php') {
            return self::target($fields['revision'] ?? null);
        }
        if ($script === 'edit.php' && (isset($fields['bulk_edit']) || isset($fields['action']) || isset($fields['action2']))) {
            foreach (['post','media','ids'] as $name) {
                $values = $fields[$name] ?? [];
                foreach (is_array($values) ? $values : explode(',', (string) $values) as $id) {
                    if (self::target($id)) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    private static function stop(): never {
        nocache_headers();
        wp_send_json(['status'=>'conflict','reason'=>'draft_quarantined',
            'message'=>'This test draft is protected. No changes were saved.'], 409);
        exit;
    }
}
