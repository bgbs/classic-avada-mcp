<?php
declare(strict_types=1);
namespace AvadaMcp\Avada;

use InvalidArgumentException;
use RuntimeException;

/**
 * Pure structural previews for title/text leaves and optional native inserts.
 * All offsets refer to the same immutable original document. Never writes
 * posts, renders shortcodes, or accepts arbitrary HTML/shortcode fragments.
 */
final class StructuralEditor {
    private const STRUCTURES = [
        'fusion_builder_container','fusion_builder_row','fusion_builder_column',
        'fusion_builder_row_inner','fusion_builder_column_inner',
    ];
    private const COLUMNS = ['fusion_builder_column','fusion_builder_column_inner'];
    private array $map;
    private array $sizes;
    private LosslessDocument $doc;
    private array $tokens;
    private array $offsets = [];
    private array $preserve_fields=[];
    private array $native_schemas=[];

    /** Only the read-only page preview supplies the fifth argument. Native
     * insertion is unavailable to callers using the original constructor. */
    public function __construct(private string $source, array $leaves, array $title_sizes = [], array $native_attribute_hints = [], array $native_schemas = []) {
        $this->sizes=array_values(array_intersect(['1','2','3','4','5','6'],$title_sizes));
        $this->map=array_fill_keys(self::STRUCTURES,[]);
        foreach(array_intersect(['fusion_title','fusion_text'],$leaves) as $leaf) {
            $this->map[$leaf]=$leaf==='fusion_title'&&$this->sizes!==[]?['size']:[];
            $this->preserve_fields[$leaf]=array_fill_keys(array_filter($native_attribute_hints[$leaf]??[],'is_string'),true);
        }
        if($native_schemas!==[]){
            foreach(NativeLayout::TAGS as $tag){
                $schema=$native_schemas[$tag]??null;
                if(!is_array($schema)||($schema['id']??null)!==$tag||($schema['render_shortcode_registered']??null)!==true){continue;}
                // Recognize these siblings for insertion anchors only. They
                // never become editable leaves or legacy insert candidates.
                if(in_array($tag,['fusion_button','fusion_alert','fusion_separator'],true)){$this->map[$tag]=[];}
                if(NativeLayout::supportsElement($tag,$native_schemas)){$this->native_schemas[$tag]=$schema;}
            }
        }
        $this->doc=LosslessDocument::parse($source,$this->map);
        $this->tokens=$this->doc->tokens();
        foreach($this->tokens as $i=>$t) {
            if(in_array($t['kind'],['open','single'],true)){$this->offsets[$t['start']]=$i;}
        }
    }

    public function inspect(int $offset=0,int $limit=100):array {
        $rows=[];
        foreach($this->offsets as $i) {
            $t=$this->tokens[$i];
            $parent=$t['parent'];
            $row=['offset'=>$t['start'],'element'=>$t['tag'],
                'parent_offset'=>$parent===null?null:$this->tokens[$parent]['start'],
                'targetable'=>false];
            if($this->doc->is_editable()) {
                try {
                    if(in_array($t['tag'],self::COLUMNS,true)) {
                        $this->column($i);
                        $row['accepts_preview_insert']=isset($this->map['fusion_title'])||isset($this->map['fusion_text']);
                        if($this->native_schemas!==[]){
                            $row['accepts_native_insert']=false;
                            $this->native_column($i);
                            $row['accepts_native_insert']=true;
                        }
                    } elseif(in_array($t['tag'],['fusion_title','fusion_text'],true)) {
                        $leaf=$this->leaf($i);
                        $row['targetable']=true;
                        $row['text_preview']=function_exists('mb_substr')?mb_substr($leaf['text'],0,160):substr($leaf['text'],0,160);
                        if(preg_match('//u',$row['text_preview'])!==1){$row['text_preview']='';}
                        $row['attributes']=$leaf['attributes'];
                        $row['supported_operations']=$leaf['operations'];
                        $row['preserved_attribute_names']=$leaf['preserved_attribute_names'];
                    }
                } catch(RuntimeException|InvalidArgumentException $e) {
                    // All these errors originate in our bounded validators.
                    $row['preview_blocker']=$e->getMessage();
                }
            }
            $rows[]=$row;
        }
        $result=['source_hash'=>$this->doc->hash(),'source_bytes'=>strlen($this->source),
            'document_editable'=>$this->doc->is_editable(),'diagnostics'=>$this->doc->diagnostics(),
            'total'=>count($rows),'offset'=>$offset,'items'=>array_slice($rows,max(0,$offset),max(1,min(100,$limit))),
            'preview_elements'=>array_values(array_intersect(array_keys($this->map),['fusion_title','fusion_text'])),
            'title_sizes'=>$this->sizes,'persisted'=>false];
        if($this->native_schemas!==[]){$result['native_insert_elements']=array_keys($this->native_schemas);}
        return $result;
    }

