<?php
declare(strict_types=1);
namespace AvadaMcp\Avada;

use AvadaMcp\Foundation\SchemaProjection;
use InvalidArgumentException;
use RuntimeException;

/** Ephemeral, byte-preserving edits to reviewed native design controls. */
final class AttributeEditor {
    public const TAGS = [
        'fusion_builder_container','fusion_builder_row','fusion_builder_column',
        'fusion_builder_row_inner','fusion_builder_column_inner','fusion_title','fusion_text',
        'fusion_button','fusion_imageframe','fusion_separator','fusion_image',
        'fusion_alert','fusion_checklist','fusion_li_item','fusion_fontawesome','fusion_person',
        'fusion_content_boxes','fusion_content_box','fusion_tabs','fusion_tab',
        'fusion_table','fusion_tagline_box','fusion_post_cards',
    ];
    private const COLORS = [
        'background_color','text_color','title_color','border_color','button_color','icon_color',
        'separator_color','color','accent_color','sep_color','icon_circle_color','circlecolor',
        'backgroundcolor','iconcolor','circlebordercolor','textcolor','bordercolor','body_color',
        'header_color','header_bg_color','cell_color','cell_bg_color','divider_color','title_text_color',
    ];
    private const CHOICES = [
        'size','type','alignment','align','text_align','justify_content','align_items','direction',
        'wrap','border_style','content_align','content_alignment','flex_align_items',
        'flex_justify_content','flex_wrap','content_wrap','title_alignment','button_size',
    ];
    private const NUMBERS = ['size','icon_size','border_size','border_width','bordersize','circlebordersize'];
    private const DIMENSION = '/^(?:(?:padding|margin|item_padding|item_margin|title_padding|cell_padding|border|border_sizes)_(?:top|right|bottom|left)|border_radius_(?:top|bottom)_(?:left|right)|spacing_(?:left|right)|width|height|min_width|max_width|min_height|max_height|font_size|line_height|letter_spacing|border_radius|border_size|border_width)$/D';
    private const WIDTHS = ['1_1','1_2','1_3','1_4'];
    private array $fields = [];
    private array $bindings = [];
    private LosslessDocument $doc;
    private array $tokens;
    private array $offsets = [];

    public function __construct(private string $source,array $schemas) {
        $allow = [];
        foreach (self::TAGS as $tag) {
            if (!isset($schemas[$tag]) || !is_array($schemas[$tag])) continue;
            $this->fields[$tag] = [];
            $this->project($tag,$schemas[$tag]);
            $allow[$tag] = array_keys($this->fields[$tag]);
            if (isset($this->bindings[$tag])) $allow[$tag][] = 'dynamic_params';
        }
        $this->doc = LosslessDocument::parse($source,$allow);
        $this->tokens = $this->doc->tokens();
        foreach ($this->tokens as $i=>$t) {
            if (in_array($t['kind'],['open','single'],true)) $this->offsets[$t['start']] = $i;
        }
    }

    /** A suffix requires both a responsive parent and evidence of the stored key.
     * An explicit field always takes precedence, including one we cannot edit. */
    private function project(string $tag,array $schema): void {
        $hints = array_fill_keys($schema['stored_attribute_hints'] ?? [],true);
        $fields = $schema['fields'] ?? [];
        $explicit = array_fill_keys(array_column($fields,'id'),true);
        foreach ($fields as $field) {
            $id = $field['id'] ?? null;
            $d = $field['details'] ?? null;
            if (!is_string($id) || !is_array($d) || !empty($d['editor_expansion_required'])) continue;
            if ($id === 'element_content' && ($d['type'] ?? '') === 'tinymce' &&
                ($d['post_title_binding_supported'] ?? false) === true && ($d['dynamic_data_supported'] ?? false) === true) {
                $this->bindings[$tag] = true;
                continue;
            }
            $width = $id === 'type' && ($d['type'] ?? '') === 'column_width' &&
                in_array($tag,['fusion_builder_column','fusion_builder_column_inner'],true);
            if (preg_match('/^type(?:_|$)/D',$id) && !$width && !in_array($tag,['fusion_button','fusion_alert'],true)) continue;
            $components = $d['component_fields'] ?? [];
            if ($components && ($d['type'] ?? '') !== 'dimension') continue;
            foreach ($components ?: [$id] as $name) {
                if ($components && isset($explicit[$name])) continue;
                $kind = $width ? 'fraction' : $this->kind($name,$d);
                $base = preg_replace('/_(?:small|medium|large|mobile|tablet)$/D','',$name);
                if ($kind === null || ($tag === 'fusion_title' && $base === 'size' && $kind !== 'choice')) continue;
                if ($kind === 'choice') {
                    $d['choices'] = array_values(array_filter($d['choices'],static function ($c) use ($tag,$base) {
                        $v = $c['value'] ?? '';
                        if ($v === '') return false;
                        if ($base === 'size' && $tag === 'fusion_title') return in_array($v,['1','2','3','4','5','6'],true);
                        if ($base === 'type' && $tag === 'fusion_button') return in_array($v,['flat','3d'],true);
                        if ($base === 'type' && $tag === 'fusion_alert') return in_array($v,['general','notice','error','success','custom'],true);
                        return true;
                    }));
                    if (!$d['choices']) continue;
                }
                $control = ['kind'=>$kind,'native_field'=>$id,'schema'=>$d];
                // Changing desktop column layout is outside this preview.
                if (!$width) $this->fields[$tag][$name] = $control;
                if (empty($d['responsive']) || preg_match('/_(?:small|medium|large|mobile|tablet)$/D',$name)) continue;
                foreach (['medium','small'] as $state) {
                    $key = $name.'_'.$state;
                    if (isset($hints[$key]) && !isset($explicit[$key])) $this->fields[$tag][$key] = $control;
                }
            }
        }
    }

