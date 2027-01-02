<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

/**
 * Inspect native definitions, with reviewed lazy initialization for Builder 3.17.3.
 * Never impersonate an editor screen or manually dispatch vendor hooks.
 */
final class RegistryInspector {
    private const MAX_PAGE_SIZE = 100;
    private const REVIEWED_LAZY_VERSIONS = ['3.17.3'];
    private static bool $attempted = false;
    private static string $initialization = 'not_requested';

    public function list_elements(array $input = []): array {
        $this->ensure_native_registry();
        $registry = $this->element_registry();
        $rows = [];
        foreach ($registry as $name => $definition) {
            if (!$this->identifier($name) || !is_array($definition)) {
                continue;
            }
            $rows[] = [
                'id' => $name,
                'label' => $this->label($definition['name'] ?? $name),
                'param_count' => $this->parameter_count($definition),
                'render_shortcode_registered'=>function_exists('shortcode_exists')?shortcode_exists($name):null,
            ];
        }
        return $this->page($rows, $input, !empty($rows)) + ['registry_diagnostics'=>$this->diagnostics()];
    }

    public function element_schema(string $id) {
        if (!$this->identifier($id)) {
            return new \WP_Error('avada_mcp_element_unavailable', 'Invalid element identifier.');
        }
        $this->ensure_native_registry();
        $registry = $this->element_registry();
        if ($registry === []) {
            return new \WP_Error('avada_mcp_registry_uninitialized', 'Native Builder element definitions are unavailable in this request. Inspect registry_diagnostics via get-context or list-elements.');
        }
        if (!$this->identifier($id) || !isset($registry[$id]) || !is_array($registry[$id])) {
            return new \WP_Error('avada_mcp_element_unavailable', 'Element not found in the current runtime registry.');
        }

        $definition = $registry[$id];
        $fields = $this->parameters($definition,$id);
        $editor_hints=$this->editor_field_hints($id,$definition,$fields);
        $fields = $this->resolve_dependencies($fields,$editor_hints);
        return [
            'id' => $id,
            'label' => $this->label($definition['name'] ?? $id),
            'fields' => array_values($fields),
            'editor_generated_field_hints'=>$editor_hints,
            'metadata_only' => true,
            'schema_coverage' => 'partial_native_projection',
            'schema_context' => $this->schema_context(),
            'full_editor_processing_verified' => false,
            'parameter_definitions_available' => is_array($definition['params'] ?? null),
            'stored_attribute_hints' => $this->stored_attribute_hints($definition,$fields),
            'render_shortcode_registered'=>function_exists('shortcode_exists')?shortcode_exists($id):null,
            'accepts_children_hint' => in_array($id, ['fusion_builder_container','fusion_builder_row','fusion_builder_column','fusion_builder_row_inner','fusion_builder_column_inner'], true) || (($definition['multi'] ?? '') === 'multi_element_parent'),
        ];
    }

    /** Bounded batch; initialize once per request, no persistent cache. */
    public function element_schemas(array $ids) {
        if (!array_is_list($ids)||$ids===[]||count($ids)>8) {
            return new \WP_Error('avada_mcp_schema_batch_invalid','Supply 1–8 unique element IDs.');
        }
        $seen=[];
        foreach($ids as $id){
            if(!$this->identifier($id)||isset($seen[$id])){
                return new \WP_Error('avada_mcp_schema_batch_invalid','Supply 1–8 unique element IDs.');
            }
            $seen[$id]=true;
        }
        $this->ensure_native_registry();
        if($this->element_registry()===[]){
            return new \WP_Error('avada_mcp_registry_uninitialized','Native Builder element definitions are unavailable.');
        }
        $items=[];$bytes=0;$remaining=[];
        foreach($ids as $id){
            $value=$this->element_schema($id);
            $item=is_array($value)?['id'=>$id,'schema'=>$value]:['id'=>$id,'error'=>'element_unavailable'];
            $encoded=json_encode($item,JSON_INVALID_UTF8_SUBSTITUTE);
            if(!is_string($encoded)||strlen($encoded)>180000){
                $items[]=['id'=>$id,'error'=>'schema_exceeds_batch_budget'];continue;
            }
            if($bytes+strlen($encoded)>180000){$remaining[]=$id;continue;}
            $bytes+=strlen($encoded);$items[]=$item;
        }
        return ['items'=>$items,'remaining_ids'=>$remaining,'registry_diagnostics'=>$this->diagnostics(),'metadata_only'=>true];
    }

