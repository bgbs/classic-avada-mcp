<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

/** Read the native 7.17.2 layout registry; preview changes, never save. */
final class LayoutPreview {
    private const SLOTS=['header','page_title_bar','content','footer'];

    private function builder(){
        if(!BuilderAccess::authorized()||!function_exists('Fusion_Template_Builder')){
            return BuilderAccess::error('Classic Layout Builder unavailable.');
        }
        $b=Fusion_Template_Builder();
        foreach(['get_registered_layouts','get_template_terms','get_layout_conditions'] as $method){
            if(!is_object($b)||!is_callable([$b,$method])){return BuilderAccess::error('Required native layout registry API unavailable.');}
        }
        return $b;
    }
    private function catalog($b):array{
        $items=[];
        $groups=$b->get_layout_conditions();
        if(!is_array($groups)){return [];}
        foreach($groups as $group_id=>$group){
            if(!is_array($group)||!is_array($group['conditions']??null)){continue;}
            foreach($group['conditions'] as $entry){
                $id=$entry['id']??null;$type=$entry['type']??$group_id;
                if(!SchemaProjection::identifier($id)||!SchemaProjection::identifier($type)||count($items)>=500){continue;}
                $items[$id]=['id'=>$id,'type'=>$type,'label'=>SchemaProjection::label($entry['label']??$id),
                    'group'=>SchemaProjection::label($group['label']??$group_id),'requires_child'=>!empty($entry['multiple'])];
            }
        }
        return $items;
    }
    public function conditions(){
        $b=$this->builder();if(is_wp_error($b)){return $b;}
        return ['items'=>array_values($this->catalog($b)),'child_condition_mutations_supported'=>false,'persisted'=>false];
    }
    private function state(int $id){
        $b=$this->builder();if(is_wp_error($b)){return $b;}
        if($id!==0){$p=BuilderAccess::post('layouts',$id);if(is_wp_error($p)){return $p;}}
        $terms=$b->get_template_terms();
        if(!is_array($terms)){return BuilderAccess::error('Native section types unavailable.');}
        $slots=array_values(array_intersect(self::SLOTS,array_keys($terms)));
        if($slots===[]){return BuilderAccess::error('No reviewed native section types found.');}
        if($id===0){
            // Global layout is stored separately; the native effective getter
            // can omit unpublished sections. Report stored assignments instead.
            $raw=get_option('fusion_tb_layout_default','');
            if(!is_string($raw)||strlen($raw)>1000000){return BuilderAccess::error('Unsupported global layout representation.');}
            $data=$raw===''?[]:json_decode(wp_unslash($raw),true,32);
        }else{
            $layouts=$b->get_registered_layouts();
            $data=is_array($layouts)?($layouts[$id]['data']??null):null;
        }
        if(!is_array($data)){return BuilderAccess::error('Layout not present in native registry or invalid stored data.');}
        $assign=$data['template_terms']??[];$conditions=$data['conditions']??[];
        if(!is_array($assign)||!is_array($conditions)||count($conditions)>500){return BuilderAccess::error('Unsupported native layout assignments or conditions.');}
        $rows=[];$safe=true;
        foreach($slots as $slot){
            $value=$assign[$slot]??null;$section=BuilderAccess::positive_id($value);
            if($section===null&&!in_array($value,[null,'',0,'0'],true)){$safe=false;}
            $rows[$slot]=['slot'=>$slot,'section_id'=>$section,'status'=>'unassigned'];
            if($section!==null){
                $p=BuilderAccess::post('layout_sections',$section);
                if(is_wp_error($p)||!has_term($slot,'fusion_tb_category',$section)){
                    $rows[$slot]['status']='missing_inaccessible_or_wrong_type';$safe=false;
                }else{
                    $rows[$slot]['title']=SchemaProjection::label($p->post_title);$rows[$slot]['status']=$p->post_status;
                }
            }
        }
        if(array_diff(array_keys($assign),$slots)!==[]){$safe=false;}
        $rules=[];
        foreach($conditions as $key=>$rule){
            if(!is_string($key)||!preg_match('/^[A-Za-z0-9_-]{1,160}(?:\|[1-9][0-9]{0,14})?$/D',$key)||
                !is_array($rule)||!in_array($rule['mode']??null,['include','exclude'],true)){
                $safe=false;continue;
            }
            $rules[$key]=['id'=>$key,'mode'=>$rule['mode']];
        }
        $catalog=$this->catalog($b);
        $snapshot=ChangeReceipt::snapshot('layout-preview',[$id,$rows,$rules,$catalog,$safe]);
        return ['id'=>$id,'rows'=>$rows,'conditions'=>$rules,'catalog'=>$catalog,'snapshot'=>$snapshot,'safe'=>$safe];
    }

