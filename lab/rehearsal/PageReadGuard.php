<?php
declare(strict_types=1);
namespace AvadaMcp\Rehearsal;

/**
 * Loopback experiment for the standard server. Check successful page results
 * after native permissions and callbacks. Never repair cache or grant writes.
 */
final class PageReadGuard {
    private const PAGE_TOOLS = [
        'classic-avada/inspect-page', 'classic-avada/preview-page',
        'classic-avada/inspect-element-attributes', 'classic-avada/preview-element-attributes',
        'classic-avada/get-page-options', 'classic-avada/preview-page-options',
        'classic-avada/verify-change-receipt',
    ];
    private const META = ['_fusion','_wp_page_template','fusion_builder_status','_edit_lock'];

    public static function filter(mixed $result, string $name, mixed $input): mixed {
        if (!in_array($name,self::PAGE_TOOLS,true) || is_wp_error($result)) return $result;
        try {
            $id = $input['page_id'] ?? null;
            if (is_int($id) && $id > 0 && is_array($result) && ($result['page_id'] ?? null) === $id
                && self::consistent($id,$name,$result)) {
                return $result;
            }
        } catch (\Throwable $failure) {
            // Do not expose driver diagnostics, the provisional result or a receipt.
        }
        return new \WP_Error('classic_avada_unverified_page_read',
            'Page data could not be verified against storage. Stop and reconcile before previewing again.');
    }

    private static function consistent(int $id, string $name, array $result): bool {
        global $wpdb;
        $page = get_post($id);
        // With no key, WP returns the raw metadata map. No vendor migration
        // getter or deserialization of the stored Page Options is needed here.
        $meta = get_post_meta($id);
        if (!$page instanceof \WP_Post || $page->ID !== $id || $page->post_type !== 'page'
            || !is_array($meta) || !$wpdb->dbh instanceof \mysqli
            || !preg_match('/^[A-Za-z0-9_]+$/D',$wpdb->prefix)) return false;

        $content = hash('sha256',$page->post_content);
        $reported = match ($name) {
            'classic-avada/inspect-page', 'classic-avada/inspect-element-attributes' => $result['source_hash'] ?? null,
            'classic-avada/preview-page', 'classic-avada/preview-element-attributes' => $result['before_hash'] ?? null,
            'classic-avada/verify-change-receipt' => match ($result['kind'] ?? null) {
                'page-structure','page-attributes' => $result['before_hash'] ?? null,
                'page-options' => $content,
                default => null,
            },
            default => $content,
        };
        if ($reported !== $content) return false;

        $expected = [];
        foreach (self::META as $key) {
            if (!array_key_exists($key,$meta)) continue;
            $values = $meta[$key];
            if (!is_array($values) || array_keys($values) !== [0] || !is_string($values[0])) return false;
            $expected[$key] = hash('sha256',$values[0]);
        }

        // One bounded statement on the current connection. Bypass object and
        // query caches. No reconnect, locking read, cache flush or transaction.
        $prefix = $wpdb->prefix;
        $keys = "'".implode("','", self::META)."'";
        $sql = "SELECT p.post_status, p.post_modified_gmt, p.post_author,
                    SHA2(p.post_content,256) body_hash, m.meta_key, SHA2(m.meta_value,256) value_hash
                FROM `{$prefix}posts` p LEFT JOIN `{$prefix}postmeta` m
                    ON m.post_id=p.ID AND m.meta_key IN ($keys)
                WHERE p.ID=$id AND p.post_type='page' LIMIT 5";
        $query = $wpdb->dbh->query($sql);
        if (!$query instanceof \mysqli_result) return false;
        $rows = $query->fetch_all(MYSQLI_ASSOC);
        if (!$rows || count($rows) > count(self::META)) return false;
        foreach ($rows as $row) {
            if ($row['body_hash'] !== $content || $row['post_status'] !== $page->post_status
                || $row['post_modified_gmt'] !== $page->post_modified_gmt
                || (string)$row['post_author'] !== (string)$page->post_author) return false;
            $key = $row['meta_key'];
            if ($key === null) continue;
            if (!isset($expected[$key]) || $expected[$key] !== $row['value_hash']) return false;
            unset($expected[$key]);
        }
        return !$expected;
    }
}
