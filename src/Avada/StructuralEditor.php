<?php
declare(strict_types=1);
namespace AvadaMcp\Avada;

use InvalidArgumentException;
use RuntimeException;

/**
 * Pure, conservative structural previews for simple native title/text leaves.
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

    public function __construct(private string $source, array $leaves, array $title_sizes = []) {
        $this->sizes=array_values(array_intersect(['1','2','3','4','5','6'],$title_sizes));
        $this->map=array_fill_keys(self::STRUCTURES,[]);
        foreach(array_intersect(['fusion_title','fusion_text'],$leaves) as $leaf) {
            $this->map[$leaf]=$leaf==='fusion_title'&&$this->sizes!==[]?['size']:[];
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
                        $row['accepts_preview_insert']=true;
                    } elseif(in_array($t['tag'],['fusion_title','fusion_text'],true)) {
                        $leaf=$this->leaf($i);
                        $row['targetable']=true;
                        $row['text_preview']=function_exists('mb_substr')?mb_substr($leaf['text'],0,160):substr($leaf['text'],0,160);
                        if(preg_match('//u',$row['text_preview'])!==1){$row['text_preview']='';}
                        $row['attributes']=$leaf['attributes'];
                    }
                } catch(RuntimeException|InvalidArgumentException $e) {
                    // Unsupported structures remain visible, but not editable.
                }
            }
            $rows[]=$row;
        }
        return ['source_hash'=>$this->doc->hash(),'source_bytes'=>strlen($this->source),
            'document_editable'=>$this->doc->is_editable(),'diagnostics'=>$this->doc->diagnostics(),
            'total'=>count($rows),'offset'=>$offset,'items'=>array_slice($rows,max(0,$offset),max(1,min(100,$limit))),
            'preview_elements'=>array_values(array_intersect(array_keys($this->map),['fusion_title','fusion_text'])),
            'title_sizes'=>$this->sizes,'persisted'=>false];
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
                'move','duplicate'=>['op','target','column','before'],
                'remove'=>['op','target'],
                'update'=>['op','target','attribute','value'],
                'replace_text'=>['op','target','text'],
                default=>throw new InvalidArgumentException('Unknown operation.'),
            };
            if(array_diff(array_keys($op),$keys)!==[]){throw new InvalidArgumentException('Unexpected operation field.');}
            $target=$kind==='insert'?null:$this->node($op['target']??null);
            $leaf=$target===null?null:$this->leaf($target);
            $anchor=null;
            if(in_array($kind,['insert','move','duplicate'],true)){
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
        return $this->plain($text)||($tag==='fusion_text'&&RichText::valid($text));
    }

    private function plain($text):bool {
        return is_string($text)&&strlen($text)<=4096&&preg_match('//u',$text)===1&&strpbrk($text,'[]<>&')===false&&preg_match('/[\x00-\x1F\x7F]/',$text)!==1;
    }

    private function unshared(array $token):void {
        if(preg_match('/(?:^|\s)(?:[a-z0-9_-]*global[a-z0-9_-]*|library_id|template_id|element_id)\s*=/i',$token['attribute_source']??'')){
            throw new RuntimeException('Shared or reusable element is not supported.');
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

    private function leaf(int $i):array {
        $t=$this->tokens[$i];
        if(!isset($this->map[$t['tag']])||!in_array($t['tag'],['fusion_title','fusion_text'],true)||
            !($t['targetable']??false)||$t['kind']!=='open'||!is_int($t['pair'])||!is_int($t['parent'])){
            throw new RuntimeException('Only registered, enclosing, simple title/text leaves are supported.');
        }
        $this->column($t['parent']);
        $this->unshared($t);
        $attr=trim($t['attribute_source']);
        $attributes=[];
        if($attr!==''){
            if($t['tag']!=='fusion_title'||!preg_match('/^size\s*=\s*(?:"([1-6])"|\'([1-6])\'|([1-6]))$/D',$attr,$m)){
                throw new RuntimeException('Leaf has unsupported or potentially shared attributes.');
            }
            $size=($m[1]??'')!==''?$m[1]:(($m[2]??'')!==''?$m[2]:($m[3]??''));
            if(!in_array($size,$this->sizes,true)){throw new RuntimeException('Title size not in registered choices.');}
            $attributes=['size'=>$size];
        }
        $close=$this->tokens[$t['pair']];
        $text=substr($this->source,$t['end'],$close['start']-$t['end']);
        if(!$this->valid_text($t['tag'],$text)){throw new RuntimeException('Leaf has unapproved markup, nesting or unsupported text.');}
        return ['tag'=>$t['tag'],'start'=>$t['start'],'end'=>$close['end'],
            'raw'=>substr($this->source,$t['start'],$close['end']-$t['start']),'text'=>$text,'attributes'=>$attributes];
    }

    private function anchor(int $column,$before):int {
        $this->column($column);
        if($before===null){return $this->tokens[$this->tokens[$column]['pair']]['start'];}
        $i=$this->node($before);
        if(!in_array($i,$this->children($column),true)){throw new RuntimeException('Anchor must be a direct child of destination column.');}
        return $this->tokens[$i]['start'];
    }
}
