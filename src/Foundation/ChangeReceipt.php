<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

/**
 * Stateless, short-lived preview receipt. It is NOT authorization to write.
 * Binds a validated preview to site/user/object, original and result hashes,
 * operation digest and expiry. A future commit service must regenerate the
 * preview and atomically compare the live state before any mutation.
 */
final class ChangeReceipt {
    public const TTL = 900;

    public static function issue(string $kind,int $id,string $before,string $after,array $operations):array {
        $data=self::data($kind,$id,$before,$after,$operations,time()+self::TTL);
        return ['expires_at'=>$data['expires_at'],'signature'=>self::sign($data)];
    }

    public static function verify(array $receipt,string $kind,int $id,string $before,string $after,array $operations):bool {
        $expiry=$receipt['expires_at']??null;$sig=$receipt['signature']??null;
        if(!is_int($expiry)||$expiry<time()||$expiry>time()+self::TTL||!is_string($sig)||!preg_match('/^[a-f0-9]{64}$/D',$sig)){return false;}
        return hash_equals(self::sign(self::data($kind,$id,$before,$after,$operations,$expiry)),$sig);
    }

    public static function snapshot(string $scope,array $data):string {
        return hash_hmac('sha256',self::encode([$scope,get_current_blog_id(),get_current_user_id(),$data]),wp_salt('auth'));
    }

    private static function data(string $kind,int $id,string $before,string $after,array $ops,int $expiry):array {
        return ['version'=>1,'kind'=>$kind,'site'=>get_current_blog_id(),'user'=>get_current_user_id(),
            'id'=>$id,'before'=>$before,'after'=>$after,'operations'=>hash('sha256',self::encode($ops)),'expires_at'=>$expiry];
    }

    private static function sign(array $data):string {
        return hash_hmac('sha256',self::encode($data),wp_salt('auth'));
    }

    private static function encode(array $value):string {
        return json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION);
    }

    /** Information only. No claim that a lock check provides atomicity. */
    public static function preflight(\WP_Post $p):array {
        if(!function_exists('wp_check_post_lock')){require_once ABSPATH.'wp-admin/includes/post.php';}
        $lock=wp_check_post_lock($p->ID);
        $enabled=function_exists('wp_revisions_enabled') && wp_revisions_enabled($p);
        return ['post_status'=>$p->post_status,'revision_support'=>$enabled,'another_editor_has_lock'=>(bool)$lock,
            'persistence_enabled'=>false,'requires_atomic_revalidation'=>true,'requires_native_save_and_cache_validation'=>true];
    }
}