    /** Native rendering defaults and declared parameter/component IDs.
     * Identifiers only: values and editor callbacks are not exposed here.
     */
    private function stored_attribute_hints(array $definition,array $fields):array {
        $hints=[];
        $defaults=$definition['defaults']??null;
        if(is_array($defaults)&&count($defaults)<=1000){
            foreach(array_keys($defaults) as $name){
                if($this->identifier($name)&&!$this->sensitive($name)){$hints[$name]=true;}
            }
        }
        foreach($fields as $id=>$field){
            $hints[$id]=true;
            foreach($field['details']['component_fields']??[] as $component){$hints[$component]=true;}
        }
        $names=array_keys($hints);sort($names,SORT_STRING);
        return array_slice($names,0,500);
    }

    /**
     * Source-reviewed conditional metadata, not a fabricated live selector.
     * The Post Cards type selector is generated only in editor context.
     */
    private function editor_field_hints(string $id,array $definition,array $fields):array {
        if($id==='fusion_post_cards'&&defined('FUSION_BUILDER_VERSION')&&FUSION_BUILDER_VERSION==='3.17.3'&&
            !isset($fields['post_type'])&&is_array($definition['defaults']??null)&&array_key_exists('post_type',$definition['defaults'])){
            return ['post_type'=>['id'=>'post_type','type_hint'=>'select','availability'=>'editor_generated',
                'choices_available'=>false,'evaluation_supported'=>false]];
        }
        return [];
    }

    private function resolve_dependencies(array $fields,array $editor_hints=[]):array {
        $components=[];
        foreach($fields as $id=>$field){
            foreach($field['details']['component_fields']??[] as $component){
                $components[$component][]=$id;
            }
        }
        foreach($fields as &$field){
            if(!isset($field['details']['dependency_expression'])){continue;}
            $resolve=function(array $node) use (&$resolve,$fields,$components,$editor_hints):array {
                if(($node['kind']??null)==='group'){
                    $node['children']=array_map($resolve,$node['children']);
                }elseif(($node['kind']??null)==='rule'&&($node['reference']['scope']??null)==='field'){
                    $id=$node['reference']['field'];
                    if(isset($fields[$id])){$node['reference']['resolution']='local_field';}
                    elseif(count($components[$id]??[])===1){
                        $node['reference']['resolution']='composite_component';
                        $node['reference']['component_of']=$components[$id][0];
                    }elseif(isset($editor_hints[$id])){
                        $node['reference']['scope']='editor_generated_field';
                        $node['reference']['resolution']='requires_editor_context';
                    }else{$node['reference']['resolution']='unresolved_in_rest_projection';}
                }
                return $node;
            };
            $expression=$resolve($field['details']['dependency_expression']);
            $field['details']['dependency_expression']=$expression;
            // Structural projection and context resolution are distinct.
            $summary=['local'=>0,'composite'=>0,'context_required'=>0,'unresolved'=>0,'unknown'=>0];
            $walk=function(array $node) use (&$walk,&$summary):void {
                if(($node['kind']??null)==='group'){foreach($node['children'] as $child){$walk($child);}return;}
                if(($node['kind']??null)!=='rule'){$summary['unknown']++;return;}
                $ref=$node['reference'];
                if(($ref['resolution']??null)==='local_field'){$summary['local']++;}
                elseif(($ref['resolution']??null)==='composite_component'){$summary['composite']++;}
                elseif(in_array($ref['scope']??null,['ancestor_container','parent','editor_context','editor_generated_field'],true)){$summary['context_required']++;}
                else{$summary['unresolved']++;}
            };
            $walk($expression);
            $field['details']['dependency_reference_summary']=$summary;
            $field['details']['dependency_resolution_status']=$summary['unknown']>0||$summary['unresolved']>0?'incomplete':($summary['context_required']>0?'requires_editor_context':'local_references_resolved');
        }
        unset($field);return $fields;
    }

