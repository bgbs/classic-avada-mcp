<?php
declare(strict_types=1);
use AvadaMcp\Foundation\PageOptions;
use AvadaMcp\Foundation\ChangeReceipt;
use AvadaMcp\Foundation\BuilderInventory;
function check(bool $v,string $msg):void{if(!$v){throw new RuntimeException($msg);}}
class WP_Error{public function __construct(public $code,public $message){}}
class WP_Post{public int $ID=42;public string $post_type='page';public string $post_status='draft';public string $post_modified_gmt='2026-12-17 00:00:00';public string $post_content='fixture';public string $post_title='Example';}
class Fusion_Data_PostMeta{const ROOT='_fusion';}
function is_wp_error($x){return $x instanceof WP_Error;}
function is_user_logged_in(){return true;}
function current_user_can($cap,...$args){return $GLOBALS['allowed']??true;}
function get_template(){return $GLOBALS['theme']??'Avada';}
function get_post($id){return $id===42?$GLOBALS['post']:null;}
function get_post_meta($id,$key,$single){check($key==='_fusion','Unexpected meta access');return $GLOBALS['meta'];}
function apply_filters($tag,$value,...$args){return $GLOBALS['role']??$value;}
function get_page_template_slug($id){return '100-width.php';}
function get_option($key){check($key==='page_for_posts','Unexpected option access');return 0;}
function get_current_blog_id(){return $GLOBALS['site']??1;}
function get_current_user_id(){return $GLOBALS['user']??7;}
function wp_salt($scheme){return 'synthetic-test-key';}
function wp_check_post_lock($id){return false;}
function wp_revisions_enabled($post){return true;}
function wp_strip_all_tags($v){return strip_tags($v);}
function post_type_exists($type){return in_array($type,['fusion_form','fusion_element','fusion_tb_section'],true);}
function taxonomy_exists($tax){return in_array($tax,['element_category','fusion_tb_category'],true);}
function get_term_by($field,$slug,$tax){return (object)['slug'=>$slug];}
function wp_get_object_terms($id,$tax,$args){return ['mega_menus'];}
function get_posts($args){$GLOBALS['query']=$args;$p=new WP_Post();$p->post_type=$args['post_type'];return [$p];}
require __DIR__.'/../src/Foundation/SchemaProjection.php';
require __DIR__.'/../src/Foundation/PageAccess.php';
require __DIR__.'/../src/Foundation/ChangeReceipt.php';
require __DIR__.'/../src/Foundation/PageOptions.php';
require __DIR__.'/../src/Foundation/BuilderInventory.php';
$GLOBALS['post']=new WP_Post();
$GLOBALS['meta']=[['layout'=>'boxed','header_bg_color'=>'var(--awb-color5)','seo_title'=>'Example title','main_padding'=>['top'=>'20px','bottom'=>'40px'],'api_key'=>'SECRET']];
$service=new PageOptions();
$r=$service->read(42,['layout','header_bg_color','display_header','main_padding']);
check(is_array($r)&&$r['items'][0]['value']==='boxed'&&$r['items'][1]['value']==='var(--awb-color5)'&&$r['items'][2]['source']==='unset','Read source semantics failed.');
check(!str_contains(json_encode($service->read(42)),'SECRET'),'Unknown metadata exposed.');
$ops=[['id'=>'layout','reset'=>true],['id'=>'seo_canonical','value'=>'https://example.test/page'],['id'=>'page_title_mobile_height','value'=>'80px']];
$before=$GLOBALS['meta'];$p=$service->preview(42,$r['snapshot'],$ops);
check(is_array($p)&&!$p['persisted']&&$p['changes'][0]['operation']==='remove_override'&&$GLOBALS['meta']===$before,'Preview saved or failed.');
check(ChangeReceipt::verify($p['receipt'],'page-options',42,$r['snapshot'],$p['proposed_hash'],$ops),'Receipt verification failed.');
check(!ChangeReceipt::verify($p['receipt'],'page-options',43,$r['snapshot'],$p['proposed_hash'],$ops),'Receipt crossed page.');
$GLOBALS['user']=8;check(!ChangeReceipt::verify($p['receipt'],'page-options',42,$r['snapshot'],$p['proposed_hash'],$ops),'Receipt crossed identity.');$GLOBALS['user']=7;
$GLOBALS['site']=2;check(!ChangeReceipt::verify($p['receipt'],'page-options',42,$r['snapshot'],$p['proposed_hash'],$ops),'Receipt crossed site.');$GLOBALS['site']=1;
foreach([
    [['id'=>'api_key','value'=>'x']],
    [['id'=>'layout','value'=>'bad']],
    [['id'=>'layout','value'=>'wide','reset'=>true]],
    [['id'=>'seo_canonical','value'=>'javascript:alert(1)']],
    [['id'=>'seo_canonical','value'=>'https://user:pass@example.test']],
    [['id'=>'pages_sidebar','value'=>'not-verified']],
    [['id'=>'blog_show_page_title_bar','value'=>'yes']],
] as $bad){check(is_wp_error($service->preview(42,$r['snapshot'],$bad)),'Invalid page preview accepted.');}
$GLOBALS['meta'][0]['layout']='wide';check(is_wp_error($service->preview(42,$r['snapshot'],$ops)),'Stale snapshot accepted.');
$GLOBALS['meta'][]=[];check(is_wp_error($service->read(42)),'Duplicate metadata accepted.');array_pop($GLOBALS['meta']);
$GLOBALS['allowed']=false;check(is_wp_error($service->read(42)),'Missing capability ignored.');$GLOBALS['allowed']=true;
$inventory=new BuilderInventory();$i=$inventory->inspect();check($i['families'][0]['registered']===false,'Missing layout post type reported ready.');
$list=$inventory->listing('mega_menus');check(count($list['items'])===1&&$GLOBALS['query']['tax_query'][0]['terms']===['mega_menus'],'Mega Menu taxonomy not scoped.');
check(is_wp_error($inventory->listing('layouts')),'Missing layout registration queried.');
$GLOBALS['theme']='Other';check(is_wp_error($inventory->listing('forms'))&&is_wp_error($service->read(42)),'Other theme accepted.');
echo "Page Options, preview receipts and specialized builder inventory passed.\n";
