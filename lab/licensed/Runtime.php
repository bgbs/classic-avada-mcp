<?php
declare(strict_types=1);

namespace AvadaMcp\Lab;

use AvadaMcp\Foundation\ChangeReceipt;
use AvadaMcp\Foundation\DraftWriteGate;
use AvadaMcp\Tests\LocalDraftEditExperiment as Edit;
use RuntimeException;

/** Private, single-site PHP development server. Never loaded by the plugin. */
final class Runtime {
    public const KIND = 'licensed-local-editor-v1';

    public static function local(): bool {
        return PHP_SAPI === 'cli-server'
            && ($_SERVER['REMOTE_ADDR'] ?? '') === '127.0.0.1'
            && defined('CLASSIC_AVADA_MCP_LICENSED_LAB')
            && is_int(CLASSIC_AVADA_MCP_LICENSED_LAB) && CLASSIC_AVADA_MCP_LICENSED_LAB > 0
            && defined('CLASSIC_AVADA_MCP_LOCAL_DRAFT_SCOPE')
            && !defined('CLASSIC_AVADA_MCP_STAGING_DRAFT_GRANT')
            && wp_get_environment_type() === 'local' && !is_multisite()
            && defined('WP_HOME') && defined('WP_SITEURL') && WP_HOME === WP_SITEURL
            && WP_HOME === 'http://127.0.0.1:' . (int) ($_SERVER['SERVER_PORT'] ?? 0)
            && WP_HOME === 'http://' . ($_SERVER['HTTP_HOST'] ?? '');
    }

    public static function permitted(int $id): bool {
        global $wp_version;
        if (!self::local() || $id !== CLASSIC_AVADA_MCP_LICENSED_LAB ||
            $wp_version !== '7.2' || wp_using_ext_object_cache() ||
            DraftWriteGate::mode() !== 'explicit_local_only' || !DraftWriteGate::authorized() ||
            get_stylesheet() !== 'Avada' || wp_get_theme()->get('Version') !== '7.17.3' ||
            !defined('FUSION_CORE_VERSION') || FUSION_CORE_VERSION !== '5.17.3' ||
            !defined('FUSION_BUILDER_VERSION') || FUSION_BUILDER_VERSION !== '3.17.3' ||
            !current_user_can('edit_post', $id) || !has_filter('awb_role_manager_access_capability')) {
            return false;
        }
        $plugins = get_option('active_plugins');
        sort($plugins);
        if ($plugins !== ['classic-avada-mcp/avada-mcp.php','fusion-builder/fusion-builder.php',
                'fusion-core/fusion-core.php','mcp-adapter/mcp-adapter.php']) {
            return false;
        }
        foreach (['backend_builder_edit','live_builder_edit','page_options'] as $context) {
            $cap = apply_filters('awb_role_manager_access_capability','edit_','page',$context,$id);
            if (!is_string($cap) || !$cap || !current_user_can($cap,$id)) {
                return false;
            }
        }
        return self::reviewed();
    }

    private static function reviewed(): bool {
        static $ok = null;
        if ($ok !== null) {
            return $ok;
        }
        $roots = ['T/' => get_template_directory() . '/', 'B/' => WP_PLUGIN_DIR . '/fusion-builder/',
            'C/' => WP_PLUGIN_DIR . '/fusion-core/'];
        $manifest = json_decode((string) file_get_contents(__DIR__ . '/reviewed.json'), true);
        if (!is_array($manifest) || count($manifest) !== 41) {
            return false;
        }
        foreach ($manifest as $path => $sha) {
            $dir = $roots[substr($path,0,2)] ?? null;
            $file = $dir ? $dir . substr($path,2) : ABSPATH . $path;
            if (!is_file($file) || hash_file('sha256',$file) !== $sha) {
                return $ok = false;
            }
        }
        return $ok = true;
    }

    /** Retain this descriptor through commit, independent of nested snapshot reads. */
    public static function holdGeneration() {
        $file = getenv('MCP_CI_GENERATION_FILE');
        if (!$file || realpath($file) !== $file || str_starts_with($file, realpath(ABSPATH) . '/')) {
            throw new RuntimeException('generation_unavailable');
        }
        $fp = @fopen($file,'rb');
        if (!$fp || !flock($fp,LOCK_SH | LOCK_NB)) {
            throw new RuntimeException('generation_unavailable');
        }
        $stat = fstat($fp);
        if (!$stat || ($stat['mode'] & 0170777) !== 0100600 || $stat['nlink'] !== 1 ||
            !preg_match('/^[0-9a-f]{64}\n$/D', (string) stream_get_contents($fp,66))) {
            throw new RuntimeException('generation_unavailable');
        }
        return $fp;
    }

    public static function fingerprint(array $state, string $surface): string {
        // An ordinary heartbeat can change only lock bookkeeping. All revisions,
        // template/options, private ledger and the monotonic version are bound.
        $state['meta'] = array_values(array_filter($state['meta'],static fn($r) => $r['meta_key'] !== '_edit_lock'));
        return ChangeReceipt::snapshot(self::KIND, [$surface,hash('sha256',serialize($state))]);
    }

    public static function token(array $state, string $surface): array {
        $id = (int) $state['post']['ID'];
        $hash = self::fingerprint($state,$surface);
        $version = (int) $state['version']['option_value'];
        $session = bin2hex(random_bytes(16));
        // The generation file itself never leaves the server.
        $generation = hash('sha256',$state['generation']);
        return ['page_id'=>$id, 'version'=>$version, 'snapshot'=>$hash, 'session_id'=>$session,
            'generation'=>$generation,'surface'=>$surface,
            'receipt'=>ChangeReceipt::issue(self::KIND,$id,$hash,$hash,[$surface,$version,$generation,$session])];
    }

    public static function verify(array $state, string $surface, array $token): void {
        $hash = self::fingerprint($state,$surface);
        $id = (int) $state['post']['ID'];
        $version = (int) $state['version']['option_value'];
        $generation = hash('sha256',$state['generation']);
        $session = $token['session_id'] ?? '';
        if (count($token) !== 7 || ($token['page_id'] ?? null) !== $id ||
            ($token['surface'] ?? null) !== $surface || ($token['version'] ?? null) !== $version ||
            ($token['generation'] ?? null) !== $generation || ($token['snapshot'] ?? null) !== $hash ||
            !is_string($session) || !preg_match('/^[a-f0-9]{32}$/D',$session) ||
            !is_array($token['receipt'] ?? null) ||
            !ChangeReceipt::verify($token['receipt'],self::KIND,$id,$hash,$hash,[$surface,$version,$generation,$session])) {
            throw new RuntimeException('stale_load');
        }
    }
}
