<?php
declare(strict_types=1);
use AvadaMcp\Avada\AttributeEditor;
function check(bool $ok,string $msg):void{if(!$ok){throw new RuntimeException($msg);}}
function rejected(callable $f,string $msg):void{try{$f();}catch(RuntimeException|InvalidArgumentException $e){return;}throw new RuntimeException($msg);}
require __DIR__.'/../src/Foundation/SchemaProjection.php';
require __DIR__.'/../src/Avada/LosslessDocument.php';
require __DIR__.'/../src/Avada/DynamicBindings.php';
require __DIR__.'/../src/Avada/RichText.php';
require __DIR__.'/../src/Avada/AttributeEditor.php';
$fields=static fn($items)=>['fields'=>$items];
$f=static fn($id,$details)=>['id'=>$id,'details'=>$details];
$schema=[
    'fusion_builder_container'=>$fields([$f('padding_top',['type'=>'textfield']),$f('padding_top_small',['type'=>'textfield','responsive'=>true]),$f('background_color',['type'=>'colorpicker'])]),
    'fusion_builder_row'=>$fields([]),
    'fusion_builder_column'=>$fields([$f('width',['type'=>'dimension'])]),
    'fusion_button'=>$fields([$f('size',['type'=>'select','choices'=>[['value'=>'small'],['value'=>'large']]]),$f('color',['type'=>'colorpicker']),$f('link',['type'=>'textfield'])]),
];
$source='[fusion_builder_container padding_top="20px" padding_top_small="10px" background_color="#fff"][fusion_builder_row][fusion_builder_column width="50%"][fusion_button size="small" color="#123456" link="/contact"]Click[/fusion_button][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
$e=new AttributeEditor($source,$schema);
$inspect=$e->inspect(0);
check(count($inspect['attributes'])===3,'Container/responsive attributes not discovered.');
$button=strpos($source,'[fusion_button');$column=strpos($source,'[fusion_builder_column');$hash=$inspect['source_hash'];
$r=$e->preview($hash,[['offset'=>0,'attribute'=>'padding_top_small','value'=>'15px'],['offset'=>$column,'attribute'=>'width','value'=>'100%'],['offset'=>$button,'attribute'=>'size','value'=>'large']]);
check($r['source']===str_replace(['padding_top_small="10px"','width="50%"','size="small"'],['padding_top_small="15px"','width="100%"','size="large"'],$source)&&!$r['persisted'],'Unrelated bytes changed.');
check(count($e->inspect($button)['attributes'])===2,'Non-design link exposed.');
foreach([
    ['offset'=>$button,'attribute'=>'link','value'=>'/new'],
    ['offset'=>$button,'attribute'=>'size','value'=>'huge'],
    ['offset'=>$button,'attribute'=>'color','value'=>'url(bad)'],
    ['offset'=>0,'attribute'=>'padding_top_small','value'=>'10px;display:none'],
    ['offset'=>0,'attribute'=>'padding_left','value'=>'10px'],
] as $bad){rejected(fn()=>$e->preview($hash,[$bad]),'Unapproved preview accepted.');}
$global=str_replace('[fusion_builder_container ','[fusion_builder_container fusion_global="2" ',$source);
$g=new AttributeEditor($global,$schema);
rejected(fn()=>$g->inspect(strpos($global,'[fusion_button')),'Global ancestry accepted.');
$unknown='[third-party]'.$source.'[/third-party]';$u=new AttributeEditor($unknown,$schema);
rejected(fn()=>$u->inspect(strpos($unknown,'[fusion_button')),'Unknown ancestry accepted.');
rejected(fn()=>$e->preview(str_repeat('0',64),[['offset'=>0,'attribute'=>'padding_top','value'=>'30px']]),'Stale source accepted.');

$edit = static fn(int $at,string $name,string $value,string $op='add'): array =>
    ['offset'=>$at,'attribute'=>$name,'value'=>$value,'op'=>$op];
$controls = static fn(AttributeEditor $editor,int $at=0): array => array_column($editor->inspect($at)['controls'],null,'id');