    public function read(int $id){
        $s=$this->state($id);if(is_wp_error($s)){return $s;}
        return ['layout_id'=>$id,'is_global'=>$id===0,'snapshot'=>$s['snapshot'],'sections'=>array_values($s['rows']),
            'conditions'=>array_values($s['conditions']),'preview_eligible'=>$s['safe'],'persisted'=>false,
            'value_semantics'=>'stored_assignments_not_effective_page_resolution'];
    }

    public function preview(int $id,string $snapshot,array $operations){
        $s=$this->state($id);if(is_wp_error($s)){return $s;}
        if(!$s['safe']||!hash_equals($s['snapshot'],$snapshot)||!array_is_list($operations)||$operations===[]||count($operations)>20){
            return BuilderAccess::error('Stale, unsupported or invalid layout preview.');
        }
        $seen=[];$changes=[];$sections=$s['rows'];$rules=$s['conditions'];
        foreach($operations as $op){
            if(!is_array($op)){return BuilderAccess::error('Invalid operation.');}
            $action=$op['op']??null;
            if($action==='assign'){
                if(array_diff(array_keys($op),['op','slot','section_id'])!==[]){return BuilderAccess::error('Invalid section assignment.');}
                $slot=$op['slot']??null;$target=$op['section_id']??null;
                if(!is_string($slot)||!isset($sections[$slot])||!is_int($target)||$target<0||isset($seen['slot:'.$slot])){return BuilderAccess::error('Invalid or duplicate section assignment.');}
                $seen['slot:'.$slot]=true;
                if($target>0){
                    $p=BuilderAccess::post('layout_sections',$target);
                    if(is_wp_error($p)||!has_term($slot,'fusion_tb_category',$target)||$p->post_status!=='publish'){
                        return BuilderAccess::error('Select a published, accessible section of the matching type.');
                    }
                }
                $changes[]=['op'=>'assign','slot'=>$slot,'before'=>$sections[$slot]['section_id'],'after'=>$target?:null];
            }elseif(in_array($action,['include','exclude','remove_condition'],true)){
                if($id===0||array_diff(array_keys($op),['op','condition'])!==[]){return BuilderAccess::error('Global layout has no conditional assignments.');}
                $key=$op['condition']??null;
                if(!is_string($key)||isset($seen['rule:'.$key])){return BuilderAccess::error('Invalid or duplicate condition.');}
                $seen['rule:'.$key]=true;
                if($action==='remove_condition'){
                    if(!isset($rules[$key])){return BuilderAccess::error('Condition not present.');}
                }elseif(!isset($s['catalog'][$key])||$s['catalog'][$key]['requires_child']){
                    return BuilderAccess::error('Only registered non-child conditions can be added in this preview.');
                }
                $changes[]=['op'=>$action,'condition'=>$key,'before'=>$rules[$key]['mode']??null,'after'=>$action==='remove_condition'?null:$action];
            }else{return BuilderAccess::error('Unsupported layout operation.');}
        }
        return ['layout_id'=>$id,'snapshot'=>$snapshot,'changes'=>$changes,'persisted'=>false,
            'requires_native_condition_and_precedence_validation'=>true,'requires_native_save_api'=>true];
    }
}
