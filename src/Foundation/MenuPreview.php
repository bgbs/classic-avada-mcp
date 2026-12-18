<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

/** Native classic navigation and Avada menu item metadata (read/preview only). */
final class MenuPreview {
    private function ready():bool{return BuilderAccess::authorized()&&current_user_can('edit_theme_options');}
    public function menus(){
        if(!$this->ready()){return BuilderAccess::error('Navigation permission required.');}
        $terms=wp_get_nav_menus(['hide_empty'=>false]);if(!is_array($terms)){return BuilderAccess::error('Menu registry unavailable.');}
        $items=[];
        foreach(array_slice($terms,0,200) as $term){if(is_object($term)&&isset($term->term_id)){
            $items[]=['id'=>(int)$term->term_id,'title'=>SchemaProjection::label($term->name??''),'item_count'=>(int)($term->count??0)];
        }}
        $locations=[];
        foreach(get_nav_menu_locations() as $slot=>$id){if(SchemaProjection::identifier($slot)){$locations[]=['location'=>$slot,'menu_id'=>(int)$id];}}
        return ['menus'=>$items,'locations'=>$locations,'truncated'=>count($terms)>200,'persisted'=>false];
    }
    private function state(int $id){
        if(!$this->ready()||!wp_get_nav_menu_object($id)){return BuilderAccess::error('Authorized menu not found.');}
        $items=wp_get_nav_menu_items($id,['post_status'=>'any']);
        if(!is_array($items)||count($items)>500){return BuilderAccess::error('Menu unavailable or exceeds safe inspection limit.');}
        $rows=[];$safe=true;$reasons=[];
        foreach($items as $item){
            if(!is_object($item)||!isset($item->ID)||!current_user_can('read_post',$item->ID)||!current_user_can('edit_post',$item->ID)){$safe=false;$reasons[]=['reason'=>'item_unavailable_or_access_denied'];continue;}
            $meta=BuilderAccess::metadata((int)$item->ID,'_menu_item_fusion_megamenu');
            if(is_wp_error($meta)){$safe=false;$reasons[]=['item_id'=>(int)$item->ID,'reason'=>'native_metadata_representation_unsupported'];$meta=[];}
            $row=['id'=>(int)$item->ID,'parent_id'=>(int)$item->menu_item_parent,'order'=>(int)$item->menu_order,'title'=>SchemaProjection::label($item->title??''),
                'mega_menu_id'=>BuilderAccess::positive_id($meta['select']??null),'off_canvas_id'=>BuilderAccess::positive_id($meta['off_canvas_id']??null)];
            foreach(['style','icononly','status','width','columns','special_link'] as $key){
                $v=$meta[$key]??null;if(is_string($v)&&($v===''||SchemaProjection::identifier($v))){$row[$key]=$v;}
            }
            foreach(['highlight_label_background','highlight_label_color','highlight_label_border_color'] as $key){
                if(SchemaProjection::color($meta[$key]??null)){$row[$key]=$meta[$key];}
            }
            if(isset($meta['highlight_label'])&&is_string($meta['highlight_label'])){$row['highlight_label']=SchemaProjection::label($meta['highlight_label']);}
            foreach(['select','off_canvas_id'] as $key){
                if(isset($meta[$key])&&BuilderAccess::positive_id($meta[$key])===null&&!in_array($meta[$key],['',0,'0'],true)){$safe=false;$reasons[]=['item_id'=>(int)$item->ID,'reason'=>'assignment_encoding_unsupported','field'=>$key,'value_type'=>get_debug_type($meta[$key])];}
            }
            $rows[$row['id']]=$row;
        }
        return ['rows'=>$rows,'snapshot'=>ChangeReceipt::snapshot('menu-preview',[$id,$rows,$safe,$reasons]),'safe'=>$safe,'reasons'=>$reasons];
    }
    public function read(int $id){
        $s=$this->state($id);if(is_wp_error($s)){return $s;}
        return ['menu_id'=>$id,'items'=>array_values($s['rows']),'snapshot'=>$s['snapshot'],'preview_eligible'=>$s['safe'],'preview_blockers'=>$s['reasons'],'persisted'=>false];
    }
    public function preview(int $id,string $snapshot,array $changes){
        $s=$this->state($id);if(is_wp_error($s)){return $s;}
        if(!$s['safe']||!hash_equals($s['snapshot'],$snapshot)||!array_is_list($changes)||$changes===[]||count($changes)>20){
            return BuilderAccess::error('Stale or invalid menu preview.');
        }
        $out=[];$seen=[];
        foreach($changes as $change){
            if(!is_array($change)||array_diff(array_keys($change),['item_id','mega_menu_id'])!==[]){return BuilderAccess::error('Invalid menu assignment.');}
            $item=$change['item_id']??null;$target=$change['mega_menu_id']??null;
            if(!is_int($item)||!isset($s['rows'][$item])||isset($seen[$item])||!is_int($target)||$target<0||$s['rows'][$item]['parent_id']!==0){
                return BuilderAccess::error('Select a unique top-level item within this menu.');
            }
            $seen[$item]=true;
            if($target>0){
                $p=BuilderAccess::post('mega_menus',$target);
                if(is_wp_error($p)||$p->post_status!=='publish'){return BuilderAccess::error('Select a published native Mega Menu.');}
            }
            $out[]=['item_id'=>$item,'before'=>$s['rows'][$item]['mega_menu_id'],'after'=>$target?:null];
        }
        return ['menu_id'=>$id,'snapshot'=>$snapshot,'changes'=>$out,'persisted'=>false,'requires_native_menu_save_validation'=>true];
    }
}