// Derive responsive controls only from a responsive native field and a stored key.
// The explicit, unsupported padding_bottom_small shadows the derived component.
$layout = [
    'stored_attribute_hints'=>['type_medium','type_small','type_large','padding_top_small','padding_bottom_small','text_color_small'],
    'fields'=>[
        $f('type',['type'=>'column_width','responsive'=>true]),
        $f('padding',['type'=>'dimension','component_fields'=>['padding_top','padding_bottom'],
            'responsive'=>true,'conditional_metadata_present'=>true]),
        $f('padding_bottom_small',['type'=>'textarea']),
        $f('text_color',['type'=>'colorpicker']),
        $f('margin_left',['type'=>'textfield']),
        $f('letter_spacing',['type'=>'textfield']),
        $f('width',['type'=>'dimension','editor_expansion_required'=>true]),
        $f('height',['type'=>'dimension-field','component_fields'=>['height']]),
        $f('justify_content',['type'=>'select','choices'=>[['value'=>''],['value'=>'center'],['value'=>'flex-start']]]),
        $f('align',['type'=>'select','choices'=>[]]),
        $f('size',['type'=>'range','constraints'=>['min'=>1]]),
    ],
];
foreach (['fusion_builder_column','fusion_builder_column_inner'] as $tag) {
    $raw = "✅\r\n[".$tag." type=\"1_2\" future='unchanged' type_medium=1_3 padding_top=''  \t]Body[/".$tag."]\n";
    $at = strpos($raw,'[');
    $editor = new AttributeEditor($raw,[$tag=>$layout]);
    $hash = hash('sha256',$raw);
    $c = $controls($editor,$at);
    check($c['type_medium']['kind']==='fraction' && $c['type_medium']['op']==='replace'
        && $c['type_small']['op']==='add' && $c['type_small']['values']===['1_1','1_2','1_3','1_4'],
        'Responsive column width controls are incorrect.');
    check($c['padding_top']['op']==='replace' && $c['padding_top_small']['native_field']==='padding'
        && $c['padding_top_small']['conditional'] && $c['justify_content']['values']===['center','flex-start'],
        'Compound field, blank value or native choice projection failed.');
    foreach (['type','type_large','padding','padding_top_medium','padding_bottom_small','text_color_small',
              'width','height','align','size','future'] as $missing) {
        check(!isset($c[$missing]),'Unexpected control for '.$missing);
    }
    $edits = [
        $edit($at,'padding_top_small','1.5rem'), $edit($at,'type_medium','1_4','replace'),
        $edit($at,'type_small','1_1'), $edit($at,'padding_top','8px','replace'),
        $edit($at,'margin_left','-0.75em'), $edit($at,'letter_spacing','-1px'),
        $edit($at,'justify_content','flex-start'), $edit($at,'text_color','var(--awb-color2)'),
    ];
    $preview = $editor->preview($hash,$edits);
    $want = "✅\r\n[".$tag." type=\"1_2\" future='unchanged' type_medium=1_4 padding_top='8px'"
        .' padding_top_small="1.5rem" type_small="1_1" margin_left="-0.75em" letter_spacing="-1px"'
        .' justify_content="flex-start" text_color="var(--awb-color2)"'."  \t]Body[/".$tag."]\n";
    check($preview['source']===$want && $preview['before_hash']===$hash && $preview['after_hash']===hash('sha256',$want)
        && !$preview['persisted'] && $controls($editor,$at)===$c,'Preview changed unrelated bytes or mutated its input.');
    check(array_column($preview['changes'],'before')===[null,'1_3',null,'',null,null,null,null]
        && array_column($preview['changes'],'op')===array_column($edits,'op'),'Absent, blank and replace states conflated.');
    foreach ([
        $edit($at,'type','1_1','replace'), $edit($at,'type_small','2_3'), $edit($at,'type_small','50%'),
        $edit($at,'type_small','1/2'), $edit($at,'type_small','1_5'), $edit($at,'type_small','1_1','replace'),
        $edit($at,'padding_top','4px'), $edit($at,'padding_bottom_small','1px'), $edit($at,'padding_top_medium','3px'),
        $edit($at,'padding_top_small','-5px'), $edit($at,'padding_bottom','auto'), $edit($at,'padding_bottom','+2px'),
        $edit($at,'margin_left','-3px;display:none'), $edit($at,'letter_spacing','normal'),
        $edit($at,'text_color_small','#abc'), $edit($at,'text_color','rgba(1,2,3,2)'),
        $edit($at,'justify_content','right'), $edit($at,'justify_content',''), $edit($at,'size','2'),
        $edit($at,'width','10px'), $edit($at,'text_color','#fff','upsert'), $edits[0]+['force'=>true],
    ] as $invalid) {
        rejected(fn()=>$editor->preview($hash,[$invalid]),'Unsupported control, operation or value accepted for '.$invalid['attribute']);
    }
    rejected(fn()=>$editor->preview($hash,[$edits[0],$edits[0]]),'Duplicate add accepted.');
    rejected(fn()=>$editor->preview($hash,[$edits[1],$edits[1]]),'Duplicate replace accepted.');
}

