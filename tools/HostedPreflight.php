<?php
declare(strict_types=1);

namespace AvadaMcp\Tools;

use Closure;
use RuntimeException;

/**
 * Operator diagnostic only. Every output field comes from fixed labels.
 * SQL projects bounded data in memory and never returns draft text.
 */
final class HostedPreflight {
    private const ACTIVE = ['classic-avada-mcp/avada-mcp.php', 'fusion-builder/fusion-builder.php',
        'fusion-core/fusion-core.php', 'mcp-adapter/mcp-adapter.php'];
    private const MANIFEST = 'a101cd0b54d5fd1ad658b935fb6fbe545cadec7816828a63d966bee6bc85933b';
    private const MARKER = '_classic_avada_mcp_draft_operation';
    private const LEDGER = '_classic_avada_mcp_draft_v1_';
    private const WEB = ['dedicated_application', 'web_runtime_and_origins', 'web_permissions',
        'native_editor_sessions', 'external_generation', 'complete_backup_and_recovery',
        'exact_artifact_and_hook_review', 'owner_approval'];

    private array $verified = [], $blocked = [], $unknown = self::WEB;

    private function check(string $code, bool $ok): bool {
        if ($ok) {
            $this->verified[] = $code;
        } else {
            $this->blocked[] = $code;
        }
        return $ok;
    }

    public static function failure(): array {
        $audit = new self();
        $audit->check('audit_incomplete', false);
        return $audit->report();
    }

    private function report(): array {
        return ['authorized'=>false, 'decision'=>$this->blocked ? 'blocked' : 'unverified',
            'verified'=>$this->verified, 'blocked'=>$this->blocked, 'unverified'=>$this->unknown];
    }

    private static function validInput(array $target): bool {
        if (count($target) !== 4 || !is_string($target['origin'] ?? null) || strlen($target['origin']) > 263
            || !is_int($target['blog_id'] ?? null) || $target['blog_id'] <= 0
            || !is_int($target['user_id'] ?? null) || $target['user_id'] <= 0
            || !array_key_exists('page_id', $target)
            || ($target['page_id'] !== null && (!is_int($target['page_id']) || $target['page_id'] <= 0))) {
            return false;
        }
        if (preg_match('~^http://127\\.0\\.0\\.1:([1-9][0-9]{3,4})$~D', $target['origin'], $m)) {
            return (int)$m[1] >= 1024 && (int)$m[1] <= 65535;
        }
        return preg_match('~^https://([a-z0-9.-]+\\.[a-z]{2,63})$~D', $target['origin'], $m) === 1
            && filter_var($m[1], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
            && !str_ends_with($m[1], '.localhost');
    }

    /** Refuse before accessing any site record unless the CLI identity matches the independent target. */
    public static function run(array $target): array {
        global $wpdb, $wp_version;
        $audit = new self();
        if (!$audit->check('private_target', self::validInput($target))
            || !$audit->check('cli_bootstrap', PHP_SAPI === 'cli' && defined('ABSPATH') && $wpdb instanceof \wpdb)) {
            return $audit->report();
        }
        $local = str_starts_with($target['origin'], 'http://');
        if ($local) {
            $audit->unknown[] = 'local_rehearsal_only';
        }
        $operator = $GLOBALS['current_user'] ?? null;
        if (!$audit->check($local ? 'loopback_environment' : 'staging_environment',
                wp_get_environment_type() === ($local ? 'local' : 'staging') && !is_multisite()
                && get_current_blog_id() === $target['blog_id'])
            || !$audit->check('expected_cli_operator', $operator instanceof \WP_User
                && $operator->ID === $target['user_id'] && !empty($operator->allcaps['manage_options'])
                && !empty($operator->allcaps['edit_pages']))
            || !$audit->check('configured_origin', (!defined('WP_HOME') || WP_HOME === $target['origin'])
                && (!defined('WP_SITEURL') || WP_SITEURL === $target['origin']))) {
            return $audit->report();
        }

        // Use the existing native handle directly. No WP data filters, reconnect,
        // config parsing, password lookup, or WordPress cache-populating getters.
        $db = $wpdb->dbh;
        $prefix = $wpdb->prefix;
        if (!$db instanceof \mysqli || !is_string($prefix) || !preg_match('/^[a-zA-Z0-9_]{1,48}$/D', $prefix)) {
            return self::failure();
        }
        $read = static function (string $sql) use ($db): array {
            if (!str_starts_with($sql, 'SELECT ') || str_contains($sql, ';')) {
                throw new RuntimeException();
            }
            $query = $db->query($sql);
            if (!$query instanceof \mysqli_result) {
                throw new RuntimeException();
            }
            return $query->fetch_all(MYSQLI_ASSOC);
        };
        // SET TRANSACTION applies only to the next transaction and fails inside
        // an existing one. Never implicitly commit an enclosing WP operation.
        if ((int)$read('SELECT @@autocommit AS enabled')[0]['enabled'] !== 1 ||
            !$db->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ') ||
            !$db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT)) {
            return self::failure();
        }
        try {
            $audit->storage($target, $read, $prefix);
        } finally {
            if (!$db->rollback()) {
                throw new RuntimeException();
            }
        }
        $audit->check('read_only_snapshot_rolled_back', true);
        if (in_array('stored_origins', $audit->verified, true)) {
            $audit->runtime($wp_version);
        }
        return $audit->report();
    }

