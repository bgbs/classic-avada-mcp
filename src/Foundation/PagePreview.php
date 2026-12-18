<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

use AvadaMcp\Avada\StructuralEditor;
use InvalidArgumentException;
use RuntimeException;

/** Restricted page reads and ephemeral structural previews, not a writer. */
final class PagePreview {
    private function editor(int $id) {
        $p=PageAccess::get($id,true);
        if(is_wp_error($p)){return $p;}
        $registry=new RegistryInspector();
        $leaves=[];$sizes=[];$hints=[];
        foreach(['fusion_title','fusion_text'] as $tag){
            $schema=$registry->element_schema($tag);
            if(!is_array($schema)){continue;}
            $leaves[]=$tag;$hints[$tag]=$schema['stored_attribute_hints']??[];
            if($tag==='fusion_title'){
                foreach($schema['fields'] as $field){
                    if($field['id']!=='size'){continue;}
                    foreach($field['details']['choices']??[] as $choice){$sizes[]=$choice['value'];}
                }
            }
        }
        if($leaves===[]){return new \WP_Error('avada_mcp_page_unavailable','Required native element registry unavailable.');}
        return ['post'=>$p,'editor'=>new StructuralEditor($p->post_content,$leaves,$sizes,$hints)];
    }

    public function inspect(array $input){
        try {
            $state=$this->editor((int)$input['page_id']);
            if(is_wp_error($state)){return $state;}
            $editor=$state['editor'];
            return ['page_id'=>(int)$input['page_id']]+$editor->inspect((int)($input['offset']??0),(int)($input['limit']??100));
        } catch(RuntimeException|InvalidArgumentException $e){
            return new \WP_Error('avada_mcp_page_preview_failed',$e->getMessage());
        }
    }

    public function preview(array $input){
        try {
            $state=$this->editor((int)$input['page_id']);
            if(is_wp_error($state)){return $state;}
            $editor=$state['editor'];
            $result=$editor->preview($input['source_hash'],$input['operations']);
            unset($result['source']); // Avoid returning the full page or unrelated private content.
            $result['receipt']=ChangeReceipt::issue('page-structure',(int)$input['page_id'],$result['before_hash'],$result['after_hash'],$input['operations']);
            $result['preflight']=ChangeReceipt::preflight($state['post']);
            return ['page_id'=>(int)$input['page_id']]+$result;
        } catch(RuntimeException|InvalidArgumentException $e){
            return new \WP_Error('avada_mcp_page_preview_failed',$e->getMessage());
        }
    }
}