// A legacy generic choice must never become a desktop layout change or
// override the reviewed width fractions published by a native column field.
$generic = ['type'=>'select','choices'=>[['value'=>'1_2'],['value'=>'1_1'],['value'=>'2_3']]];
foreach (['fusion_builder_column','fusion_builder_column_inner'] as $tag) {
    $raw = '['.$tag.' type="1_2"]Body[/'.$tag.']';
    $legacy = $fields([$f('type',$generic),$f('type_small',$generic)]);
    $editor = new AttributeEditor($raw,[$tag=>$legacy]);
    $hash = hash('sha256',$raw);
    check($controls($editor)===[],'Generic column choices exposed a layout change.');
    rejected(fn()=>$editor->preview($hash,[$edit(0,'type','1_1','replace')]),'Desktop layout change via generic choice accepted.');
    rejected(fn()=>$editor->preview($hash,[$edit(0,'type_small','2_3')]),'Unreviewed legacy width accepted.');
    $explicit = $layout;
    $explicit['fields'][] = $f('type_small',$generic);
    $editor = new AttributeEditor($raw,[$tag=>$explicit]);
    check(!isset($controls($editor)['type_small']) && isset($controls($editor)['type_medium']),
        'Explicit unsupported width did not block just the conflicting derived control.');
    $raw = '['.$tag.' type_medium="2_3"]Body[/'.$tag.']';
    $editor = new AttributeEditor($raw,[$tag=>$layout]);
    check(!isset($controls($editor)['type_medium']),'Unsupported original fraction exposed for replacement.');
    rejected(fn()=>$editor->preview(hash('sha256',$raw),[$edit(0,'type_medium','1_2','replace')]),
        'Unsupported existing width was overwritten.');

    foreach ([' type="flex"',' type="legacy"',''] as $container) {
        $raw = '[fusion_builder_container'.$container.'][fusion_builder_row]['.$tag.' type="1_2"]Body[/'.$tag.'][/fusion_builder_row][/fusion_builder_container]';
        $at = strpos($raw,'['.$tag.' ');
        $editor = new AttributeEditor($raw,[$tag=>$layout,'fusion_builder_container'=>$fields([]),'fusion_builder_row'=>$fields([])]);
        $c = $controls($editor,$at);
        $change = $edit($at,'type_small','1_1');
        if ($container===' type="flex"') {
            check(isset($c['type_small']) && $editor->preview(hash('sha256',$raw),[$change])['source']
                === str_replace('type="1_2"','type="1_2" type_small="1_1"',$raw),'Flex layout failed responsive width preview.');
        } else {
            check(!isset($c['type_small']) && isset($c['padding_top']),'Legacy container enabled fractions or disabled unrelated styling.');
            rejected(fn()=>$editor->preview(hash('sha256',$raw),[$change]),'Legacy container accepted a responsive width.');
        }
    }
}

