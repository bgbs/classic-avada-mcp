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

    /** Builder can capture zero-width alignment media queries before the
     * theme supplies its defaults. Read only the captured numeric symptom.
     * A healthy or unavailable query never establishes rendered alignment. */
    private static function warning(string $tag,string $name): ?string {
        if (!defined('FUSION_BUILDER_VERSION') || FUSION_BUILDER_VERSION !== '3.17.3') return null;
        $fields = ['fusion_title'=>'content_align','fusion_text'=>'content_alignment','fusion_button'=>'alignment'];
        if (!isset($fields[$tag])) return null;
        foreach (['medium','small'] as $state) {
            if ($name !== $fields[$tag].'_'.$state) continue;
            $query = $GLOBALS[$state.'_media_query'] ?? null;
            if (is_string($query) && strlen($query) <= 512 && preg_match('/\bmax-width\s*:\s*0px\b/i',$query)) {
                return 'Builder captured a zero-width media query. Verify alignment at this breakpoint in the browser.';
            }
        }
        return null;
    }

    /** Only called with a validated literal element from the compiler. */
    public static function node_warnings(array $node): array {
        $warnings=[];
        foreach($node['design']??[] as $item){
            $warning=self::warning('fusion_'.$node['kind'],$item['attribute']);
            if ($warning!==null) $warnings[]=['attribute'=>$item['attribute'],'message'=>$warning];
        }
        return $warnings;
    }

    public function inspect(array $input){
        try{
            $id=(int)$input['page_id'];$s=$this->editor($id);
            if(is_wp_error($s)){return $s;}
            $r=$s['editor']->inspect((int)$input['offset']);
            foreach ($r['controls'] as $i=>$control) {
                $warning=self::warning($r['element'],$control['id']);
                if ($warning !== null) $r['controls'][$i]['render_warning']=$warning;
            }
            return ['page_id'=>$id]+$r;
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
            foreach ($r['changes'] as $change) {
                $warning=self::warning($change['element'],$change['attribute']);
                if ($warning !== null) {
                    $r['preflight']['render_warnings'][]=['offset'=>$change['offset'],
                        'attribute'=>$change['attribute'],'message'=>$warning];
                }
            }
            return ['page_id'=>$id]+$r;
        }catch(RuntimeException|InvalidArgumentException $e){return new \WP_Error('avada_mcp_element_preview_failed',$e->getMessage());}
    }
}
