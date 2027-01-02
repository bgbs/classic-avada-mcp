<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

/**
 * Reviewed Classic 7.17.2 page-option identifiers. These are stored overrides,
 * not the context-dependent metabox schema or the final rendered result.
 * No vendor migration getters, metadata updates, or arbitrary key access.
 */
final class PageOptions {
    private const FIELDS=[
        'layout'=>['layout','enum',['wide','boxed']],
        'bg_color'=>['layout','color'],
        'bg_full'=>['layout','enum',['yes','no']],
        'bg_repeat'=>['layout','enum',['repeat','repeat-x','repeat-y','no-repeat']],
        'display_header'=>['header','enum',['yes','no']],
        'header_100_width'=>['header','enum',['yes','no']],
        'header_bg_color'=>['header','color'],
        'mobile_header_bg_color'=>['header','color'],
        'footer_widgets'=>['footer','enum',['yes','no']],
        'footer_copyright'=>['footer','enum',['yes','no']],
        'footer_100_width'=>['footer','enum',['yes','no']],
        'page_title_bar'=>['title_bar','enum',['yes','yes_without_bar','no']],
        'blog_show_page_title_bar'=>['title_bar','enum',['yes','yes_without_bar','no']],
        'page_title_alignment'=>['title_bar','enum',['left','center','right']],
        'page_title_height'=>['title_bar','dimension'],
        'page_title_mobile_height'=>['title_bar','dimension'],
        'page_title_color'=>['title_bar','color'],
        'page_title_bg_color'=>['title_bar','color'],
        'hundredp_padding'=>['content','dimension'],
        'main_padding'=>['content','spacing'],
        'content_bg_color'=>['content','color'],
        'show_first_featured_image'=>['content','enum',['yes','no']],
        'pages_sidebar'=>['sidebars','sidebar'],
        'pages_sidebar_2'=>['sidebars','sidebar'],
        'default_sidebar_pos'=>['sidebars','enum',['left','right']],
        'responsive_sidebar_order'=>['sidebars','order'],
        'sidebar_bg_color'=>['sidebars','color'],
        'seo_title'=>['seo','text'],
        'meta_description'=>['seo','text'],
        'seo_index'=>['seo','enum',['auto','no']],
        'seo_follow'=>['seo','enum',['auto','no']],
        'seo_canonical'=>['seo','url'],
    ];
    public static function ids():array{return array_keys(self::FIELDS);}
    private function error(string $msg):\WP_Error{return new \WP_Error('avada_mcp_page_options_unavailable',$msg);}

    private function state(int $id) {
        $p=PageAccess::get($id);
        if(is_wp_error($p)){return $p;}
        if(!class_exists('Fusion_Data_PostMeta') || \Fusion_Data_PostMeta::ROOT!=='_fusion'){return $this->error('Native page metadata API unavailable.');}
        $rows=get_post_meta($id,'_fusion',false);
        if(!is_array($rows)||count($rows)>1||(count($rows)===1&&!is_array($rows[0]))){return $this->error('Duplicate or legacy page metadata; native migration must be reviewed first.');}
        return $this->projectState($p,$rows[0]??[],get_page_template_slug($id),(int)get_option('page_for_posts')===$id);
    }

    /** Rebuild the signed projection from independently checked raw metadata. */
    public function storedSnapshot(\WP_Post $page,array $raw,bool $blog):?string {
        $template=$raw['_wp_page_template'][0]??'';
        if($template==='default'){$template='';}
        $meta=[];
        if(isset($raw['_fusion'])){
            $value=$raw['_fusion'][0];
            if(!is_string($value)||strlen($value)>1048576){return null;}
            $meta=@unserialize($value,['allowed_classes'=>false,'max_depth'=>64]);
            if(!is_array($meta)){return null;}
        }
        return $this->projectState($page,$meta,$template,$blog)['snapshot'];
    }

    private function projectState(\WP_Post $p,array $meta,string $template,bool $blog):array {
        $id=$p->ID;
        $items=[];
        foreach(self::FIELDS as $key=>$spec){
            $present=array_key_exists($key,$meta);
            $raw=$present?$meta[$key]:null;
            $v=$present?$this->project($key,$raw):null;
            $items[$key]=['id'=>$key,'section'=>$spec[0],'type'=>$spec[1],
                'source'=>!$present?'unset':(in_array($raw,['','default'],true)?'default_marker':'stored'),
                'value'=>$v,'value_available'=>!$present||$v!==null];
            if($spec[1]==='enum'){$items[$key]['choices']=$spec[2];}
        }
        $snapshot=ChangeReceipt::snapshot('page-options',[$id,$p->post_status,$p->post_modified_gmt,hash('sha256',$p->post_content),$template,$blog,$items]);
        return ['post'=>$p,'items'=>$items,'snapshot'=>$snapshot,'template'=>$template?:'default','blog_page'=>$blog];
    }