// Restrict ambiguous "type" fields by tag and heading sizes by native level.
foreach (['fusion_button'=>'flat','fusion_alert'=>'success'] as $tag=>$choice) {
    $raw = '['.$tag.']Body[/'.$tag.']';
    $editor = new AttributeEditor($raw,[$tag=>$fields([$f('type',['type'=>'select','choices'=>[['value'=>$choice],['value'=>'other']]])])]);
    check($controls($editor)['type']['values']===[$choice],'Unreviewed tag-specific type choice exposed.');
    check($editor->preview(hash('sha256',$raw),[$edit(0,'type',$choice)])['source']
        === '['.$tag.' type="'.$choice.'"]Body[/'.$tag.']','Approved tag-specific type choice was lost.');
}
$raw = '[fusion_title]Heading[/fusion_title]';
$titleFields = $fields([
    $f('type',['type'=>'select','choices'=>[['value'=>'dynamic']]]),
    $f('size',['type'=>'select','choices'=>[['value'=>'2'],['value'=>'6'],['value'=>'7'],['value'=>'span']]]),
    $f('size_small',['type'=>'select','choices'=>[['value'=>'2'],['value'=>'span']]]),
    $f('size_medium',['type'=>'number','constraints'=>['min'=>1,'max'=>9]]),
]);
$editor = new AttributeEditor($raw,['fusion_title'=>$titleFields]);
$hash = hash('sha256',$raw);
$c = $controls($editor);
check(!isset($c['type']) && !isset($c['size_medium']) && $c['size']['values']===['2','6']
    && $c['size_small']['values']===['2'],'Non-heading title choices were advertised.');
check($editor->preview($hash,[$edit(0,'size','6')])['source']==='[fusion_title size="6"]Heading[/fusion_title]',
    'Approved heading level rejected.');
foreach ([$edit(0,'size','7'),$edit(0,'size','span'),$edit(0,'size','4'),$edit(0,'type','dynamic'),
          $edit(0,'size_small','span'),$edit(0,'size_medium','7')] as $bad) {
    rejected(fn()=>$editor->preview($hash,[$bad]),'Unsupported title choice accepted.');
}

// Actual control kinds on additional native tags, including nonzero step origin.
$styles = [
    'fusion_table'=>$fields([
        $f('cell_padding',['type'=>'dimension','component_fields'=>['cell_padding_left','cell_padding_right'],'units'=>['px']]),
        $f('border_radius',['type'=>'dimension','component_fields'=>['border_radius_top_left']]),
        $f('cell_bg_color',['type'=>'colorpickeralpha']),
        $f('width',['type'=>'dimension','units'=>['%'],'keywords'=>['auto']]),
    ]),
    'fusion_fontawesome'=>$fields([$f('icon_size',['type'=>'slider','constraints'=>['min'=>1,'max'=>4,'step'=>0.5]])]),
];
$raw = '[fusion_table]A[/fusion_table] [fusion_fontawesome icon_size="1.5" /]';
$at = strpos($raw,'[fusion_fontawesome');
$editor = new AttributeEditor($raw,$styles);
$hash = hash('sha256',$raw);
check($controls($editor,$at)['icon_size']['constraints']===['min'=>1,'max'=>4,'step'=>0.5],'Slider constraints lost.');
$preview = $editor->preview($hash,[
    $edit(0,'cell_padding_left','2px'),$edit($at,'icon_size','2.5','replace'),
    $edit(0,'border_radius_top_left','5%'),$edit(0,'cell_bg_color','rgba(1, 2, 3, .5)'),
]);
check($preview['source']==='[fusion_table cell_padding_left="2px" border_radius_top_left="5%" cell_bg_color="rgba(1, 2, 3, .5)"]A[/fusion_table] [fusion_fontawesome icon_size="2.5" /]',
    'Interleaved compound and numeric preview changed source order or slash.');
foreach (['0.5','4.5','1.25','-1','+2','2px','1e0','2.0 ',"2\n"] as $bad) {
    rejected(fn()=>$editor->preview($hash,[$edit($at,'icon_size',$bad,'replace')]),'Out-of-policy slider value accepted.');
}
foreach (['cell_padding_right','border_radius_top_left'] as $name) {
    rejected(fn()=>$editor->preview($hash,[$edit(0,$name,'-1px')]),'Negative size accepted.');
}
check($editor->preview($hash,[$edit(0,'cell_padding_right','0'),$edit(0,'width','auto')])['source']
    === str_replace('[fusion_table]','[fusion_table cell_padding_right="0" width="auto"]',$raw),
    'Unitless zero or explicit native keyword rejected.');
