<?php
declare(strict_types=1);

namespace AvadaMcp\Tools;

/**
 * Compare selected raw Avada entries in the shared alloptions object with
 * storage from a fresh local CLI process. Never prime or evict that object.
 */
final class LocalOptionAudit {
    public static function compare(array $keys): array {
        global $wpdb;
        $unknown = ['authorized'=>false,'status'=>'unverified'];
        try {
            if (PHP_SAPI !== 'cli' || !defined('ABSPATH') || !defined('WP_ENVIRONMENT_TYPE')
                || WP_ENVIRONMENT_TYPE !== 'local' || wp_get_environment_type() !== 'local'
                || is_multisite() || !wp_using_ext_object_cache() || !$wpdb->dbh instanceof \mysqli
                || !preg_match('/^[A-Za-z0-9_]+$/D',$wpdb->prefix)
                || !$keys || !array_is_list($keys) || count($keys)>32) return $unknown;

            $wanted = [];
            foreach ($keys as $key) {
                if (!is_string($key) || !preg_match('/^(?:avada|fusion|awb)_[a-z0-9_-]{1,150}$/iD',$key)
                    || isset($wanted[$key])) return $unknown;
                $wanted[$key] = true;
            }
            $found = false;
            $all = wp_cache_get('alloptions','options',true,$found);
            if (!$found || !is_array($all)) return $unknown;

            $list = implode(',',array_fill(0,count($keys),'?'));
            $sql = "SELECT option_name,SHA2(option_value,256) digest FROM `{$wpdb->prefix}options`
                    WHERE option_name IN ($list) LIMIT 33";
            $stmt = @$wpdb->dbh->prepare($sql);
            if (!$stmt || !@$stmt->execute($keys)) return $unknown;
            $stmt->bind_result($name,$digest);
            $matches = $differences = 0;
            while ($stmt->fetch()) {
                if (!isset($wanted[$name]) || !is_string($digest)) return $unknown;
                unset($wanted[$name]);
                if (!isset($all[$name]) || !is_string($all[$name])) continue;
                if (hash_equals($digest,hash('sha256',$all[$name]))) ++$matches;
                else ++$differences;
            }
            if ($stmt->errno) return $unknown;
            $missing = count($keys) - $matches - $differences;
            return ['authorized'=>false,'status'=>$differences ? 'drift' : ($missing ? 'unverified' : 'matched'),
                'matched'=>$matches,'different'=>$differences,'unavailable'=>$missing];
        } catch (\Throwable $ignored) {
            return $unknown;
        }
    }
}
