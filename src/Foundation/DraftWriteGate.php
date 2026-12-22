<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

/**
 * First writer is for explicitly opted-in, single-site loopback installations
 * only. Neither a signed receipt nor an admin login enables it. Hosted
 * staging and production remain closed, regardless of the requested plan.
 */
final class DraftWriteGate {
    public static function available():bool {
        if(!defined('CLASSIC_AVADA_MCP_LOCAL_DRAFT_SCOPE')){return false;}
        $scope=CLASSIC_AVADA_MCP_LOCAL_DRAFT_SCOPE;
        if(!is_array($scope)||count($scope)!==4||
            !isset($scope['home'],$scope['siteurl'],$scope['blog_id'],$scope['user_id'])||
            !is_int($scope['blog_id'])||$scope['blog_id']<1||!is_int($scope['user_id'])||$scope['user_id']<1){return false;}
        if(!function_exists('wp_get_environment_type')||wp_get_environment_type()!=='local'||
            is_multisite()||get_current_blog_id()!==$scope['blog_id']){return false;}
        foreach(['home','siteurl'] as $key){
            $expected=$scope[$key];
            $stored=get_option($key);
            if(!self::loopback_url($expected)||!is_string($stored)||rtrim($stored,'/')!==rtrim($expected,'/')){return false;}
        }
        return true;
    }

    public static function authorized():bool {
        if(!self::available()||!is_user_logged_in()||get_current_user_id()!==CLASSIC_AVADA_MCP_LOCAL_DRAFT_SCOPE['user_id']||
            !current_user_can('manage_options')||!current_user_can('edit_pages')){return false;}
        $type=get_post_type_object('page');
        $cap=$type->cap->create_posts??null;
        return is_string($cap)&&current_user_can($cap);
    }

    private static function loopback_url($url):bool {
        if(!is_string($url)||strlen($url)>512){return false;}
        $parts=parse_url($url);
        return is_array($parts)&&in_array($parts['scheme']??null,['http','https'],true)&&
            in_array($parts['host']??null,['127.0.0.1','localhost','[::1]'],true)&&
            !isset($parts['user'])&&!isset($parts['pass'])&&!isset($parts['query'])&&!isset($parts['fragment']);
    }
}