foreach ([$edit(0,'cell_padding_right','0em'),$edit(0,'cell_padding_right','2em'),$edit(0,'cell_padding_left','5'),$edit(0,'width','10px'),
          $edit(0,'width','inherit')] as $bad) {
    rejected(fn()=>$editor->preview($hash,[$bad]),'Disallowed unit or dimension keyword accepted.');
}

// A binding is an explicit operation on a supported editor field. Callers
// never supply base64, JSON, template identifiers or custom field arguments.
$details = ['type'=>'tinymce','dynamic_data_supported'=>true,'post_title_binding_supported'=>true];
$bindable = $fields([
    $f('element_content',$details),$f('text_color',['type'=>'colorpicker']),
    $f('size',['type'=>'select','choices'=>[['value'=>'2'],['value'=>'3']]]),
]);
$schemas = ['fusion_title'=>$bindable,'fusion_text'=>$bindable,'fusion_builder_container'=>$fields([])];
$encoded = base64_encode('{"element_content":{"data":"post_title","include_context":"no"}}');
$bind = $edit(0,'element_content','post_title','bind');
foreach (['fusion_title','fusion_text'] as $tag) {
    $raw = '['.$tag." class='static'  ]Café[/".$tag.'][fusion_text]Other[/fusion_text]';
    $editor = new AttributeEditor($raw,$schemas);
    $hash = hash('sha256',$raw);
    $control = $controls($editor)['element_content'];
    check($control['op']==='bind' && $control['values']===['post_title'],'Post-title binding not uniquely offered.');
    $style = $edit(0,'text_color','#fff');
    $preview = $editor->preview($hash,[$bind,$edit(strrpos($raw,'[fusion_text]'),'text_color','#fff')]);
    $want = '['.$tag." class='static'".' dynamic_params="'.$encoded.'"  ]Café[/'.$tag.'][fusion_text text_color="#fff"]Other[/fusion_text]';
    check($preview['source']===$want && $preview['changes'][0]['after']==='post_title'
        && !str_contains(json_encode($preview['changes']),$encoded),'Binding changed fallback or exposed payload in change log.');
    foreach ([
        [$style,$bind],[$bind,$style],[$bind,$bind],[$bind+['field'=>'extra']],
        [$edit(0,'element_content','acf_text','bind')],[$edit(0,'text_color','post_title','bind')],
        [$edit(0,'dynamic_params',$encoded)],[$edit(0,'element_content','post_title')],
    ] as $bad) {
        rejected(fn()=>$editor->preview($hash,$bad),'Unsupported binding or conflicting operation accepted.');
    }
}
foreach ([
    ['dynamic_data_supported'=>false], ['post_title_binding_supported'=>false],
    ['type'=>'textfield'], ['editor_expansion_required'=>true],
] as $override) {
    $raw = '[fusion_text]Fallback[/fusion_text]';
    $editor = new AttributeEditor($raw,['fusion_text'=>$fields([$f('element_content',$override+$details)])]);
    check(!isset($controls($editor)['element_content']),'Unsupported schema advertised binding.');
    rejected(fn()=>$editor->preview(hash('sha256',$raw),[$bind]),'Unsupported schema permitted binding.');
}
foreach ([
    '[fusion_title title_link="yes"]Heading[/fusion_title]', '[fusion_text]  [/fusion_text]',
    '[fusion_text]<p>Markup</p>[/fusion_text]', '[fusion_text]Nested[fusion_title]Heading[/fusion_title][/fusion_text]',
    '[fusion_text /]', '[fusion_title unknown="field"]Heading[/fusion_title]',
] as $raw) {
    $editor = new AttributeEditor($raw,$schemas);
    check(!isset($controls($editor)['element_content']),'Unsafe binding target offered.');
    rejected(fn()=>$editor->preview(hash('sha256',$raw),[$bind]),'Binding accepted on protected fallback or unsupported attribute.');
}
$raw = '[fusion_text][fusion_title]Heading[/fusion_title][/fusion_text]';
$at = strpos($raw,'[fusion_title]');
$editor = new AttributeEditor($raw,$schemas);
check(!isset($controls($editor,$at)['element_content']),'Nested leaf offered a dynamic binding.');
rejected(fn()=>$editor->preview(hash('sha256',$raw),[$edit($at,'element_content','post_title','bind')]),
    'Nested leaf outside a column accepted a binding.');