    public function list_global_options(array $input = []): array {
        if (strtolower(get_template()) !== 'avada' || !is_callable(['Avada_Options', 'get_option_fields'])) {
            return $this->page([], $input, false);
        }

        $fields = \Avada_Options::get_option_fields();
        $rows = [];
        if (is_array($fields)) {
            foreach ($fields as $id => $field) {
                if (!is_array($field)) {
                    continue;
                }
                $id = $field['id'] ?? $id;
                $row = $this->field($id, $field, isset($field['label']) ? 'label' : 'title');
                if ($row !== null) {
                    $rows[] = $row + ['details' => SchemaProjection::field($id, $field)];
                }
            }
        }

        return $this->page($rows, $input, is_array($fields) && !empty($fields));
    }

    /**
     * Bounded runtime evidence, not an initialization routine. WordPress
     * rendering shortcodes and Builder editor definitions are separate registries.
     * Never call arbitrary vendor methods or force editor/admin hooks here.
     */
    public function diagnostics(): array {
        $active = strtolower(get_template()) === 'avada';
        $map = function_exists('fusion_builder_map');
        $present = array_key_exists('all_fusion_builder_elements', $GLOBALS);
        $raw = $GLOBALS['all_fusion_builder_elements'] ?? null;
        $definitions = $this->element_registry();
        $shortcodes = [];
        if ($active && is_array($GLOBALS['shortcode_tags'] ?? null)) {
            foreach ($GLOBALS['shortcode_tags'] as $tag=>$callback) {
                if ($this->identifier($tag) && (str_starts_with($tag,'fusion_') || str_starts_with($tag,'awb_'))) {
                    $shortcodes[] = $tag;
                }
            }
        }
        sort($shortcodes,SORT_STRING);
        $reason = match(true) {
            !$active => 'classic_theme_inactive',
            in_array(self::$initialization,['native_helper_failed','incomplete_native_lifecycle'],true) => self::$initialization,
            !$map => 'builder_mapping_api_unavailable',
            !$present => 'registry_global_absent',
            !is_array($raw) => 'registry_global_not_array',
            $raw === [] => 'registry_global_empty',
            $definitions === [] => 'no_valid_definition_entries',
            default => 'ready',
        };
        $hooks = [];
        foreach (['plugins_loaded','after_setup_theme','init','wp_loaded','fusion_builder_before_init','fusion_builder_wp_loaded','rest_api_init'] as $name) {
            $hooks[$name] = [
                'fired'=>function_exists('did_action')?(int)did_action($name):null,
                'has_callbacks'=>function_exists('has_action')?(bool)has_action($name):null,
            ];
        }
        return [
            'ready'=>$reason==='ready',
            'reason'=>$reason,
            'registry_global_type'=>$present?get_debug_type($raw):'absent',
            'raw_entry_count'=>is_array($raw)?count($raw):null,
            'valid_definition_count'=>count($definitions),
            'rest_request'=>defined('REST_REQUEST')&&REST_REQUEST,
            'admin_request'=>function_exists('is_admin')?is_admin():null,
            'hooks'=>$hooks,
            'render_shortcode_count'=>count($shortcodes),
            'render_shortcodes_sample'=>array_slice($shortcodes,0,100),
            'render_shortcodes_truncated'=>count($shortcodes)>100,
            'render_shortcodes_are_editor_schemas'=>false,
            'initialization_forced'=>false,
            'native_helper_available'=>function_exists('awb_maybe_init_element_maps'),
            'native_helper_reviewed_for_version'=>defined('FUSION_BUILDER_VERSION')&&in_array(FUSION_BUILDER_VERSION,self::REVIEWED_LAZY_VERSIONS,true),
            'native_initialization_attempted'=>self::$attempted,
            'native_initialization_result'=>self::$initialization,
            'schema_context'=>$this->schema_context(),
            'full_editor_processing_verified'=>false,
        ];
    }