    private function runtime(string $wordpress): void {
        $this->check('wordpress', $wordpress === '7.2');
        $this->check('php_cli', PHP_VERSION_ID >= 80100 && PHP_VERSION_ID < 80500);
        $this->check('classic_plugin', defined('AVADA_MCP_VERSION') && AVADA_MCP_VERSION === '0.4.0-beta.5');
        $this->check('builder', defined('FUSION_BUILDER_VERSION') && FUSION_BUILDER_VERSION === '3.17.3');
        $this->check('core', defined('FUSION_CORE_VERSION') && FUSION_CORE_VERSION === '5.17.3');
        $theme = WP_CONTENT_DIR.'/themes/Avada/';
        $this->check('theme', self::version($theme.'style.css') === '7.17.3');
        $this->check('adapter', self::version(WP_PLUGIN_DIR.'/mcp-adapter/mcp-adapter.php') === '0.7.4'
            && class_exists('WP\\MCP\\Core\\McpAdapter', false));
        $this->check('reviewed_runtime_files', self::reviewed($theme));
        $this->check('no_external_cache', !wp_using_ext_object_cache() && (!defined('WP_CACHE') || !WP_CACHE));
        $mu = !file_exists(WPMU_PLUGIN_DIR) || is_dir(WPMU_PLUGIN_DIR) && is_readable(WPMU_PLUGIN_DIR);
        if ($mu && is_dir(WPMU_PLUGIN_DIR)) {
            foreach (new \DirectoryIterator(WPMU_PLUGIN_DIR) as $entry) {
                if (str_ends_with(strtolower($entry->getFilename()), '.php')) {
                    $mu = false;
                    break;
                }
            }
        }
        $this->check('no_unreviewed_mu_loaders', $mu);
        $dropins = ['advanced-cache', 'object-cache', 'db', 'db-error', 'maintenance', 'install',
            'fatal-error-handler', 'php-error', 'sunrise', 'blog-deleted', 'blog-inactive', 'blog-suspended'];
        $this->check('no_dropins', !array_filter($dropins,
            static fn($name) => file_exists(WP_CONTENT_DIR.'/'.$name.'.php')));
        $scopes = ['LOCAL_DRAFT_SCOPE','STAGING_DRAFT_GRANT','LOCAL_EDIT_SCOPE','LICENSED_LAB','CI_EDIT_FIXTURE'];
        $this->check('known_write_scopes_absent', !defined('CLASSIC_AVADA_REHEARSAL') && !array_filter($scopes,
            static fn($name) => defined('CLASSIC_AVADA_MCP_'.$name)));
    }

    private static function version(string $file): ?string {
        if (!is_file($file) || is_link($file)) {
            return null;
        }
        $head = file_get_contents($file, false, null, 0, 8192);
        return preg_match('/^[ \t\/*#@]*Version:\s*([a-z0-9.\-]+)/mi', (string)$head, $m) ? $m[1] : null;
    }

    private static function reviewed(string $theme): bool {
        $json = file_get_contents(dirname(__DIR__).'/lab/licensed/reviewed.json');
        if (!is_string($json) || hash('sha256',$json) !== self::MANIFEST) {
            return false;
        }
        $manifest = json_decode($json,true,8,JSON_THROW_ON_ERROR);
        $roots = ['T/'=>$theme,'B/'=>WP_PLUGIN_DIR.'/fusion-builder/','C/'=>WP_PLUGIN_DIR.'/fusion-core/'];
        foreach ($manifest as $path=>$digest) {
            $root = $roots[substr($path,0,2)] ?? null;
            $file = $root ? $root.substr($path,2) : ABSPATH.$path;
            if (!is_file($file) || realpath($file) !== $file || hash_file('sha256',$file) !== $digest) {
                return false;
            }
        }
        return count($manifest) === 41;
    }