// Inspection reveals fixed labels only. Unknown, malformed and recognized
// bindings all disable additions, replacements and rebinding.
$acf = base64_encode('{"element_content":{"data":"acf_text","field":"private_fixture_field"}}');
$unknown = base64_encode('{"element_content":{"data":"private_fixture_source"}}');
foreach ([
    ['dynamic_params',$encoded,'recognized','post_title','element_content'],
    ['DYNAMIC_PARAMS',$acf,'recognized','acf_text','element_content'],
    ['dynamic_params',$unknown,'unsupported','other','element_content'],
    ['dynamic_params','invalid!','invalid','other','other'],
    ['dynamic_data','private_fixture_field','unsupported','other','other'],
] as [$name,$value,$status,$origin,$target]) {
    $raw = '[fusion_title size="2" '.$name.'="'.$value.'"]private_fixture_body[/fusion_title]';
    $editor = new AttributeEditor($raw,$schemas);
    $inspection = $editor->inspect(0);
    $serialized = json_encode($inspection,JSON_THROW_ON_ERROR);
    check($inspection['binding']===['status'=>$status,'source'=>$origin,'target'=>$target]
        && $inspection['controls']===[] && $inspection['attributes']===[]
        && !str_contains($serialized,$value) && !str_contains($serialized,'private_fixture'),
        'Protected binding exposed arguments, raw content or editing controls.');
    foreach ([$bind,$edit(0,'size','3','replace'),$edit(0,'text_color','#fff')] as $bad) {
        rejected(fn()=>$editor->preview(hash('sha256',$raw),[$bad]),'Bound element accepted an edit.');
    }
}
foreach (['dynamic_params="old"','dynamic_data = "old"','library_id=2','template_id=2','element_id=2',
          "id=x\u{00A0}fusion_global=1","id=x\u{200B}dynamic_params=old"] as $ancestor) {
    $raw = '[fusion_builder_container '.$ancestor.'][fusion_title]Heading[/fusion_title][/fusion_builder_container]';
    $at = strpos($raw,'[fusion_title]');
    $editor = new AttributeEditor($raw,$schemas);
    rejected(fn()=>$editor->inspect($at),'Protected ancestor advertised editable descendants.');
    rejected(fn()=>$editor->preview(hash('sha256',$raw),[$edit($at,'element_content','post_title','bind')]),
        'Binding under protected ancestor accepted.');
}
foreach (['[fusion_title size="2" SIZE="3"]Heading[/fusion_title]', '[fusion_title]{{post_title}}[/fusion_title]'] as $raw) {
    $editor = new AttributeEditor($raw,$schemas);
    rejected(fn()=>$editor->inspect(0),'Ambiguous or dynamic target exposed.');
    rejected(fn()=>$editor->preview(hash('sha256',$raw),[$edit(0,'text_color','#abc')]),'Unsafe target permitted styling.');
}

