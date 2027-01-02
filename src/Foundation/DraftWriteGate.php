<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

/**
 * Default closed. Local disposable tests use their existing explicit scope.
 * A hosted test additionally requires a short-lived operator-configured
 * grant for exactly one signed plan, on the reviewed staging runtime.
 * A grant is not evidence that the backup can be restored.
 */
final class DraftWriteGate {
    public const BACKUP_MAX_AGE=86400;

    public static function mode():string {
        if(defined('CLASSIC_AVADA_MCP_LOCAL_EDIT_SCOPE')||!function_exists('wp_get_environment_type')||is_multisite()){return 'closed';}
        // Simultaneous definitions indicate an ambiguous operator setup.
        if(defined('CLASSIC_AVADA_MCP_LOCAL_DRAFT_SCOPE')&&defined('CLASSIC_AVADA_MCP_STAGING_DRAFT_GRANT')){return 'closed';}
        if(wp_get_environment_type()==='local'&&defined('CLASSIC_AVADA_MCP_LOCAL_DRAFT_SCOPE')){
            $scope=CLASSIC_AVADA_MCP_LOCAL_DRAFT_SCOPE;
            if(is_array($scope)&&count($scope)===4&&self::site_matches($scope,false)){return 'explicit_local_only';}
        }
        if(wp_get_environment_type()==='staging'&&defined('CLASSIC_AVADA_MCP_STAGING_DRAFT_GRANT')){
            $grant=CLASSIC_AVADA_MCP_STAGING_DRAFT_GRANT;
            if(self::valid_grant($grant)&&self::site_matches($grant,true)&&self::reviewed_runtime()){return 'one_plan_staging_fixture';}
        }
        return 'closed';
    }

    public static function available():bool {return self::mode()!=='closed';}

    public static function authorized():bool {
        $mode=self::mode();
        if($mode==='closed'||!is_user_logged_in()||!current_user_can('manage_options')||!current_user_can('edit_pages')){return false;}
        $scope=$mode==='explicit_local_only'?CLASSIC_AVADA_MCP_LOCAL_DRAFT_SCOPE:CLASSIC_AVADA_MCP_STAGING_DRAFT_GRANT;
        if(get_current_user_id()!==$scope['user_id']){return false;}
        $type=get_post_type_object('page');
        $cap=$type->cap->create_posts??null;
        if(!is_string($cap)||!current_user_can($cap)){return false;}
        if($mode==='one_plan_staging_fixture'){
            // Require the actual reviewed native role-manager filter on the
            // hosted path, and recheck stored origins independently of caches.
            if(!has_filter('awb_role_manager_access_capability')||!self::stored_origins_match($scope)){return false;}
            foreach(['dashboard_access','backend_builder_edit','page_options'] as $context){
                $cap=apply_filters('awb_role_manager_access_capability','edit_','page',$context,0);
                if(!is_string($cap)||$cap===''||!current_user_can($cap)){return false;}
            }
        }
        return true;
    }

    /** An admin, valid grant, and valid receipt alone are not sufficient:
     * the operator's grant must match this exact approved proof.
     */
    public static function approves(array $input):bool {
        if(!self::authorized()){return false;}
        if(self::mode()==='explicit_local_only'){return true;}
        if(self::mode()!=='one_plan_staging_fixture'){return false;}
        $g=CLASSIC_AVADA_MCP_STAGING_DRAFT_GRANT;
        foreach(['plan_hash','policy_snapshot'] as $name){
            if(!is_string($input[$name]??null)||!hash_equals($g[$name],$input[$name])){return false;}
        }
        $receipt=$input['receipt']??null;
        return is_array($receipt)&&is_string($receipt['signature']??null)&&
            hash_equals($g['receipt_signature'],$receipt['signature'])&&
            ($receipt['expires_at']??null)===$g['expires_at'];
    }

    private static function valid_grant($g):bool {
        if(!is_array($g)||count($g)!==9){return false;}
        foreach(['plan_hash','policy_snapshot','receipt_signature'] as $key){
            if(!is_string($g[$key]??null)||preg_match('/^[a-f0-9]{64}$/D',$g[$key])!==1){return false;}
        }
        $now=time();
        return is_int($g['expires_at']??null)&&$g['expires_at']>$now&&$g['expires_at']<=$now+ChangeReceipt::TTL&&
            is_int($g['backup_at']??null)&&$g['backup_at']<=$now&&$g['backup_at']>=$now-self::BACKUP_MAX_AGE;
    }

    private static function site_matches(array $scope,bool $hosted):bool {
        if(!is_int($scope['blog_id']??null)||$scope['blog_id']<1||!is_int($scope['user_id']??null)||$scope['user_id']<1||
            get_current_blog_id()!==$scope['blog_id']){return false;}
        foreach(['home','siteurl'] as $key){
            $expected=$scope[$key]??null;$stored=get_option($key);
            if(!self::valid_url($expected,$hosted)||!is_string($stored)||rtrim($stored,'/')!==rtrim($expected,'/')){return false;}
        }
        return !$hosted||rtrim($scope['home'],'/')===rtrim($scope['siteurl'],'/');
    }

    private static function valid_url($url,bool $hosted):bool {
        if(!is_string($url)||strlen($url)>512){return false;}
        $p=parse_url($url);
        if(!is_array($p)||isset($p['user'])||isset($p['pass'])||isset($p['query'])||isset($p['fragment'])){return false;}
        $host=$p['host']??'';$scheme=$p['scheme']??'';
        if(!$hosted){return in_array($scheme,['http','https'],true)&&in_array($host,['127.0.0.1','localhost','[::1]'],true);}
        return $scheme==='https'&&preg_match('/^[a-z0-9][a-z0-9.-]*\.[a-z0-9-]+$/D',$host)===1&&
            !filter_var($host,FILTER_VALIDATE_IP)&&!str_ends_with($host,'.localhost')&&
            in_array($p['path']??'',['','/'],true)&&(!isset($p['port'])||$p['port']===443);
    }

    private static function reviewed_runtime():bool {
        return strtolower(get_template())==='avada'&&wp_get_theme(get_template())->get('Version')==='7.17.3'&&
            defined('FUSION_BUILDER_VERSION')&&FUSION_BUILDER_VERSION==='3.17.3'&&
            defined('FUSION_CORE_VERSION')&&FUSION_CORE_VERSION==='5.17.3';
    }

    private static function stored_origins_match(array $scope):bool {
        global $wpdb;
        $prior=$wpdb->suppress_errors(true);
        try{
            foreach(['home','siteurl'] as $name){
                $values=$wpdb->get_col($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s LIMIT 2",$name));
                if($wpdb->last_error!==''||count($values)!==1||rtrim($values[0],'/')!==rtrim($scope[$name],'/')){return false;}
            }
            return true;
        }finally{$wpdb->suppress_errors($prior);}
    }
}