    /**
     * Preview 1-20 operations. Ranges must not overlap, including insertion
     * anchors at replacement boundaries. No offsets from intermediate results.
     * Returns the proposed exact source to the caller; no persistence.
     */
    public function preview(string $hash,array $operations):array {
        if(!hash_equals($this->doc->hash(),$hash)){throw new RuntimeException('Stale page snapshot.');}
        if(!$this->doc->is_editable()){throw new RuntimeException('Ambiguous page structure.');}
        if($operations===[]||count($operations)>20||!array_is_list($operations)){throw new InvalidArgumentException('Supply 1-20 operations.');}
        $patches=[];$changes=[];
        foreach($operations as $op) {
            if(!is_array($op)||!is_string($op['op']??null)){throw new InvalidArgumentException('Invalid operation.');}
            $kind=$op['op'];
            $keys=match($kind){
                'insert'=>['op','column','before','element','text','size'],
                'insert_element'=>['op','column','before','node'],
                'move','duplicate'=>['op','target','column','before'],
                'remove'=>['op','target'],
                'update'=>['op','target','attribute','value'],
                'replace_text'=>['op','target','text'],
                default=>throw new InvalidArgumentException('Unknown operation.'),
            };
            if(array_diff(array_keys($op),$keys)!==[]){throw new InvalidArgumentException('Unexpected operation field.');}
            $target=in_array($kind,['insert','insert_element'],true)?null:$this->node($op['target']??null);
            $leaf=$target===null?null:$this->leaf($target);
            if($leaf!==null&&!in_array($kind,$leaf['operations'],true)){
                throw new RuntimeException('Operation is not supported for this leaf; styled elements permit only guarded in-place edits.');
            }
            $anchor=null;
            if(in_array($kind,['insert','insert_element','move','duplicate'],true)){
                $column=$this->node($op['column']??null);
                $anchor=$this->anchor($column,$op['before']??null);
            }
            if($kind==='insert'){
                $tag=$op['element']??null;$text=$op['text']??null;$size=$op['size']??null;
                if(!is_string($tag)||!in_array($tag,['fusion_title','fusion_text'],true)||!isset($this->map[$tag])||!$this->valid_text($tag,$text)){
                    throw new InvalidArgumentException('Insert requires registered title/text and approved content.');
                }
                if($size!==null&&($tag!=='fusion_title'||!is_string($size)||!in_array($size,$this->sizes,true))){throw new InvalidArgumentException('Unsupported title size.');}
                $raw='['.$tag.($size!==null?' size="'.$size.'"':'').']'.$text.'[/'.$tag.']';
                $patches[]=['start'=>$anchor,'end'=>$anchor,'replacement'=>$raw];
                $changes[]=['op'=>$kind,'at'=>$anchor,'after'=>$raw];
            } elseif($kind==='insert_element'){
                if($this->native_schemas===[]){throw new RuntimeException('Native element insertion requires preview schemas.');}
                if(!is_array($op['node']??null)||array_is_list($op['node'])){throw new InvalidArgumentException('A native element node is required.');}
                $this->native_column($column);
                $raw=NativeLayout::element($op['node'],$this->native_schemas);
                $patches[]=['start'=>$anchor,'end'=>$anchor,'replacement'=>$raw];
                $changes[]=['op'=>$kind,'column'=>$op['column'],'at'=>$anchor,'after'=>$raw];
            } elseif($kind==='replace_text'){
                $text=$op['text']??null;
                if(!$this->valid_text($leaf['tag'],$text)){throw new InvalidArgumentException('Unsupported replacement text or markup.');}
                $token=$this->tokens[$target];$close=$this->tokens[$token['pair']];
                $patches[]=['start'=>$token['end'],'end'=>$close['start'],'replacement'=>$text];
                $changes[]=['op'=>$kind,'at'=>$token['start'],'before'=>$leaf['text'],'after'=>$text];
            } elseif($kind==='update'){
                $attribute=$op['attribute']??null;$value=$op['value']??null;
                if($leaf['tag']!=='fusion_title'||$attribute!=='size'||!is_string($value)||!in_array($value,$this->sizes,true)){
                    throw new InvalidArgumentException('Only an existing registered title size can be updated.');
                }
                $token=$this->tokens[$target];
                $updated=$this->doc->preview_attributes($hash,[['offset'=>$token['start'],'attribute'=>'size','value'=>$value]]);
                $newlen=strlen($token['raw'])+strlen($updated)-strlen($this->source);
                $raw=substr($updated,$token['start'],$newlen);
                $patches[]=['start'=>$token['start'],'end'=>$token['end'],'replacement'=>$raw];
                $changes[]=['op'=>$kind,'at'=>$token['start'],'before'=>$token['raw'],'after'=>$raw];
            } else {
                if($kind==='move'||$kind==='duplicate'){
                    $patches[]=['start'=>$anchor,'end'=>$anchor,'replacement'=>$leaf['raw']];
                }
                if($kind==='move'||$kind==='remove'){
                    $patches[]=['start'=>$leaf['start'],'end'=>$leaf['end'],'replacement'=>''];
                }
                $changes[]=['op'=>$kind,'from'=>$leaf['start'],'to'=>$anchor,'element'=>$leaf['tag'],'text'=>$leaf['text']];
            }
        }
        usort($patches,static fn($a,$b)=>$a['start']<=>$b['start']?:$a['end']<=>$b['end']);
        $prior=null;
        foreach($patches as $p){
            // Refuse boundary collisions too; this avoids ordering ambiguity.
            if($prior!==null&&$p['start']<=$prior['end']){throw new RuntimeException('Overlapping or adjacent edit ranges/anchors.');}
            $prior=$p;
        }
        $result=$this->source;
        foreach(array_reverse($patches) as $p){$result=substr_replace($result,$p['replacement'],$p['start'],$p['end']-$p['start']);}
        $next=LosslessDocument::parse($result,$this->map);
        if(!$next->is_editable()||$next->serialize()!==$result){throw new RuntimeException('Preview could not be safely reparsed.');}
        return ['source'=>$result,'before_hash'=>$hash,'after_hash'=>$next->hash(),'changes'=>$changes,'persisted'=>false];
    }

