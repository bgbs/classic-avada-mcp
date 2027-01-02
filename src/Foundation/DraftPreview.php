<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

use AvadaMcp\Avada\DraftPlan;
use AvadaMcp\Avada\NativeLayout;
use InvalidArgumentException;
use RuntimeException;

/** Read-only draft plan and receipt verification. There is no create endpoint. */
final class DraftPreview {
    private function compile(array $plan,bool $preview):array {
        if(!is_user_logged_in()||!current_user_can('manage_options')||!current_user_can('edit_pages')||
            strtolower(get_template())!=='avada'||!defined('FUSION_BUILDER_VERSION')||FUSION_BUILDER_VERSION!=='3.17.3'){
            throw new RuntimeException('Reviewed Classic Avada 3.17.3 administrator/page-editing context required.');
        }
        $page_type=get_post_type_object('page');
        $create_cap=$page_type->cap->create_posts??null;
        if(!is_string($create_cap)||!current_user_can($create_cap)){
            throw new RuntimeException('Page creation capability is unavailable.');
        }
        $registry=new RegistryInspector();$schemas=[];
        foreach(DraftPlan::TAGS as $tag){
            $s=$registry->element_schema($tag);
            if(!is_array($s)){throw new RuntimeException('Native draft schema unavailable: '.$tag);}
            $schemas[$tag]=$s;
        }
        $responsive=$preview && ($plan['layout']??null)==='responsive';
        if($responsive){
            foreach(array_diff(NativeLayout::TAGS,DraftPlan::TAGS) as $tag){
                $s=$registry->element_schema($tag);
                if(is_array($s)){$schemas[$tag]=$s;}
            }
        }
        $result=DraftPlan::compile($plan,$schemas,$responsive);
        $result['policy_snapshot']=ChangeReceipt::snapshot('draft-plan-v1',[FUSION_BUILDER_VERSION,$result['policy']]);
        return $result;
    }

    private function response(array $compiled):array {
        $preflight=[];
        if(isset($compiled['normalized_plan']['layout'])){
            $preflight['layout']='responsive';
            $preflight['preview_only']=true;
            $preflight['render_warnings']=[];
            foreach($compiled['normalized_plan']['containers'] as $i=>$container){
                foreach($container['columns'] as $j=>$column){
                    foreach($column['elements'] as $k=>$node){
                        foreach(ElementPreview::node_warnings($node) as $warning){
                            $preflight['render_warnings'][]=['container'=>$i,'column'=>$j,'element'=>$k]+$warning;
                        }
                    }
                }
            }
        }
        return $preflight+['post_type'=>'page','post_status'=>'draft','post_title'=>$compiled['post']['post_title'],
            'proposed_builder_status'=>'active','proposed_source'=>$compiled['post']['post_content'],
            'source_hash'=>$compiled['source_hash'],'plan_hash'=>$compiled['plan_hash'],
            'policy_snapshot'=>$compiled['policy_snapshot'],'counts'=>$compiled['counts'],'source_bytes'=>$compiled['source_bytes'],
            'persisted'=>false,'write_supported'=>false,'requires_native_editor_and_save_validation'=>true];
    }

    public function preview(array $plan){
        try{
            $compiled=$this->compile($plan,true);
            return $this->response($compiled)+['receipt'=>ChangeReceipt::issue('draft-plan',0,$compiled['policy_snapshot'],$compiled['plan_hash'],[$compiled['normalized_plan']])];
        }catch(InvalidArgumentException|RuntimeException $e){return new \WP_Error('avada_mcp_draft_plan_failed',$e->getMessage());}
    }

    /** The writer can verify only the original, small draft grammar. */
    public function verified_plan(array $input):array {
        return $this->validate($input,false);
    }

    private function validate(array $input,bool $preview):array {
        if(count($input)!==4||!is_array($input['plan']??null)||!is_array($input['receipt']??null)||
            !is_string($input['policy_snapshot']??null)||!is_string($input['plan_hash']??null)){
            throw new InvalidArgumentException('Invalid draft receipt input.');
        }
        $compiled=$this->compile($input['plan'],$preview);
        if(!hash_equals($compiled['policy_snapshot'],$input['policy_snapshot'])||
            !hash_equals($compiled['plan_hash'],$input['plan_hash'])||
            !ChangeReceipt::verify($input['receipt'],'draft-plan',0,$compiled['policy_snapshot'],$compiled['plan_hash'],[$compiled['normalized_plan']])){
            throw new RuntimeException('Invalid, expired, stale or mismatched draft receipt.');
        }
        return $compiled;
    }

