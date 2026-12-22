<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;
use AvadaMcp\Avada\AttributeEditor;
use InvalidArgumentException;
use RuntimeException;

final class ElementPreview {
    private function editor(int $id){
        $p=PageAccess::get($id,true);
        if(is_wp_error($p)){return $p;}
        $r=new RegistryInspector();$schemas=[];
        foreach(AttributeEditor::TAGS as $tag){
            $s=$r->element_schema($tag);
            if(is_array($s)){$schemas[$tag]=$s;}
        }
        if($schemas===[]){return new \WP_Error('avada_mcp_element_preview_unavailable','Native registry unavailable.');}
        return ['post'=>$p,'editor'=>new AttributeEditor($p->post_content,$schemas)];
    }

    public function inspect(array $input){
        try{
            $id=(int)$input['page_id'];$s=$this->editor($id);
            if(is_wp_error($s)){return $s;}
            return ['page_id'=>$id]+$s['editor']->inspect((int)$input['offset']);
        }catch(RuntimeException|InvalidArgumentException $e){return new \WP_Error('avada_mcp_element_preview_failed',$e->getMessage());}
    }

    public function preview(array $input){
        try{
            $id=(int)$input['page_id'];$s=$this->editor($id);
            if(is_wp_error($s)){return $s;}
            $r=$s['editor']->preview($input['source_hash'],$input['edits']);
            unset($r['source']);
            $r['receipt']=ChangeReceipt::issue('page-attributes',$id,$r['before_hash'],$r['after_hash'],$input['edits']);
            $r['preflight']=ChangeReceipt::preflight($s['post']);
            return ['page_id'=>$id]+$r;
        }catch(RuntimeException|InvalidArgumentException $e){return new \WP_Error('avada_mcp_element_preview_failed',$e->getMessage());}
    }
}