    /**
     * Builder >=3.15.6 documents a native late-consumer helper. Only the
     * installed 3.17.3 implementation has been reviewed for this alpha.
     * Do not run it at plugin boot, during authentication, or for context
     * diagnostics. No manual hook dispatch, fake pagenow, or persistent cache.
     */
    public function ensure_native_registry(): void {
        if ($this->element_registry() !== [] || self::$attempted) { return; }
        if (strtolower(get_template()) !== 'avada' || !function_exists('fusion_builder_map')) { return; }
        if (!is_user_logged_in() || !current_user_can('manage_options')) {
            self::$initialization='permission_denied'; return;
        }
        if (function_exists('ms_is_switched') && ms_is_switched()) {
            self::$initialization='switched_site_context'; return;
        }
        if (!function_exists('awb_maybe_init_element_maps')) {
            self::$initialization='native_helper_unavailable'; return;
        }
        if (!defined('FUSION_BUILDER_VERSION') || !in_array(FUSION_BUILDER_VERSION,self::REVIEWED_LAZY_VERSIONS,true)) {
            self::$initialization='builder_version_not_reviewed_for_lazy_init'; return;
        }
        if (!function_exists('did_action') || did_action('wp_loaded')<1) {
            self::$initialization='wordpress_lifecycle_not_ready'; return;
        }
        $raw=$GLOBALS['all_fusion_builder_elements']??null;
        if ($raw!==null && (!is_array($raw) || $raw!==[])) {
            self::$initialization='existing_registry_representation_unsupported'; return;
        }
        foreach (['fusion_builder_before_init','fusion_builder_wp_loaded'] as $phase) {
            if (did_action($phase)===0 && (!function_exists('has_action') || !has_action($phase))) {
                self::$initialization='native_mapping_callbacks_unavailable'; return;
            }
        }
        self::$attempted=true;
        self::$initialization='running';
        try {
            \awb_maybe_init_element_maps();
            if (did_action('fusion_builder_before_init')<1 || did_action('fusion_builder_wp_loaded')<1) {
                self::$initialization='incomplete_native_lifecycle'; return;
            }
            self::$initialization=$this->element_registry()!==[]?'native_helper_ready':'native_helper_returned_empty';
        } catch (\Throwable $e) {
            // Native/third-party mapping code can fail. Do not export the
            // exception, filesystem paths, raw definitions or partial state.
            self::$initialization='native_helper_failed';
        }
    }

    private function schema_context(): string {
        if (defined('REST_REQUEST') && REST_REQUEST) {
            // The vendor's per-parameter enrichment is editor-context gated.
            return 'rest_native_definition_projection';
        }
        return 'native_definition_projection';
    }

    private function element_registry(): array {
        // Read native state only. Failed/incomplete initialization must not
        // make partially built definitions eligible for previews.
        if (in_array(self::$initialization,['native_helper_failed','incomplete_native_lifecycle'],true)) { return []; }
        if (strtolower(get_template()) !== 'avada' || !function_exists('fusion_builder_map')) {
            return [];
        }
        $registry = $GLOBALS['all_fusion_builder_elements'] ?? [];
        if (!is_array($registry)) { return []; }
        $valid=[];
        foreach ($registry as $tag=>$definition) {
            if ($this->identifier($tag) && is_array($definition)) { $valid[$tag]=$definition; }
        }
        return $valid;
    }