// A grouped typography widget stores four independent attributes. No arbitrary
// font, responsive suffix or compound widget value may reach the document.
$parts = ['font_size','line_height','letter_spacing','text_transform'];
$group = ['type'=>'typography','component_fields'=>$parts,'projection_source'=>'reviewed_main_typography'];
$typography = ['stored_attribute_hints'=>array_merge($parts,['font_size_small']),'fields'=>[
    $f('main_typography',$group), $f('text_color',['type'=>'colorpicker']),
]];
foreach (['fusion_title'=>' title_type="text" size="2"','fusion_text'=>' class="intro"','fusion_button'=>' link="#details"'] as $tag=>$extra) {
    $body = $tag==='fusion_text' ? '<p>Readable <strong>text</strong></p>' : 'Café';
    $raw = '['.$tag.$extra." font_size='16px' line_height=\"\"  ]".$body.'[/'.$tag.']';
    $editor = new AttributeEditor($raw,[$tag=>$typography]);
    $c = $controls($editor);
    check($c['font_size']['native_field']==='main_typography' && $c['font_size']['op']==='replace'
        && $c['font_size']['units']===['px'] && $c['font_size']['constraints']===['min'=>6,'max'=>256]
        && $c['line_height']['units']===[] && $c['line_height']['op']==='replace'
        && $c['letter_spacing']['op']==='add' && $c['text_transform']['values']===['none','uppercase','lowercase','capitalize']
        && !isset($c['font_size_small']) && !isset($c['main_typography']),'Incorrect typography controls for '.$tag);
    $preview = $editor->preview(hash('sha256',$raw),[
        $edit(0,'font_size','32px','replace'),$edit(0,'line_height','1.4','replace'),
        $edit(0,'letter_spacing','-0.5px'),$edit(0,'text_transform','uppercase'),
    ]);
    check(!$preview['persisted'] && $preview['source']==='['.$tag.$extra." font_size='32px' line_height=\"1.4\"".
        ' letter_spacing="-0.5px" text_transform="uppercase"  ]'.$body.'[/'.$tag.']','Typography changed surrounding bytes.');
}
$raw = '[fusion_text]Body[/fusion_text]';
$hash = hash('sha256',$raw);
$editor = new AttributeEditor($raw,['fusion_text'=>$typography]);
foreach (['font_size'=>['6px','256px','12.125px'],'line_height'=>['0.5','4'],'letter_spacing'=>['-10px','0px','25px'],
    'text_transform'=>['none','lowercase','capitalize']] as $name=>$values) {
    foreach ($values as $value) {
        check($editor->preview($hash,[$edit(0,$name,$value)])['source']==='[fusion_text '.$name.'="'.$value.'"]Body[/fusion_text]',
            'Typography boundary refused.');
    }
}
foreach (['font_size'=>['','5.99px','257px','14','2em','1rem','1e1px','12.0001px','var(--awb-color1)'],
    'line_height'=>['1.4px','0.499','4.1','normal','+1.5'],'letter_spacing'=>['-11px','25.1px','5%','0','1px;display:none'],
    'text_transform'=>['UPPERCASE','default','inherit'],'font_size_small'=>['18px'],'main_typography'=>['body'],
    'fusion_font_family_text_font'=>['Example']] as $name=>$values) {
    foreach ($values as $value) {
        rejected(fn()=>$editor->preview($hash,[$edit(0,$name,$value)]),'Unsupported typography edit accepted for '.$name);
    }
}
foreach (['fusion_title'=>['title_type="rotating"','size="p"'],'fusion_text'=>['font_size="var(--awb-typography1-font-size)"',
    'line_height="inherit"','main_typography="set"','font_size_small="12px"','fusion_font_family_text_font="private"']] as $tag=>$extras) {
    foreach ($extras as $extra) {
        $raw = '['.$tag.' '.$extra.']Body[/'.$tag.']';
        $editor = new AttributeEditor($raw,[$tag=>$typography]);
        check(array_keys($controls($editor))===['text_color'],'Unreviewed typography group affected unrelated controls.');
        rejected(fn()=>$editor->preview(hash('sha256',$raw),[$edit(0,'letter_spacing','1px')]),'Unreviewed typography peer accepted.');
    }
}
$raw = '[fusion_text]Body[/fusion_text]';
foreach ([
    ['stored_attribute_hints'=>['font_size']]+$typography,
    ['fields'=>[$f('font_size',['type'=>'textfield'])]]+$typography,
    ['fields'=>[$f('main_typography',['responsive'=>true]+$group)]]+$typography,
    ['fields'=>[$f('main_typography',['projection_source'=>'unknown']+$group)]]+$typography,
    ['fields'=>[$f('main_typography',$group),$f('font_size',['type'=>'textfield'])]]+$typography,
] as $unverified) {
    $editor = new AttributeEditor($raw,['fusion_text'=>$unverified]);
    check(!array_intersect($parts,array_keys($controls($editor))),'Unverified typography field advertised.');
    rejected(fn()=>$editor->preview($hash,[$edit(0,'font_size','20px')]),'Unverified typography preview accepted.');
}
// A Button preset overrides local sizing in the licensed renderer. Check both
// edit orders and existing values without mutating already conflicting pages.
$buttonStyle = $typography;
$buttonStyle['fields'][] = $f('size',['type'=>'select','choices'=>[['value'=>'small'],['value'=>'large']]]);
$custom = ['font_size'=>'20px','line_height'=>'1.5'];
$padding = [];
foreach (['top','right','bottom','left'] as $side) {
    $padding[] = 'padding_'.$side;
    foreach (['','_medium','_small'] as $state) {
        $key = 'padding_'.$side.$state;
        $buttonStyle['stored_attribute_hints'][] = $key;
        $custom[$key] = '0';
    }
}
$buttonStyle['fields'][] = $f('padding',['type'=>'dimension','component_fields'=>$padding,'responsive'=>true]);
$buttons = ['fusion_button'=>$buttonStyle];
$conflict = static function(string $raw,array $edits) use ($buttons): void {
    try {
        (new AttributeEditor($raw,$buttons))->preview(hash('sha256',$raw),$edits);
    } catch (RuntimeException $e) {
        check(str_contains($e->getMessage(),'Button size preset'),'Button conflict lacked guidance.');
        return;
    }
    throw new RuntimeException('Button preset and custom size were combined.');
};
$plain = '[fusion_button]Action[/fusion_button]';
$preset = '[fusion_button size="large"]Action[/fusion_button]';
$addSize = $edit(0,'size','large');
$c = $controls(new AttributeEditor($preset,$buttons));
check(isset($c['size'],$c['text_transform'],$c['letter_spacing']) && !array_intersect(array_keys($custom),array_keys($c)),
    'Button preset did not limit just the overridden controls.');