    private function node($offset):int {
        if(!is_int($offset)||!array_key_exists($offset,$this->offsets)){throw new InvalidArgumentException('Unknown original node offset.');}
        return $this->offsets[$offset];
    }

    private function valid_text(string $tag,$text):bool {
        return is_string($text)&&strpbrk($text,'{}')===false&&
            ($this->plain($text)||($tag==='fusion_text'&&RichText::valid($text)));
    }

    private function plain($text):bool {
        return is_string($text)&&strlen($text)<=4096&&preg_match('//u',$text)===1&&strpbrk($text,'[]<>&')===false&&preg_match('/[\x00-\x1F\x7F]/',$text)!==1;
    }

    private function unshared(array $token):void {
        if(LosslessDocument::protected_context($token['attribute_source']??'')){
            throw new RuntimeException('Shared or dynamic elements are protected.');
        }
    }

    /** Only whitespace and complete direct shortcode children in layout zones. */
    private function children(?int $parent):array {
        if($parent===null){$start=0;$end=count($this->tokens);}
        else {
            $p=$this->tokens[$parent];
            if($p['kind']!=='open'||!is_int($p['pair'])){throw new RuntimeException('Unbalanced parent.');}
            $start=$parent+1;$end=$p['pair'];
        }
        $children=[];
        for($i=$start;$i<$end;$i++){
            $t=$this->tokens[$i];
            if($t['kind']==='raw'){
                if(trim($t['raw'])!==''){throw new RuntimeException('Mixed markup or text in layout zone.');}
                continue;
            }
            if(!in_array($t['kind'],['open','single'],true)||$t['parent']!==$parent){throw new RuntimeException('Unsupported layout zone.');}
            $children[]=$i;
            if($t['kind']==='open'){
                if(!is_int($t['pair'])||$t['pair']>=$end){throw new RuntimeException('Unbalanced child.');}
                $i=$t['pair'];
            }
        }
        return $children;
    }

