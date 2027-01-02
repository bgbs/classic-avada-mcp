<?php
declare(strict_types=1);

namespace AvadaMcp\Rehearsal;

use AvadaMcp\Lab\DraftEngine;
use AvadaMcp\Lab\DraftStorageError;
use AvadaMcp\Foundation\DraftWriteGate;

require_once dirname(__DIR__).'/licensed/DraftEngine.php';

/** Local-only transport and storage adapter. No hosted or CLI writer. */
final class RehearsalStore extends DraftEngine {
    private static ?Approval $active = null;
    private static bool $dispatching = false;

    public static function loopback(): bool {
        return PHP_SAPI === 'cli-server' && ($_SERVER['REMOTE_ADDR'] ?? '') === '127.0.0.1'
            && ($_SERVER['SERVER_NAME'] ?? '') === '127.0.0.1'
            && !array_intersect(['HTTP_FORWARDED','HTTP_X_FORWARDED_FOR','HTTP_X_FORWARDED_HOST',
                'HTTP_X_FORWARDED_PROTO','HTTP_X_REAL_IP'], array_keys($_SERVER))
            && defined('WP_HOME') && defined('WP_SITEURL') && WP_HOME === WP_SITEURL
            && WP_HOME === 'http://127.0.0.1:'.(int) ($_SERVER['SERVER_PORT'] ?? 0)
            && WP_HOME === 'http://'.($_SERVER['HTTP_HOST'] ?? '')
            && wp_get_environment_type() === 'local' && !is_multisite();
    }

    public static function control(): Approval {
        if (!self::loopback()) throw new Refusal('local_only');
        return new Approval(CLASSIC_AVADA_REHEARSAL['directory'], ABSPATH);
    }

    protected static function configuration(): array {
        return (self::$active ?? self::control())->scope();
    }

    /** Verify the pinned deployment independently of any changing grant. */
    private static function reviewed(): bool {
        global $wp_version;
        if (PHP_VERSION_ID < 80100 || PHP_VERSION_ID >= 80500 || $wp_version !== '7.2' || !defined('AVADA_MCP_VERSION') || AVADA_MCP_VERSION !== '0.4.0-beta.2'
            || !defined('FUSION_BUILDER_VERSION') || FUSION_BUILDER_VERSION !== '3.17.3'
            || !defined('FUSION_CORE_VERSION') || FUSION_CORE_VERSION !== '5.17.3'
            || get_template() !== 'Avada' || get_stylesheet() !== 'Avada' || wp_get_theme()->get('Version') !== '7.17.3'
            || get_file_data(WP_PLUGIN_DIR.'/mcp-adapter/mcp-adapter.php', ['v'=>'Version'])['v'] !== '0.7.4'
            || wp_using_ext_object_cache() || (defined('WP_CACHE') && WP_CACHE)
            || !defined('DISABLE_WP_CRON') || !DISABLE_WP_CRON
            || !defined('WP_HTTP_BLOCK_EXTERNAL') || !WP_HTTP_BLOCK_EXTERNAL || DraftWriteGate::available()) {
            return false;
        }
        foreach (['CLASSIC_AVADA_MCP_LOCAL_DRAFT_SCOPE', 'CLASSIC_AVADA_MCP_LOCAL_EDIT_SCOPE',
            'CLASSIC_AVADA_MCP_STAGING_DRAFT_GRANT','CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE','CLASSIC_AVADA_MCP_LICENSED_LAB'] as $c) {
            if (defined($c)) return false;
        }
        $plugins = get_option('active_plugins');
        if (!is_array($plugins)) return false;
        sort($plugins);
        if ($plugins !== ['classic-avada-mcp/avada-mcp.php','fusion-builder/fusion-builder.php',
            'fusion-core/fusion-core.php','mcp-adapter/mcp-adapter.php']) return false;
        foreach (['object-cache.php','db.php','advanced-cache.php','sunrise.php'] as $file) {
            if (file_exists(WP_CONTENT_DIR.'/'.$file)) return false;
        }
        $mu = [];
        foreach (wp_get_mu_plugins() as $loader) {
            if (realpath($loader) !== $loader) return false;
            $mu[basename($loader)] = hash_file('sha256', $loader);
        }
        ksort($mu);
        if (!$mu || $mu !== (CLASSIC_AVADA_REHEARSAL['mu'] ?? null)) return false;
        $manifestPath = dirname(__DIR__).'/licensed/reviewed.json';
        if (hash_file('sha256',$manifestPath) !== 'a101cd0b54d5fd1ad658b935fb6fbe545cadec7816828a63d966bee6bc85933b') {
            return false;
        }
        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        if (!is_array($manifest) || count($manifest) !== 41) return false;
        $roots = ['T/'=>get_template_directory().'/', 'B/'=>WP_PLUGIN_DIR.'/fusion-builder/', 'C/'=>WP_PLUGIN_DIR.'/fusion-core/'];
        foreach ($manifest as $path=>$hash) {
            $dir = $roots[substr($path,0,2)] ?? '';
            $file = $dir ? $dir.substr($path,2) : ABSPATH.$path;
            if (!is_file($file) || realpath($file) !== $file || hash_file('sha256', $file) !== $hash) return false;
        }
        return true;
    }

