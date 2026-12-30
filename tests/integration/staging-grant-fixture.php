<?php
// Synthetic staging-origin grant for disposable CI only. Never packaged.
// Abilities may register during init before the generic design fixture's
// late template filter. Install the synthetic identity after actual theme
// loading but before init. Never alter the real writer's runtime checks.
add_action('after_setup_theme',static function(){
    add_filter('template',static fn($name)=>'Avada',PHP_INT_MAX);
},PHP_INT_MAX);
$mode=getenv('MCP_CI_STAGE_GRANT_MODE')?:'valid';
define('FUSION_CORE_VERSION',$mode==='wrong_runtime'?'5.17.2':'5.17.3');
add_filter('awb_role_manager_access_capability',static fn($cap)=>getenv('MCP_CI_STAGE_GRANT_MODE')==='role_denied'?'do_not_allow':'edit_pages',10,4);
$file=getenv('MCP_CI_STAGE_GRANT_FILE');
if($file===false||$file===''){return;}
$proof=json_decode(file_get_contents($file),true,32,JSON_THROW_ON_ERROR);
$grant=[
    'home'=>'https://staging.example.invalid','siteurl'=>'https://staging.example.invalid',
    'blog_id'=>1,'user_id'=>1,'plan_hash'=>$proof['plan_hash'],
    'policy_snapshot'=>$proof['policy_snapshot'],'receipt_signature'=>$proof['receipt']['signature'],
    'expires_at'=>$proof['receipt']['expires_at'],'backup_at'=>time()-60,
];
switch($mode){
    case 'expired':$grant['expires_at']=time()-60;break;
    // Use margins well outside the boundaries: registration can cross a second.
    case 'too_long':$grant['expires_at']=time()+1800;break;
    case 'stale_backup':$grant['backup_at']=time()-90000;break;
    case 'future_backup':$grant['backup_at']=time()+60;break;
    case 'wrong_site':$grant['blog_id']=2;break;
    case 'wrong_user':$grant['user_id']=999;break;
    case 'wrong_origin':$grant['home']='https://other.example.invalid';break;
    case 'bad_signature':$grant['receipt_signature']='invalid';break;
    case 'filtered_origin':
        $grant['home']=$grant['siteurl']='https://other.example.invalid';
        foreach(['home','siteurl'] as $option){add_filter('pre_option_'.$option,static fn()=> 'https://other.example.invalid');}
        break;
    case 'dual':
        define('CLASSIC_AVADA_MCP_LOCAL_DRAFT_SCOPE',['home'=>'http://127.0.0.1:8089','siteurl'=>'http://127.0.0.1:8089','blog_id'=>1,'user_id'=>1]);
        break;
}
define('CLASSIC_AVADA_MCP_STAGING_DRAFT_GRANT',$grant);