    private function column(int $index):void {
        $t=$this->tokens[$index];
        if(!in_array($t['tag'],self::COLUMNS,true)||!($t['targetable']??false)){throw new RuntimeException('Destination must be a native column.');}
        $path=$t['tag']==='fusion_builder_column'
            ? ['fusion_builder_column','fusion_builder_row','fusion_builder_container']
            : ['fusion_builder_column_inner','fusion_builder_row_inner','fusion_builder_column','fusion_builder_row','fusion_builder_container'];
        $cur=$index;
        foreach($path as $tag){
            if($cur===null||$this->tokens[$cur]['tag']!==$tag){throw new RuntimeException('Unsupported Avada layout ancestry.');}
            $node=$this->tokens[$cur];$this->unshared($node);
            $parent=$node['parent'];
            if(!in_array($cur,$this->children($parent),true)){throw new RuntimeException('Invalid layout boundary.');}
            $cur=$parent;
        }
        if($cur!==null){throw new RuntimeException('Unsupported nested layout.');}
        $this->children($index);
    }

    /** Additional checks for a new insertion only, after column() has verified
     * the entire layout path. Do not reinterpret an unknown sibling as a leaf. */
    private function native_column(int $index):void {
        for($cur=$index;$cur!==null;$cur=$this->tokens[$cur]['parent']){
            $this->doc->attribute_spans($this->tokens[$cur]['start']);
        }
        foreach($this->children($index) as $i){
            $child=$this->tokens[$i];
            $this->unshared($child);
            if($child['tag']==='fusion_builder_row_inner'&&$child['kind']==='open'){continue;}
            if(!($child['targetable']??false)||!in_array($child['tag'],NativeLayout::TAGS,true)){
                throw new RuntimeException('Unregistered sibling in native insertion column.');
            }
            if($child['tag']==='fusion_separator'){
                if(!$child['explicit_self_closing']||!str_ends_with($child['raw'],'/]')){
                    throw new RuntimeException('Separator must be explicitly self-closing.');
                }
            } elseif($child['kind']!=='open'||!($child['pair']===$i+1||($child['pair']===$i+2&&$this->tokens[$i+1]['kind']==='raw'))){
                throw new RuntimeException('Native insertion requires simple, enclosing sibling elements.');
            }
        }
    }