    private function kind(string $name,array $d): ?string {
        $type = $d['type'] ?? '';
        $base = preg_replace('/_(?:small|medium|large|mobile|tablet)$/D','',$name);
        if (in_array($base,self::COLORS,true) &&
            in_array($type,['color','colorpicker','colorpickeralpha','color-alpha','color-alpha-picker'],true)) return 'color';
        if (preg_match(self::DIMENSION,$base) &&
            in_array($type,['dimension','dimension-field','spacing','text','textfield'],true)) return 'dimension';
        if (in_array($base,self::NUMBERS,true) && in_array($type,['range','slider','number','numeric'],true) &&
            isset($d['constraints']['min'],$d['constraints']['max'])) return 'number';
        if (in_array($base,self::CHOICES,true) && !empty($d['choices']) &&
            in_array($type,['select','radio','radio-buttonset','radio_button_set','buttonset','selectgroup','switch'],true)) return 'choice';
        return null;
    }

    private function valid(string $name,string $value,array $control): bool {
        $d = $control['schema'];
        if ($value === '' || strlen($value)>160 || preg_match('/[\x00-\x1F\x7F]/',$value)) return false;
        switch ($control['kind']) {
            case 'color': return SchemaProjection::color($value);
            case 'fraction': return in_array($value,self::WIDTHS,true);
            case 'dimension':
                if (!SchemaProjection::dimension($value)) return false;
                if ($value[0] === '-' && !preg_match('/^(?:margin_|item_margin_|letter_spacing)/',$name)) return false;
                if (in_array($value,['auto','none','normal','inherit'],true)) {
                    return in_array($value,$d['keywords'] ?? [],true);
                }
                if (!empty($d['units']) && !preg_match('/^-?0+(?:\.0+)?$/D',$value)) {
                    return preg_match('/[a-z%]+$/D',$value,$m) && in_array($m[0],$d['units'],true);
                }
                return true;
            case 'choice': return in_array($value,array_column($d['choices'],'value'),true);
            case 'number':
                if (!preg_match('/^-?[0-9]{1,8}(?:\.[0-9]{1,6})?$/D',$value)) return false;
                $v = (float)$value;
                $b = $d['constraints'];
                if ($v<(float)$b['min'] || $v>(float)$b['max']) return false;
                if (isset($b['step']) && (float)$b['step']>0) {
                    $n = ($v-(float)$b['min'])/(float)$b['step'];
                    if (abs($n-round($n))>0.00001) return false;
                }
                return true;
        }
        return false;
    }

    /** Keep binding inspection separate from edit eligibility. */
    private function target(int $offset): array {
        if (!$this->doc->is_editable() || !isset($this->offsets[$offset])) throw new RuntimeException('Ambiguous source or invalid element offset.');
        $i = $this->offsets[$offset];
        $t = $this->tokens[$i];
        if (!($t['targetable'] ?? false)) throw new RuntimeException('Unregistered element or protected ancestor.');
        $widths = true;
        $column = in_array($t['tag'],['fusion_builder_column','fusion_builder_column_inner'],true);
        for ($cur=$i; $cur!==null; $cur=$this->tokens[$cur]['parent']) {
            $raw = $this->tokens[$cur]['attribute_source'];
            if ($column && $this->tokens[$cur]['tag'] === 'fusion_builder_container') {
                $span = $this->doc->attribute_spans($this->tokens[$cur]['start'])['type'] ?? null;
                $widths = $widths && $span !== null && substr($this->source,$span['start'],$span['end']-$span['start']) === 'flex';
            }
            if (LosslessDocument::protected_context($raw,$cur === $i)) {
                throw new RuntimeException('Shared or dynamic context is protected.');
            }
        }
        $attrs = [];
        foreach ($this->doc->attribute_spans($offset) as $name=>$span) {
            $attrs[$name] = substr($this->source,$span['start'],$span['end']-$span['start']);
        }
        $binding = DynamicBindings::describe($attrs);
        $body = '';
        if ($t['kind'] === 'open' && !str_starts_with($t['tag'],'fusion_builder_')) {
            $body = substr($this->source,$t['end'],$this->tokens[$t['pair']]['start']-$t['end']);
        }
        if (strpbrk($body,'{}') !== false) throw new RuntimeException('Inline expressions are protected.');
        $parent = $t['parent'] === null ? null : $this->tokens[$t['parent']]['tag'];
        $canBind = in_array($parent,[null,'fusion_builder_column','fusion_builder_column_inner'],true) &&
            isset($this->bindings[$t['tag']]) && $binding === null && $body !== '' && DynamicBindings::canBindPostTitle($t['tag'],$attrs,$body);
        return [$t['tag'],$attrs,$binding,$canBind,$widths];
    }