    /** Count the same distinct, allowed IDs without projecting every field. */
    private function parameter_count(array $definition):int {
        $ids=[];
        $params=$definition['params']??null;
        if(!is_array($params)){return 0;}
        foreach($params as $param){
            if(!is_array($param)){continue;}
            $id=$param['param_name']??null;
            if($this->identifier($id)&&!$this->sensitive($id)){$ids[$id]=true;}
        }
        return count($ids);
    }

    /** The 3.17.3 grouped control stores four separate, non-responsive scalar attributes. */
    private function typography_components(string $element,array $definition,array $param): array {
        $fonts = ['fusion_title'=>'title_font','fusion_text'=>'text_font','fusion_button'=>'button_font'];
        if (!isset($fonts[$element]) || !defined('FUSION_BUILDER_VERSION') || FUSION_BUILDER_VERSION !== '3.17.3'
            || count($definition['params']) > 1000 || ($definition['shortcode'] ?? $element) !== $element
            || ($param['type'] ?? null) !== 'typography'
            || ($param['remove_from_atts'] ?? null) !== true || !is_array($param['choices'] ?? null)
            || ($param['choices']['font-family'] ?? null) !== $fonts[$element] || count($param['choices']) !== 5
            || !is_array($param['default'] ?? null) || !is_array($definition['defaults'] ?? null)
            || !is_array($definition['subparam_map'] ?? null) || !empty($param['responsive'])
            || !empty($param['dynamic_data']) || !empty($param['dynamic']) || !empty($param['states'])
            || isset($param['dependency']) || isset($param['dependencies']) || isset($param['required'])) return [];

        $components = ['font_size','line_height','letter_spacing','text_transform'];
        $groups = 0;
        foreach ($definition['params'] as $other) {
            if (!is_array($other)) continue;
            $id = $other['param_name'] ?? null;
            if (!is_string($id)) continue;
            if (strtolower($id) === 'main_typography' && ++$groups > 1) return [];
            if (preg_match('/^(?:font_size|line_height|letter_spacing|text_transform)(?:_|$)/iD',$id)) return [];
        }
        if ($groups !== 1) return [];
        foreach ($components as $name) {
            $key = str_replace('_','-',$name);
            $default = $definition['defaults'][$name] ?? null;
            if (($param['choices'][$key] ?? null) !== $name || ($param['default'][$key] ?? null) !== ''
                || ($definition['subparam_map'][$name] ?? null) !== 'main_typography'
                || ($default !== '' && ($name !== 'text_transform'
                    || !in_array($default,['none','capitalize','lowercase','uppercase'],true)))) return [];
        }
        return $components;
    }

