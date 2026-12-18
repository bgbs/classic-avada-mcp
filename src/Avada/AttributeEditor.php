<?php
declare(strict_types=1);
namespace AvadaMcp\Avada;

use AvadaMcp\Foundation\SchemaProjection;
use InvalidArgumentException;
use RuntimeException;

/**
 * Native-schema-constrained previews of existing attributes. Distinct from
 * the structural editor: this can modify attributes on containers/columns
 * without rebuilding the whole subtree. No generic shortcode writer.
 */
final class AttributeEditor {
    public const TAGS=['fusion_builder_container','fusion_builder_row','fusion_builder_column',
        'fusion_builder_row_inner','fusion_builder_column_inner','fusion_title','fusion_text',
        'fusion_button','fusion_imageframe','fusion_separator','fusion_image'];
    private array $fields=[];
    private LosslessDocument $doc;
    private array $tokens;
    private array $offsets=[];

    public function __construct(private string $source,array $schemas){
        $allow=[];
        foreach(self::TAGS as $tag){
            if(!isset($schemas[$tag])||!is_array($schemas[$tag])){continue;}
            $allow[$tag]=[];
            foreach($schemas[$tag]['fields']??[] as $field){
                $name=$field['id']??null;
                if(!is_string($name)||!isset($field['details'])||!is_array($field['details'])||
                    !$this->reviewed($name)){continue;}
                $d=$field['details'];
                if($this->kind($name,$d)!==null){
                    $this->fields[$tag][$name]=$d;
                    $allow[$tag][]=$name;
                }
            }
        }
        $this->doc=LosslessDocument::parse($source,$allow);
        $this->tokens=$this->doc->tokens();
        foreach($this->tokens as $i=>$t){if(in_array($t['kind'],['open','single'],true)){$this->offsets[$t['start']]=$i;}}
    }

    private function reviewed(string $name):bool{
        return preg_match('/^(?:(?:background|text|title|border|button|icon|separator)_color|color|(?:padding|margin)_(?:top|right|bottom|left)|(?:width|height|min_width|max_width|min_height|max_height|font_size|line_height|letter_spacing|border_radius|border_size|border_width)|(?:size|type|alignment|align|text_align|justify_content|align_items|direction|wrap|border_style))(?:_(?:small|medium|large|mobile|tablet))?$/D',$name)===1;
    }

    private function kind(string $name,array $d):?string{
        $type=$d['type']??'';
        if(in_array($type,['color','colorpicker','colorpickeralpha','color-alpha','color-alpha-picker'],true)){return 'color';}
        if(in_array($type,['dimension','dimension-field','spacing'],true)){return 'dimension';}
        if(in_array($type,['range','slider','number','numeric'],true)&&isset($d['constraints']['min'],$d['constraints']['max'])){return 'number';}
        if(in_array($type,['select','radio','radio-buttonset','radio_button_set','buttonset','selectgroup','switch'],true)&&!empty($d['choices'])){return 'choice';}
        // Classic often registers CSS dimension fields as textfield.
        if(in_array($type,['text','textfield'],true)&&preg_match('/^(?:(?:padding|margin)_(?:top|right|bottom|left)|width|height|min_width|max_width|min_height|max_height|font_size|line_height|letter_spacing|border_radius|border_size|border_width)(?:_(?:small|medium|large|mobile|tablet))?$/D',$name)){return 'dimension';}
        return null;
    }

    private function valid(string $name,string $value,array $d):bool{
        $kind=$this->kind($name,$d);
        if($kind==='color'){return SchemaProjection::color($value);}
        if($kind==='dimension'){return SchemaProjection::dimension($value);}
        if($kind==='choice'){
            foreach($d['choices'] as $c){if(($c['value']??null)===$value){return true;}}
            return false;
        }
        if($kind==='number'){
            if(!preg_match('/^-?[0-9]{1,8}(?:\.[0-9]{1,6})?$/D',$value)){return false;}
            $v=(float)$value;$b=$d['constraints'];
            if($v<(float)$b['min']||$v>(float)$b['max']){return false;}
            if(isset($b['step'])&&(float)$b['step']>0){
                $n=($v-(float)$b['min'])/(float)$b['step'];
                if(abs($n-round($n))>0.00001){return false;}
            }
            return true;
        }
        return false;
    }

    private function target(int $offset):array{
        if(!$this->doc->is_editable()||!isset($this->offsets[$offset])){throw new RuntimeException('Ambiguous source or invalid element offset.');}
        $i=$this->offsets[$offset];$t=$this->tokens[$i];
        if(!($t['targetable']??false)){throw new RuntimeException('Unregistered element or protected ancestor.');}
        $cur=$i;
        while($cur!==null){
            $node=$this->tokens[$cur];
            if(preg_match('/(?:^|\s)(?:[a-z0-9_-]*global[a-z0-9_-]*|library_id|template_id|element_id)\s*=/i',$node['attribute_source']??'')){
                throw new RuntimeException('Shared or reusable context is protected.');
            }
            $cur=$node['parent'];
        }
        return $t;
    }

    public function inspect(int $offset):array{
        $t=$this->target($offset);$fields=[];
        // Use exact tokenizer attribute spans, not decoded/reformatted values.
        $attrs=$this->doc->attribute_spans($offset);
        foreach($attrs as $name=>$span){
            if(!isset($this->fields[$t['tag']][$name])){continue;}
            $v=substr($this->source,$span['start'],$span['end']-$span['start']);
            $d=$this->fields[$t['tag']][$name];
            if(!$this->valid($name,$v,$d)){continue;}
            $fields[]=['id'=>$name,'value'=>$v,'schema'=>$d];
        }
        return ['source_hash'=>$this->doc->hash(),'element'=>$t['tag'],'offset'=>$offset,'attributes'=>$fields,'persisted'=>false];
    }

    public function preview(string $hash,array $edits):array{
        if(!array_is_list($edits)||$edits===[]||count($edits)>20){throw new InvalidArgumentException('Supply 1–20 attribute edits.');}
        $changes=[];
        foreach($edits as $e){
            if(!is_array($e)||!is_int($e['offset']??null)||!is_string($e['attribute']??null)||!is_string($e['value']??null)){
                throw new InvalidArgumentException('Invalid attribute edit.');
            }
            $t=$this->target($e['offset']);$name=$e['attribute'];$d=$this->fields[$t['tag']][$name]??null;
            if($d===null||!$this->valid($name,$e['value'],$d)){throw new RuntimeException('Attribute or value outside the native preview policy.');}
            $span=$this->doc->attribute_spans($e['offset'])[$name]??null;
            if($span===null){throw new RuntimeException('Only existing attributes may be edited.');}
            $old=substr($this->source,$span['start'],$span['end']-$span['start']);
            if(!$this->valid($name,$old,$d)){throw new RuntimeException('Existing attribute encoding or value is unsupported.');}
            $changes[]=['offset'=>$e['offset'],'element'=>$t['tag'],'attribute'=>$name,'before'=>$old,'after'=>$e['value']];
        }
        $result=$this->doc->preview_attributes($hash,$edits);
        return ['before_hash'=>$hash,'after_hash'=>hash('sha256',$result),'changes'=>$changes,'source'=>$result,'persisted'=>false];
    }
}