foreach ($custom as $name=>$value) {
    $addCustom = $edit(0,$name,$value);
    $conflict($plain,[$addSize,$addCustom]);
    $conflict($plain,[$addCustom,$addSize]);
    $conflict($preset,[$addCustom]);
    $raw = '[fusion_button '.$name.'="'.$value.'"]Action[/fusion_button]';
    $c = $controls(new AttributeEditor($raw,$buttons));
    check(!isset($c['size']) && isset($c[$name]),'Stored custom sizing still offered a preset.');
    $conflict($raw,[$addSize]);
}
$both = '[fusion_button size="large" font_size="20px"]Action[/fusion_button]';
$editor = new AttributeEditor($both,$buttons);
$c = $controls($editor);
check(!isset($c['size']) && !isset($c['font_size']),'Stored conflict exposed sizing controls.');
$conflict($both,[$edit(0,'size','small','replace')]);
$conflict($both,[$edit(0,'font_size','22px','replace')]);
check($editor->preview(hash('sha256',$both),[$edit(0,'letter_spacing','1px'),$edit(0,'text_transform','uppercase')])['source']
    === str_replace('20px"','20px" letter_spacing="1px" text_transform="uppercase"',$both),'Unrelated Button edits changed existing sizing.');
$raw = '[fusion_button size=""]A[/fusion_button][fusion_button padding_top=""]B[/fusion_button]';
$at = strrpos($raw,'[fusion_button');
$editor = new AttributeEditor($raw,$buttons);
check($editor->preview(hash('sha256',$raw),[$edit(0,'font_size','18px'),$edit($at,'size','small')])['source']
    === '[fusion_button size="" font_size="18px"]A[/fusion_button][fusion_button padding_top="" size="small"]B[/fusion_button]',
    'Empty values or a different Button caused a preset conflict.');
echo "Native design, responsive controls, typography and protected dynamic bindings passed.\n";