    public function read(int $id,array $ids=[]){
        $s=$this->state($id);if(is_wp_error($s)){return $s;}
        if($ids===[]){$ids=self::ids();}
        $out=[];
        foreach($ids as $key){
            if(!is_string($key)||!isset($s['items'][$key])){return $this->error('Unknown page option.');}
            $out[]=$s['items'][$key];
        }
        return ['page_id'=>$id,'snapshot'=>$s['snapshot'],'page_template'=>$s['template'],'is_posts_page'=>$s['blog_page'],
            'items'=>$out,'value_semantics'=>'stored_override_only_not_effective','requires_native_context_validation'=>true,'persisted'=>false];
    }

    public function preview(int $id,string $snapshot,array $changes){
        $s=$this->state($id);if(is_wp_error($s)){return $s;}
        if(!hash_equals($s['snapshot'],$snapshot)){return $this->error('Stale page option snapshot. Read again.');}
        if(!array_is_list($changes)||$changes===[]||count($changes)>20){return $this->error('Supply 1–20 changes.');}
        $diff=[];
        foreach($changes as $c){
            if(!is_array($c)||array_diff(array_keys($c),['id','value','reset'])!==[]){return $this->error('Invalid change shape.');}
            $key=$c['id']??null;$reset=$c['reset']??false;
            if(!is_string($key)||!isset(self::FIELDS[$key])||isset($diff[$key])||!is_bool($reset)||($reset===array_key_exists('value',$c))){
                return $this->error('Each unique field requires either a value or reset=true.');
            }
            if(($key==='page_title_bar'&&$s['blog_page'])||($key==='blog_show_page_title_bar'&&!$s['blog_page'])){
                return $this->error('Page-title option does not match posts-page context.');
            }
            $before=$s['items'][$key];
            if(!$before['value_available']){return $this->error('Existing field has unsupported value.');}
            if(!$reset){
                $value=$c['value'];
                if(!is_string($value)||$value===''||$value==='default'||$this->project($key,$value)===null||
                    in_array(self::FIELDS[$key][1],['spacing','sidebar','order'],true)){
                    return $this->error('Unsupported scalar preview; use reset for inheritance.');
                }
            }
            $diff[$key]=['id'=>$key,'before'=>$before['value'],'before_source'=>$before['source'],
                'after'=>$reset?null:$value,'operation'=>$reset?'remove_override':'set_override'];
        }
        $diff=array_values($diff);
        $after=ChangeReceipt::snapshot('page-options-proposal',[$snapshot,$diff]);
        return ['page_id'=>$id,'snapshot'=>$snapshot,'proposed_hash'=>$after,'changes'=>$diff,
            'receipt'=>ChangeReceipt::issue('page-options',$id,$snapshot,$after,$changes),
            'preflight'=>ChangeReceipt::preflight($s['post']),'persisted'=>false,'requires_native_context_validation'=>true];
    }

    private function project(string $id,$v){
        $type=self::FIELDS[$id][1];
        if($v===''||$v==='default'){return $v;}
        if($type==='enum'){return in_array($v,self::FIELDS[$id][2],true)?$v:null;}
        if($type==='dimension'){return SchemaProjection::dimension($v)?$v:null;}
        if($type==='color'){return SchemaProjection::color($v)?$v:null;}
        if($type==='spacing'){
            if(!is_array($v)||$v===[]||array_diff(array_keys($v),['top','bottom'])!==[]){return null;}
            foreach($v as $part){if($part!==''&&!SchemaProjection::dimension($part)){return null;}}
            return $v;
        }
        if($type==='order'){
            return is_array($v)&&array_is_list($v)&&count($v)===3&&count(array_unique($v,SORT_REGULAR))===3&&
                count(array_filter($v,static fn($x)=>is_string($x)&&in_array($x,['content','sidebar','sidebar-2'],true)))===3?$v:null;
        }
        if(!is_string($v)||strlen($v)>2048||preg_match('//u',$v)!==1||preg_match('/[\x00-\x1f\x7f]/',$v)){return null;}
        if($type==='sidebar'){
            return preg_match('/^[\p{L}\p{N} _.-]{1,120}$/uD',$v)?$v:null;
        }
        if($type==='text'){
            return strlen($v)<=($id==='meta_description'?2000:500)&&strpbrk($v,'<>[]{}')===false?$v:null;
        }
        if($type==='url'){
            $parts=parse_url($v);
            return is_array($parts)&&in_array(strtolower($parts['scheme']??''),['https','http'],true)&&
                !empty($parts['host'])&&!isset($parts['user'])&&!isset($parts['pass'])&&
                !isset($parts['fragment'])&&filter_var($v,FILTER_VALIDATE_URL)!==false?$v:null;
        }
        return null;
    }
}