    private function storage(array $target, Closure $read, string $prefix): void {
        $options = $prefix.'options';
        $posts = $prefix.'posts';
        $meta = $prefix.'postmeta';
        $rows = $read("SELECT option_name, IF(OCTET_LENGTH(option_value)<=16384,option_value,NULL) AS v
            FROM $options WHERE option_name IN ('home','siteurl','active_plugins','template','stylesheet') LIMIT 6");
        $o = array_column($rows, 'v', 'option_name');
        if (!$this->check('stored_origins', count($rows) === count($o)
            && ($o['home'] ?? null) === $target['origin'] && ($o['siteurl'] ?? null) === $target['origin'])) {
            return;
        }
        $this->check('parent_theme', ($o['template'] ?? null) === 'Avada' && ($o['stylesheet'] ?? null) === 'Avada');
        $active = @unserialize((string)($o['active_plugins'] ?? ''), ['allowed_classes'=>false,'max_depth'=>2]);
        $this->check('active_plugins', is_array($active) && array_is_list($active)
            && !array_filter($active, static fn($v) => !is_string($v))
            && sort($active,SORT_STRING) && $active === self::ACTIVE);
        $engines = $read("SELECT TABLE_NAME AS n, ENGINE AS e FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('$options','$posts','$meta') LIMIT 4");
        $this->check('transactional_tables', count($engines) === 3 &&
            count(array_unique(array_column($engines,'n'))) === 3 && array_column($engines,'e') === array_fill(0,3,'InnoDB'));
        $key = $read("SELECT 1 AS present FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$options' AND NON_UNIQUE=0
            GROUP BY INDEX_NAME HAVING COUNT(*)=1 AND MAX(COLUMN_NAME)='option_name' AND MAX(SUB_PART) IS NULL LIMIT 1");
        $this->check('unique_option_name', count($key) === 1);
        $id = $target['page_id'];
        if ($id === null) {
            $this->unknown[] = 'no_selected_fixture';
            return;
        }
        $owner = $target['user_id'];
        $post = $read("SELECT ID FROM $posts WHERE ID=$id AND post_type='page' AND post_status='draft'
            AND post_author=$owner AND post_parent=0 AND post_password='' AND OCTET_LENGTH(post_content) BETWEEN 1 AND 131072 LIMIT 2");
        if (!$this->check('owned_unpublished_draft', count($post) === 1)) {
            return;
        }
        $rows = $read("SELECT meta_key, CASE
            WHEN meta_key='_fusion' AND OCTET_LENGTH(meta_value)<=131072 THEN meta_value
            WHEN meta_key IN ('_wp_page_template','fusion_builder_status','_classic_avada_mcp_draft_operation')
                AND OCTET_LENGTH(meta_value)<=128 THEN meta_value END AS v FROM $meta WHERE post_id=$id LIMIT 65");
        $values = [];
        foreach ($rows as $row) {
            $values[$row['meta_key']][] = $row['v'];
        }
        $this->check('metadata_bound', count($rows)<=64);
        $this->check('no_editor_lock', !isset($values['_edit_lock']));
        $this->check('active_builder', ($values['fusion_builder_status'] ?? []) === ['active']);
        $this->check('full_width_template', ($values['_wp_page_template'] ?? []) === ['100-width.php']);
        $fusion = $values['_fusion'] ?? [];
        $this->check('page_options', count($fusion)===1 && is_string($fusion[0])
            && is_array(@unserialize($fusion[0], ['allowed_classes'=>false,'max_depth'=>32])));
        $marker = $values[self::MARKER] ?? [];
        $this->check('completed_creation', count($marker) === 1 && is_string($marker[0])
            && $this->ledger($target,$read,$options,$marker[0]));
        $versions = $read("SELECT LEFT(option_value,10) AS v, autoload FROM $options
            WHERE option_name='_classic_avada_edit_version_$id' LIMIT 2");
        $this->check('version_and_inverse_room', count($versions) === 1
            && in_array($versions[0]['autoload'],['off','no'],true)
            && preg_match('/^[1-9][0-9]{0,8}$/D', $versions[0]['v']) === 1
            && (int)$versions[0]['v'] < 999999998);
        $revisions = $read("SELECT r.post_status='inherit' AND r.post_name NOT LIKE '%-autosave-%' AS ordinary,
            BINARY r.post_content=BINARY p.post_content AND BINARY r.post_title=BINARY p.post_title AS same_bytes
            FROM $posts r JOIN $posts p ON p.ID=r.post_parent
            WHERE r.post_parent=$id AND r.post_type='revision' ORDER BY r.ID DESC LIMIT 33");
        $this->check('ordinary_revision_baseline', $revisions && (int)$revisions[0]['same_bytes'] === 1
            && !array_filter($revisions, static fn($r) => (int)$r['ordinary'] !== 1));
        $this->check('revision_slots_for_edit_and_inverse', count($revisions) <= 30);
    }

    private function ledger(array $target, Closure $read, string $options, string $marker): bool {
        if (!preg_match('/^_classic_avada_mcp_draft_v1_[a-f0-9]{64}$/D',$marker)) {
            return false;
        }
        $rows = $read("SELECT LEFT(option_value,2049) AS v, autoload FROM $options
            WHERE option_name='$marker' LIMIT 2");
        if (count($rows)!==1 || $rows[0]['autoload']!=='no' || strlen($rows[0]['v']) > 2048) {
            return false;
        }
        $record = json_decode($rows[0]['v'],true,8);
        $hash = $record['plan_hash'] ?? null;
        return is_string($hash) && preg_match('/^[a-f0-9]{64}$/D',$hash)
            && ($record['state'] ?? null)==='completed' && ($record['reason'] ?? null)==='verified'
            && ($record['post_id'] ?? null)===$target['page_id'] && ($record['owner'] ?? null)===$target['user_id']
            && self::LEDGER.hash('sha256',$target['blog_id'].':'.$hash)===$marker;
    }
}
