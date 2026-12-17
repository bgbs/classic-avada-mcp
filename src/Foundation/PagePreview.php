<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

use AvadaMcp\Avada\StructuralEditor;
use InvalidArgumentException;
use RuntimeException;

/** Restricted page reads and ephemeral structural previews, not a writer. */
final class PagePreview {
    private function editor(int $id) {
        if(strtolower(get_template())!=='avada'||!function_exists('fusion_builder_map')){
            return new \WP_Error('avada_mcp_page_unavailable','Classic Avada Builder runtime unavailable.');
        }
        $p=get_post($id);
        if(!$p instanceof \WP_Post||$p->post_type!=='page'||in_array($p->post_status,['trash','auto-draft'],true)||
            !current_user_can('read_post',$id)||!current_user_can('edit_post',$id)||
            get_post_meta($id,'fusion_builder_status',true)!=='active'){
            return new \WP_Error('avada_mcp_page_unavailable','No editable active-builder page found.');
        }
        $registry=new RegistryInspector();
        $leaves=[];$sizes=[];
        foreach(['fusion_title','fusion_text'] as $tag){
            $schema=$registry->element_schema($tag);
            if(!is_array($schema)){continue;}
            $leaves[]=$tag;
            if($tag==='fusion_title'){
                foreach($schema['fields'] as $field){
                    if($field['id']!=='size'){continue;}
                    foreach($field['details']['choices']??[] as $choice){$sizes[]=$choice['value'];}
                }
            }
        }
        if($leaves===[]){return new \WP_Error('avada_mcp_page_unavailable','Required native element registry unavailable.');}
        return new StructuralEditor($p->post_content,$leaves,$sizes);
    }

    public function inspect(array $input){
        try {
            $editor=$this->editor((int)$input['page_id']);
            if(is_wp_error($editor)){return $editor;}
            return ['page_id'=>(int)$input['page_id']]+$editor->inspect((int)($input['offset']??0),(int)($input['limit']??100));
        } catch(RuntimeException|InvalidArgumentException $e){
            return new \WP_Error('avada_mcp_page_preview_failed',$e->getMessage());
        }
    }

    public function preview(array $input){
        try {
            $editor=$this->editor((int)$input['page_id']);
            if(is_wp_error($editor)){return $editor;}
            $result=$editor->preview($input['source_hash'],$input['operations']);
            unset($result['source']); // Avoid returning the full page or unrelated private content.
            return ['page_id'=>(int)$input['page_id']]+$result;
        } catch(RuntimeException|InvalidArgumentException $e){
            return new \WP_Error('avada_mcp_page_preview_failed',$e->getMessage());
        }
    }
}
