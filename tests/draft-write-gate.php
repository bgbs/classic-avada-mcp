<?php
declare(strict_types=1);
use AvadaMcp\Foundation\DraftWriteGate;
require __DIR__.'/../src/Foundation/DraftWriteGate.php';
$mode=$argv[1]??'local';
$GLOBALS['mode']=$mode;
if($mode==='editing'){define('CLASSIC_AVADA_MCP_LOCAL_EDIT_SCOPE',[]);}
if($mode!=='unset'){
    define('CLASSIC_AVADA_MCP_LOCAL_DRAFT_SCOPE',[
        'home'=>$mode==='hosted'?'https://example.invalid':'http://127.0.0.1:8089',
        'siteurl'=>$mode==='hosted'?'https://example.invalid':'http://127.0.0.1:8089',
        'blog_id'=>1,'user_id'=>7,
    ]);
}
function wp_get_environment_type(){return match($GLOBALS['mode']){'production'=>'production','staging'=>'staging',default=>'local'};}
function is_multisite(){return $GLOBALS['mode']==='multisite';}
function get_current_blog_id(){return $GLOBALS['mode']==='wrong_site'?2:1;}
function get_option($key){return match($GLOBALS['mode']){'hosted'=>'https://example.invalid','wrong_url'=>'http://localhost:8089',default=>'http://127.0.0.1:8089'};}
function is_user_logged_in(){return $GLOBALS['mode']!=='anonymous';}
function get_current_user_id(){return $GLOBALS['mode']==='other_admin'?8:7;}
function current_user_can($cap){return $GLOBALS['mode']!=='editor'&&($GLOBALS['mode']!=='no_create'||$cap!=='create_pages');}
function get_post_type_object($type){return (object)['cap'=>(object)['create_posts'=>'create_pages']];}
$available=in_array($mode,['local','anonymous','other_admin','editor','no_create'],true);
if(DraftWriteGate::available()!==$available||DraftWriteGate::authorized()!==($mode==='local')){
    throw new RuntimeException('Incorrect local writer gate for '.$mode);
}
echo "Local draft writer gate: ".$mode." passed.\n";
