<?php
declare(strict_types=1);

namespace AvadaMcp\Foundation;

/**
 * Verify successful page results inside the registered callback on WP 6.9+.
 * No change to native permissions, editor locks, cache entries or write scope.
 */
final class PageReadGuard {
    private const PAGE_TOOLS = [
        'classic-avada/inspect-page', 'classic-avada/preview-page',
        'classic-avada/inspect-element-attributes', 'classic-avada/preview-element-attributes',
        'classic-avada/get-page-options', 'classic-avada/preview-page-options',
        'classic-avada/verify-change-receipt',
    ];
    private const META = ['_fusion','_wp_page_template','fusion_builder_status','_edit_lock'];

    public static function wrap(string $name, callable $execute): callable {
        if (!in_array($name,self::PAGE_TOOLS,true)) return $execute;
        return static function ($input) use ($execute,$name) {
            $result = $execute($input);
            if (is_wp_error($result)) return $result;
            try {
                $id = $input['page_id'] ?? null;
                if (is_int($id) && $id > 0 && is_array($result) && ($result['page_id'] ?? null) === $id
                    && self::consistent($id,$name,$result)) {
                    return $result;
                }
            } catch (\Throwable $failure) {
                // Never expose driver diagnostics, a provisional result or a receipt.
            }
            return new \WP_Error('classic_avada_unverified_page_read',
                'Page data could not be verified against storage. Stop and reconcile before previewing again.');
        };
    }

    private static function consistent(int $id, string $name, array $result): bool {
        global $wpdb;
        $page = get_post($id);
        // With no key, WP returns the raw metadata map. Skip vendor migration getters.
        $meta = get_post_meta($id);
        if (!$page instanceof \WP_Post || $page->ID !== $id || $page->post_type !== 'page'
            || !is_array($meta) || !$wpdb->dbh instanceof \mysqli
            || !preg_match('/^[A-Za-z0-9_]+$/D',$wpdb->prefix)) return false;

        $expected = [];
        foreach (self::META as $key) {
            if (!array_key_exists($key,$meta)) continue;
            $values = $meta[$key];
            if (!is_array($values) || array_keys($values) !== [0] || !is_string($values[0])) return false;
            $expected[$key] = hash('sha256',$values[0]);
        }

        // One bounded, non-locking read on the existing connection. Return
        // digests rather than raw post content, Page Options or lock values.
        $prefix = $wpdb->prefix;
        $keys = "'".implode("','", self::META)."'";
        $sql = "SELECT p.post_status, p.post_modified_gmt, p.post_author,
                    SHA2(p.post_content,256) body_hash, m.meta_key, SHA2(m.meta_value,256) value_hash,
                    EXISTS(SELECT 1 FROM `{$prefix}options`
                        WHERE option_name='page_for_posts' AND option_value='$id') posts_page
                FROM `{$prefix}posts` p LEFT JOIN `{$prefix}postmeta` m
                    ON m.post_id=p.ID AND m.meta_key IN ($keys)
                WHERE p.ID=$id AND p.post_type='page' LIMIT 5";
        $query = @$wpdb->dbh->query($sql);
        if (!$query instanceof \mysqli_result) return false;
        $rows = $query->fetch_all(MYSQLI_ASSOC);
        if (!$rows || count($rows) > count(self::META)) return false;

        $content = hash('sha256',$page->post_content);
        foreach ($rows as $row) {
            if ($row['body_hash'] !== $content || $row['post_status'] !== $page->post_status
                || $row['post_modified_gmt'] !== $page->post_modified_gmt
                || (string)$row['post_author'] !== (string)$page->post_author) return false;
            $key = $row['meta_key'];
            if ($key === null) continue;
            if (!isset($expected[$key]) || $expected[$key] !== $row['value_hash']) return false;
            unset($expected[$key]);
        }
        if ($expected) return false;

        // Bind the actual callback output as well as the current object cache.
        // A keyed metadata filter can disagree with the unkeyed map above.
        $kind = match ($name) {
            'classic-avada/get-page-options', 'classic-avada/preview-page-options' => 'page-options',
            'classic-avada/verify-change-receipt' => $result['kind'] ?? null,
            default => 'page-structure',
        };
        if ($kind === 'page-options') {
            $snapshot = (new PageOptions())->storedSnapshot($page,$meta,(bool)$rows[0]['posts_page']);
            return $snapshot !== null && ($result['snapshot'] ?? $result['before_hash'] ?? null) === $snapshot;
        }
        return in_array($kind,['page-structure','page-attributes'],true)
            && ($meta['fusion_builder_status'] ?? null) === ['active']
            && ($result['source_hash'] ?? $result['before_hash'] ?? null) === $content;
    }
}