    private function leaf(int $i):array {
        $t=$this->tokens[$i];
        if(!isset($this->map[$t['tag']])||!in_array($t['tag'],['fusion_title','fusion_text'],true)||
            !($t['targetable']??false)||$t['kind']!=='open'||!is_int($t['pair'])||!is_int($t['parent'])){
            throw new RuntimeException('Only registered, enclosing, simple title/text leaves are supported.');
        }
        $this->column($t['parent']);
        $this->unshared($t);
        $spans=$this->doc->attribute_spans($t['start']);
        $attributes=[];$preserved=[];$styled=false;
        foreach($spans as $name=>$span){
            $value=substr($this->source,$span['start'],$span['end']-$span['start']);
            if($name==='size'&&$t['tag']==='fusion_title'){
                if(!in_array($value,$this->sizes,true)){throw new RuntimeException('Title size not in reviewed registered choices.');}
                $attributes['size']=$value;continue;
            }
            if(!isset($this->preserve_fields[$t['tag']][$name])||!$this->can_preserve($t['tag'],$name,$value)){
                throw new RuntimeException('Leaf has unsupported or potentially shared attributes.');
            }
            $preserved[]=$name;$styled=true;
        }
        $operations=['replace_text'];
        if(isset($attributes['size'])){$operations[]='update';}
        if(!$styled){$operations=array_merge($operations,['move','duplicate','remove']);}
        $close=$this->tokens[$t['pair']];
        $text=substr($this->source,$t['end'],$close['start']-$t['end']);
        if(!$this->valid_text($t['tag'],$text)){throw new RuntimeException('Leaf has unapproved markup, nesting or unsupported text.');}
        return ['tag'=>$t['tag'],'start'=>$t['start'],'end'=>$close['end'],
            'raw'=>substr($this->source,$t['start'],$close['end']-$t['start']),'text'=>$text,'attributes'=>$attributes,
            'operations'=>$operations,'preserved_attribute_names'=>$preserved];
    }

    /**
     * Read-only, source-reviewed static appearance attributes. The value is
     * retained exactly, never reconstructed, evaluated or copied elsewhere.
     * Native defaults/parameter hints must also identify the attribute.
     */
    private function can_preserve(string $tag,string $name,string $value):bool {
        if(strlen($value)>512||preg_match('//u',$value)!==1||preg_match('/[\x00-\x1f\x7f<>\[\]\\\\]/',$value)){return false;}
        // A disabled option may be explicitly stored as empty. Nonempty
        // conditional, dynamic, arbitrary HTML, link and style-code payloads
        // remain protected, even when registered.
        if(in_array($name,['logics','html_attributes','link_attributes','style_tag','link_url','before_text','after_text','rotation_text','highlight_text'],true)){
            return $value==='';
        }
        if($name==='title_type'){return $tag==='fusion_title'&&in_array($value,['','text'],true);}
        if($name==='title_link'){return $tag==='fusion_title'&&in_array($value,['','off','no','0'],true);}
        if($name==='link_target'){return $tag==='fusion_title'&&in_array($value,['','_self','_blank'],true);}
        // Preserve CSS selectors/IDs in place, never duplicate or relocate.
        if($name==='class'||$name==='id'){return preg_match('/^[A-Za-z0-9_ -]*$/D',$value)===1;}
        if(preg_match('/^(?:margin_(?:top|right|bottom|left)|width|min_width|max_width|content_align|content_alignment|font_size|line_height|letter_spacing)(?:_(?:medium|small|mobile))?$/D',$name)){return true;}
        if(in_array($name,['text_color','text_transform','hide_on_mobile','sticky_display','animation_type','animation_direction','animation_offset','animation_speed','animation_delay','animation_color','responsive_typography'],true)){return true;}
        if($tag==='fusion_title'){
            return in_array($name,['fusion_font_family_title_font','fusion_font_variant_title_font','style_type','sep_color','link_color','link_hover_color','text_shadow','text_shadow_blur','text_shadow_color','text_shadow_horizontal','text_shadow_vertical','text_stroke','text_stroke_size','text_stroke_color','text_overflow','gradient_font','gradient_start_color','gradient_end_color','gradient_start_position','gradient_end_position','gradient_type','radial_direction','linear_angle'],true);
        }
        return $tag==='fusion_text'&&in_array($name,['fusion_font_family_text_font','fusion_font_variant_text_font','columns','column_min_width','column_spacing','rule_color','rule_size','rule_style','disable_idd','user_select'],true);
    }

    private function anchor(int $column,$before):int {
        $this->column($column);
        if($before===null){return $this->tokens[$this->tokens[$column]['pair']]['start'];}
        $i=$this->node($before);
        if(!in_array($i,$this->children($column),true)){throw new RuntimeException('Anchor must be a direct child of destination column.');}
        return $this->tokens[$i]['start'];
    }
}
