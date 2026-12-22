<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

use AvadaMcp\Avada\DraftPlan;
use InvalidArgumentException;
use RuntimeException;

/** Read-only draft plan and receipt verification. There is no create endpoint. */
final class DraftPreview {
    private function compile(array $plan):array {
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
        $result=DraftPlan::compile($plan,$schemas);
        $result['policy_snapshot']=ChangeReceipt::snapshot('draft-plan-v1',[FUSION_BUILDER_VERSION,$result['policy']]);
        return $result;
    }

    private function response(array $compiled):array {
        return ['post_type'=>'page','post_status'=>'draft','post_title'=>$compiled['post']['post_title'],
            'proposed_builder_status'=>'active','proposed_source'=>$compiled['post']['post_content'],
            'source_hash'=>$compiled['source_hash'],'plan_hash'=>$compiled['plan_hash'],
            'policy_snapshot'=>$compiled['policy_snapshot'],'counts'=>$compiled['counts'],'source_bytes'=>$compiled['source_bytes'],
            'persisted'=>false,'write_supported'=>false,'requires_native_editor_and_save_validation'=>true];
    }

    public function preview(array $plan){
        try{
            $compiled=$this->compile($plan);
            return $this->response($compiled)+['receipt'=>ChangeReceipt::issue('draft-plan',0,$compiled['policy_snapshot'],$compiled['plan_hash'],[$compiled['normalized_plan']])];
        }catch(InvalidArgumentException|RuntimeException $e){return new \WP_Error('avada_mcp_draft_plan_failed',$e->getMessage());}
    }

    /** Shared validation for read-only verification and the local writer. */
    public function verified_plan(array $input):array {
        if(count($input)!==4||!is_array($input['plan']??null)||!is_array($input['receipt']??null)||
            !is_string($input['policy_snapshot']??null)||!is_string($input['plan_hash']??null)){
            throw new InvalidArgumentException('Invalid draft receipt input.');
        }
        $compiled=$this->compile($input['plan']);
        if(!hash_equals($compiled['policy_snapshot'],$input['policy_snapshot'])||
            !hash_equals($compiled['plan_hash'],$input['plan_hash'])||
            !ChangeReceipt::verify($input['receipt'],'draft-plan',0,$compiled['policy_snapshot'],$compiled['plan_hash'],[$compiled['normalized_plan']])){
            throw new RuntimeException('Invalid, expired, stale or mismatched draft receipt.');
        }
        return $compiled;
    }

    public function verify(array $input){
        try{
            $compiled=$this->verified_plan($input);
            $response=$this->response($compiled);
            unset($response['proposed_source']);
            return ['verified'=>true]+$response;
        }catch(InvalidArgumentException|RuntimeException $e){return new \WP_Error('avada_mcp_draft_plan_failed',$e->getMessage());}
    }

    public static function verification_schema():array {
        return ['type'=>'object','properties'=>[
            'plan'=>self::input_schema(),
            'policy_snapshot'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
            'plan_hash'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
            'receipt'=>['type'=>'object','properties'=>[
                'signature'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
                'expires_at'=>['type'=>'integer','minimum'=>1],
            ],'required'=>['signature','expires_at'],'additionalProperties'=>false],
        ],'required'=>['plan','policy_snapshot','plan_hash','receipt'],'additionalProperties'=>false];
    }

    public static function input_schema():array {
        return ['type'=>'object','properties'=>[
            'title'=>['type'=>'string','minLength'=>1,'maxLength'=>200,'description'=>'Up to 200 Unicode code points; plain text.'],
            'containers'=>['type'=>'array','minItems'=>1,'maxItems'=>8,'items'=>[
                'type'=>'object','properties'=>[
                    'columns'=>['type'=>'array','minItems'=>1,'maxItems'=>4,'items'=>[
                        'type'=>'object','properties'=>[
                            'elements'=>['type'=>'array','minItems'=>1,'maxItems'=>8,'items'=>[
                                'type'=>'object','properties'=>[
                                    'kind'=>['type'=>'string','enum'=>['title','text']],
                                    'content'=>['type'=>'string','minLength'=>1,'maxLength'=>4096,'description'=>'Up to 4096 Unicode code points including markup; overall generated source limited to 65536 bytes.'],
                                    'format'=>['type'=>'string','enum'=>['plain','rich']],
                                    'size'=>['type'=>'string','enum'=>['1','2','3','4','5','6']],
                                ],'required'=>['kind','content'],'additionalProperties'=>false,
                            ]],
                        ],'required'=>['elements'],'additionalProperties'=>false,
                    ]],
                ],'required'=>['columns'],'additionalProperties'=>false,
            ]],
        ],'required'=>['title','containers'],'additionalProperties'=>false];
    }
}