    public static function allowed(): bool {
        try {
            return self::authorized(CLASSIC_AVADA_REHEARSAL['page_id']);
        } catch (\Throwable $failure) {
            return false;
        }
    }

    protected static function authorized(int $id): bool {
        if (!self::loopback() || $id !== CLASSIC_AVADA_REHEARSAL['page_id'] ||
            !is_user_logged_in() || !current_user_can('manage_options') ||
            !current_user_can('edit_pages') || !current_user_can('edit_post',$id) ||
            !has_filter('awb_role_manager_access_capability')) return false;
        $scope = self::configuration();
        if ($scope['home'] !== WP_HOME || $scope['page_ids'] !== [$id] ||
            $scope['user_id'] !== get_current_user_id() || $scope['blog_id'] !== get_current_blog_id()) return false;
        foreach (['backend_builder_edit','live_builder_edit','page_options'] as $context) {
            $cap = apply_filters('awb_role_manager_access_capability', 'edit_', 'page', $context, $id);
            if (!is_string($cap) || !$cap || !current_user_can($cap,$id)) return false;
        }
        return self::reviewed();
    }

    private static function primed(array $state): void {
        $meta = array_column($state['meta'],'meta_value','meta_key');
        $body = $state['post']['post_content'];
        $last = $state['revisions'][array_key_last($state['revisions'])] ?? null;
        if (($meta['_wp_page_template'] ?? '') !== '100-width.php' || empty($meta['_fusion'])
            || !is_array(@unserialize($meta['_fusion'], ['allowed_classes'=>false])) ||
            !$last || $last['post_status'] !== 'inherit' || str_contains($last['post_name'],'-autosave-')
            || $last['post_content'] !== $body || $last['post_title'] !== $state['post']['post_title']) {
            throw new DraftStorageError('primed_revision_required');
        }
    }

    public static function preview_edits(int $id, string $hash, array $operations): array {
        Approval::operation($operations);
        self::primed(self::native_snapshot($id));
        $preview = parent::preview_edits($id, $hash, $operations);
        $preview['approval_digest'] = Approval::fingerprint('apply', $preview['proof']);
        return $preview;
    }

    public static function apply_edits(array $proof, mixed $confirm): array {
        return self::submit('apply', $proof, $confirm);
    }

    public static function revert_edits(array $proof, mixed $confirm): array {
        return self::submit('revert', $proof, $confirm);
    }

    private static function submit(string $verb, array $proof, mixed $confirm): array {
        $entered = false;
        try {
            if (self::$active || $confirm !== true || !self::allowed()) throw new Refusal('confirmation_or_access_required');
            $control = self::control();
            return $control->once($verb, $proof, static function () use ($verb,$proof,$control,&$entered) {
                self::$active = $control;
                $entered = true;
                try {
                    $result = $verb === 'apply' ? parent::apply_edits($proof,true) : parent::revert_edits($proof,true);
                    if (isset($result['revert_proof'])) {
                        $result['revert_approval_digest'] = Approval::fingerprint('revert', $result['revert_proof']);
                    }
                    return $result + ['consumed'=>true];
                } finally {
                    self::$active = null;
                }
            });
        } catch (\Throwable $failure) {
            if ($entered) return ['status'=>'needs_review','reason'=>'submission_interrupted'];
            return ['status'=>'refused','reason'=>$failure instanceof Refusal ? $failure->getMessage() : 'scope_unavailable'];
        }
    }

    /** Runs after the parent row lock, receipt, source, revisions and capacity checks. */
    protected static function validate_before_save(int $id, array $before, \WP_Post $post): void {
        parent::validate_before_save($id,$before,$post);
        self::primed($before);
        self::requireClaim($id);
    }

    private static function requireClaim(int $id): void {
        try {
            if (!self::$active || !self::authorized($id)) throw new Refusal('permission_changed');
            self::$active->assertClaim($id);
        } catch (\Throwable $e) {
            throw new DraftStorageError('approval_no_longer_valid');
        }
    }

    public static function claimed(int $id): bool {
        if (!self::$dispatching) return false;
        self::requireClaim($id);
        return true;
    }

    protected static function persist(int $id, callable $callback): mixed {
        self::requireClaim($id);
        if (self::$dispatching) throw new DraftStorageError('nested_draft_operation');
        self::$dispatching = true;
        try {
            $result = Quarantine::persist($id,$callback);
            // A slow core callback can outlive the remaining approval window.
            // Fail inside the transaction so the engine can verify rollback.
            self::requireClaim($id);
            return $result;
        } finally {
            self::$dispatching = false;
        }
    }
}