    public function verify(array $input){
        try{
            $compiled=$this->validate($input,true);
            $response=$this->response($compiled);
            unset($response['proposed_source']);
            return ['verified'=>true]+$response;
        }catch(InvalidArgumentException|RuntimeException $e){return new \WP_Error('avada_mcp_draft_plan_failed',$e->getMessage());}
    }

    public static function verification_schema(bool $preview=true):array {
        return ['type'=>'object','properties'=>[
            'plan'=>self::input_schema($preview),
            'policy_snapshot'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
            'plan_hash'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
            'receipt'=>['type'=>'object','properties'=>[
                'signature'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
                'expires_at'=>['type'=>'integer','minimum'=>1],
            ],'required'=>['signature','expires_at'],'additionalProperties'=>false],
        ],'required'=>['plan','policy_snapshot','plan_hash','receipt'],'additionalProperties'=>false];
    }

    private static function design_schema():array {
        return ['type'=>'array','minItems'=>1,'maxItems'=>20,'items'=>[
            'type'=>'object','properties'=>[
                'attribute'=>['type'=>'string','pattern'=>'^[a-z0-9_]{1,160}$'],
                'value'=>['type'=>'string','minLength'=>1,'maxLength'=>160],
            ],'required'=>['attribute','value'],'additionalProperties'=>false,
        ]];
    }

    /** Both new layout and column insertion use exactly this element grammar. */
    public static function node_schema(bool $preview=true):array {
        $properties=[
            'kind'=>['type'=>'string','enum'=>$preview?['title','text','button','alert','separator']:['title','text']],
            'content'=>['type'=>'string','minLength'=>1,'maxLength'=>4096,'description'=>'Required except on Separator. Only Text Block accepts rich content.'],
            'format'=>['type'=>'string','enum'=>['plain','rich']],
            'size'=>['type'=>'string','enum'=>['1','2','3','4','5','6'],'description'=>'Title heading level only.'],
        ];
        if($preview){
            $properties['anchor']=['type'=>'string','pattern'=>'^#'.NativeLayout::ID_PATTERN.'$','description'=>'Required only on Button. Same-page fragment.'];
            $properties['design']=self::design_schema();
        }
        return ['type'=>'object','properties'=>$properties,'required'=>$preview?['kind']:['kind','content'],'additionalProperties'=>false];
    }

    public static function input_schema(bool $preview=true):array {
        $column=['elements'=>['type'=>'array','minItems'=>1,'maxItems'=>8,'items'=>self::node_schema($preview)]];
        $container=[];
        $plan=['title'=>['type'=>'string','minLength'=>1,'maxLength'=>200,'description'=>'Up to 200 Unicode code points of plain text.']];
        if($preview){
            $plan['layout']=['type'=>'string','enum'=>['responsive'],'description'=>'Required for custom widths, design, IDs, Buttons, Alerts or Separators. Preview only.'];
            $container['id']=['type'=>'string','pattern'=>'^'.NativeLayout::ID_PATTERN.'$'];
            $container['design']=$column['design']=self::design_schema();
            $width=['type'=>'array','minItems'=>1,'maxItems'=>4,'items'=>['type'=>'string','enum'=>array_keys(NativeLayout::TWELFTHS)]];
            $container['widths']=['type'=>'object','properties'=>array_fill_keys(['large','medium','small'],$width),
                'description'=>'One fraction per column. Fill one desktop row. Medium and small may wrap onto complete rows.','additionalProperties'=>false];
        }
        $container['columns']=['type'=>'array','minItems'=>1,'maxItems'=>4,'items'=>[
            'type'=>'object','properties'=>$column,'required'=>['elements'],'additionalProperties'=>false,
        ]];
        $plan['containers']=['type'=>'array','minItems'=>1,'maxItems'=>8,'items'=>[
            'type'=>'object','properties'=>$container,'required'=>['columns'],'additionalProperties'=>false,
        ]];
        return ['type'=>'object','properties'=>$plan,'required'=>['title','containers'],'additionalProperties'=>false];
    }
}