    public function inspect(int $offset): array {
        [$tag,$attrs,$binding,$canBind,$widths] = $this->target($offset);
        $fields = $controls = [];
        foreach ($binding === null ? $this->fields[$tag] : [] as $name=>$control) {
            if (!$widths && $control['kind'] === 'fraction') continue;
            $old = $attrs[$name] ?? null;
            if ($old !== null && $old !== '' && !$this->valid($name,$old,$control)) continue;
            $d = $control['schema'];
            if ($old !== null) $fields[] = ['id'=>$name,'value'=>$old,'schema'=>$d];
            $row = ['id'=>$name,'op'=>$old === null ? 'add' : 'replace','kind'=>$control['kind'],
                'native_field'=>$control['native_field'],'conditional'=>!empty($d['conditional_metadata_present'])];
            if ($control['kind'] === 'fraction') $row['values'] = self::WIDTHS;
            if ($control['kind'] === 'choice') $row['values'] = array_column($d['choices'],'value');
            if ($control['kind'] === 'number') $row['constraints'] = $d['constraints'];
            $controls[] = $row;
        }
        if ($canBind) $controls[] = ['id'=>'element_content','op'=>'bind','kind'=>'dynamic','values'=>['post_title']];
        return ['source_hash'=>$this->doc->hash(),'element'=>$tag,'offset'=>$offset,'attributes'=>$fields,
            'controls'=>$controls,'binding'=>$binding,'persisted'=>false];
    }

    public function preview(string $hash,array $edits): array {
        if (!array_is_list($edits) || $edits===[] || count($edits)>20) throw new InvalidArgumentException('Supply 1–20 attribute edits.');
        $changes = $patches = $targets = [];
        foreach ($edits as $e) {
            if (!is_array($e) || !is_int($e['offset'] ?? null) || !is_string($e['attribute'] ?? null) ||
                !is_string($e['value'] ?? null) || array_diff(array_keys($e),['op','offset','attribute','value'])) {
                throw new InvalidArgumentException('Invalid attribute edit.');
            }
            $offset = $e['offset'];
            $op = array_key_exists('op',$e) ? $e['op'] : 'replace';
            $name = $e['attribute'];
            $targets[$offset] ??= $this->target($offset);
            [$tag,$attrs,$binding,$canBind,$widths] = $targets[$offset];
            if ($binding !== null) throw new RuntimeException('Existing dynamic bindings are protected.');
            $old = $attrs[$name] ?? null;
            if ($op === 'bind') {
                if (!$canBind || $name !== 'element_content' || $e['value'] !== 'post_title') {
                    throw new RuntimeException('Unsupported dynamic binding.');
                }
                $patches[] = ['offset'=>$offset,'op'=>'add','attribute'=>'dynamic_params','value'=>DynamicBindings::encodePostTitle()];
            } else {
                $control = $this->fields[$tag][$name] ?? null;
                if ($control === null || (!$widths && $control['kind'] === 'fraction') || !$this->valid($name,$e['value'],$control)) {
                    throw new RuntimeException('Attribute or value outside the native preview policy.');
                }
                if ($old !== null && $old !== '' && !$this->valid($name,$old,$control)) {
                    throw new RuntimeException('Existing attribute encoding or value is unsupported.');
                }
                $patches[] = $e;
            }
            $changes[] = ['op'=>$op,'offset'=>$offset,'element'=>$tag,'attribute'=>$name,'before'=>$old,'after'=>$e['value']];
        }
        $result = $this->doc->preview_attributes($hash,$patches,true);
        return ['before_hash'=>$hash,'after_hash'=>hash('sha256',$result),'changes'=>$changes,'source'=>$result,'persisted'=>false];
    }
}