    private function parameters(array $definition,string $element=''): array {
        $fields = [];
        $params = $definition['params'] ?? [];
        if (!is_array($params)) {
            return [];
        }
        foreach ($params as $key=>$param) {
            if (!is_array($param)) {
                continue;
            }
            $margin_placeholder=false;
            if($element==='fusion_table'&&defined('FUSION_BUILDER_VERSION')&&FUSION_BUILDER_VERSION==='3.17.3'&&
                $key==='fusion_margin_placeholder'&&($param['param_name']??null)==='margin'&&!isset($param['type'])&&
                is_array($param['value']??null)&&count($param['value'])===4){
                $expected=['margin_top','margin_right','margin_bottom','margin_left'];
                if(array_diff($expected,array_keys($param['value']))===[]&&
                    count(array_filter($param['value'],static fn($v)=>$v===''||SchemaProjection::dimension($v)))===4){
                    $param['type']='dimension';
                    $margin_placeholder=true;
                }
            }
            $row = $this->field($param['param_name'] ?? '', $param, 'heading');
            if ($row !== null) {
                $details=SchemaProjection::field($row['id'],$param);
                if ($row['id'] === 'main_typography' && ($components = $this->typography_components($element,$definition,$param))) {
                    $details['component_fields'] = $components;
                    $details['projection_source'] = 'reviewed_main_typography';
                    $details['compound_value_edit_supported'] = false;
                }
                // A known storage format for just this native body control.
                // Never call the provider or enumerate custom field definitions.
                if(in_array($element,['fusion_title','fusion_text'],true)&&$row['id']==='element_content'&&
                    defined('FUSION_BUILDER_VERSION')&&FUSION_BUILDER_VERSION==='3.17.3'&&
                    $row['type']==='tinymce'&&($param['dynamic_data']??null)===true&&
                    !array_key_exists('dynamic_options',$param)){
                    $details['post_title_binding_supported']=true;
                }
                if($margin_placeholder){
                    $details['projection_source']='reviewed_margin_placeholder';
                    $details['editor_expansion_required']=true;
                    $details['compound_value_edit_supported']=false;
                }
                if($element==='fusion_post_cards'&&$row['id']==='columns'&&defined('FUSION_BUILDER_VERSION')&&
                    FUSION_BUILDER_VERSION==='3.17.3'&&$row['type']==='range'&&
                    (float)($param['min']??0)===-1.0&&(float)($param['step']??0)===0.5&&
                    is_array($param['responsive']??null)){
                    $details['responsive_value_semantics']=[
                        'states'=>['medium','small'],
                        'sentinels'=>[['value'=>'0','meaning'=>'automatic_breaking'],['value'=>'-1','meaning'=>'inherit_larger_state']],
                        'fractional_layouts'=>['carousel','marquee','coverflow'],
                        'other_layouts'=>'round_down',
                        'effective_columns_verified'=>false,
                    ];
                }
                $fields[$row['id']] = $row + ['details'=>$details];
            }
        }
        return $fields;
    }

    private function field($id, array $field, string $label_key): ?array {
        if (!$this->identifier($id) || $this->sensitive($id)) {
            return null;
        }
        return [
            'id' => $id,
            'label' => $this->label($field[$label_key] ?? $id),
            'type' => $this->identifier($field['type'] ?? null) ? $field['type'] : 'unknown',
            'has_default' => array_key_exists('default', $field),
            'has_choices' => isset($field['value']) || isset($field['choices']) || isset($field['options']),
            'has_dependencies' => isset($field['dependency']) || isset($field['required']) || isset($field['dependencies']),
        ];
    }

    private function identifier($value): bool {
        return is_string($value) && preg_match('/^[a-zA-Z0-9_-]{1,160}$/D', $value) === 1;
    }

    private function sensitive(string $id): bool {
        return SchemaProjection::sensitive($id);
    }

    private function label($value): string {
        if (!is_string($value)) {
            return '';
        }
        $plain = trim(wp_strip_all_tags($value));
        // Limit output without producing malformed UTF-8.
        return function_exists('mb_substr') ? mb_substr($plain, 0, 160) : (strlen($plain) <= 160 ? $plain : '');
    }

    private function page(array $rows, array $input, bool $ready): array {
        $search = is_string($input['search'] ?? null) ? trim($input['search']) : '';
        $limit = max(1, min(self::MAX_PAGE_SIZE, (int) ($input['limit'] ?? 50)));
        $offset = max(0, (int) ($input['offset'] ?? 0));
        if ($search !== '') {
            $rows = array_values(array_filter($rows, static function (array $row) use ($search): bool {
                return stripos($row['id'] . ' ' . $row['label'], $search) !== false;
            }));
        }
        usort($rows, static fn(array $a, array $b): int => strcmp($a['id'], $b['id']));
        $total = count($rows);
        $items = array_slice($rows, $offset, $limit);
        return [
            'registry_ready' => $ready,
            'metadata_only' => true,
            'total' => $total,
            'offset' => $offset,
            'limit' => $limit,
            'next_offset' => $offset < $total && count($items) < $total - $offset ? $offset + count($items) : null,
            'items' => $items,
        ];
    }
}
