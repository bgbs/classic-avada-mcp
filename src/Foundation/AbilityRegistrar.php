<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

/** Transport-independent read-only abilities plus an explicit adapter server. */
final class AbilityRegistrar {
    private const CATEGORY = 'classic-avada';
    public const TOOLS = [
        'classic-avada/get-context',
        'classic-avada/list-elements',
        'classic-avada/get-element-schema',
        'classic-avada/list-global-options',
        'classic-avada/get-global-design',
        'classic-avada/preview-global-design',
        'classic-avada/inspect-page',
        'classic-avada/preview-page',
        'classic-avada/get-page-options',
        'classic-avada/preview-page-options',
        'classic-avada/list-builder-families',
        'classic-avada/list-builder-objects',
        'classic-avada/inspect-element-attributes',
        'classic-avada/preview-element-attributes',
        'classic-avada/verify-change-receipt',
        'classic-avada/get-layout',
        'classic-avada/list-layout-conditions',
        'classic-avada/preview-layout',
        'classic-avada/list-menus',
        'classic-avada/inspect-menu',
        'classic-avada/preview-menu-assignments',
        'classic-avada/get-builder-settings',
        'classic-avada/preview-builder-settings',
        'classic-avada/inspect-builder-content',
        'classic-avada/get-element-schemas',
        'classic-avada/preview-draft-page',
        'classic-avada/verify-draft-plan',
    ];

    public function register_hooks(): void {
        add_action('wp_abilities_api_categories_init', [$this, 'register_category']);
        add_action('wp_abilities_api_init', [$this, 'register_abilities']);
        add_action('mcp_adapter_init', [$this, 'register_server']);
    }

    public static function authorized(): bool {
        // Conservative administrator policy; a narrower delegated role is a later milestone.
        return is_user_logged_in() && current_user_can('manage_options');
    }

    public function register_category(): void {
        wp_register_ability_category(self::CATEGORY, [
            'label' => 'Classic Avada',
            'description' => 'Read-only Classic Avada framework discovery.',
        ]);
    }

    public function register_abilities(): void {
        $inspector = new RegistryInspector();
        $context = new RuntimeContext();
        $design = new GlobalDesign();
        $pagePreview = new PagePreview();
        $pageOptions = new PageOptions();
        $inventory = new BuilderInventory();
        $elementPreview = new ElementPreview();
        $gate = new ChangeGate();
        $layouts = new LayoutPreview();
        $menus = new MenuPreview();
        $settings = new BuilderSettings();
        $content = new BuilderContent();
        $draft = new DraftPreview();
        $empty = ['type' => 'object', 'properties' => [], 'additionalProperties' => false, 'default' => []];
        $page = [
            'type' => 'object',
            'properties' => [
                'search' => ['type' => 'string', 'maxLength' => 120],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100000],
            ],
            'additionalProperties' => false,
            'default' => [],
        ];

        $this->register(self::TOOLS[0], 'Get framework context',
            'Detect active Classic theme, installed Builder/Core versions, available APIs and target versions. Does not claim runtime compatibility.',
            $empty, static fn($input = null) => $context->inspect());

        $this->register(self::TOOLS[1], 'List builder elements',
            'Page through native Builder definitions. On reviewed Builder versions, use the native late-consumer initializer if needed; a false registry_ready indicates unavailable definitions. REST schemas are partial.',
            $page, static fn($input = null) => $inspector->list_elements(is_array($input) ? $input : []));

        $this->register(self::TOOLS[2], 'Get element schema',
            'Return a bounded native schema projection including supported design defaults, choices, dependencies and responsive/dynamic metadata hints. Omitted fields are not inferred.',
            [
                'type' => 'object',
                'properties' => ['element' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 160, 'pattern' => '^[a-zA-Z0-9_-]+$']],
                'required' => ['element'],
                'additionalProperties' => false,
            ],
            static fn($input) => $inspector->element_schema((string) ($input['element'] ?? '')));

        $this->register(self::TOOLS[3], 'List global option schemas',
            'Discover Global Options metadata and bounded design schema hints. Omits saved values and sensitive field names.',
            $page, static fn($input = null) => $inspector->list_global_options(is_array($input) ? $input : []));

        $this->register(self::TOOLS[4], 'Read global design settings',
            'Read selected native Global Options, including color tokens, typography sets and breakpoints. Returns stored values or schema defaults, not computed CSS; no writes.',
            ['type'=>'object','properties'=>[
                'ids'=>['type'=>'array','maxItems'=>32,'uniqueItems'=>true,'items'=>['type'=>'string','enum'=>GlobalDesign::ids()]],
            ],'additionalProperties'=>false,'default'=>[]],
            static fn($input=null)=>$design->read(is_array($input['ids']??null)?$input['ids']:[]));

        $this->register(self::TOOLS[5], 'Preview global design changes',
            'Validate a batch of supported scalar global design changes against the current snapshot. Returns a preview only; never persists settings.',
            ['type'=>'object','properties'=>[
                'snapshot'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
                'changes'=>['type'=>'array','minItems'=>1,'maxItems'=>20,'items'=>[
                    'type'=>'object','properties'=>[
                        'id'=>['type'=>'string','enum'=>GlobalDesign::ids()],
                        'value'=>['type'=>['string','number','boolean'],'maxLength'=>160],
                    ],'required'=>['id','value'],'additionalProperties'=>false,
                ]],
            ],'required'=>['snapshot','changes'],'additionalProperties'=>false],
            static fn($input)=>$design->preview($input['snapshot'],$input['changes']));

        $this->register(self::TOOLS[6], 'Inspect active Avada page',
            'Read a paginated byte-offset layout index, document hash, column insertion eligibility and supported native elements. Requires an editable active-builder page; returns no full source.',
            ['type'=>'object','properties'=>[
                'page_id'=>['type'=>'integer','minimum'=>1],
                'offset'=>['type'=>'integer','minimum'=>0,'maximum'=>20000],
                'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>100],
            ],'required'=>['page_id'],'additionalProperties'=>false],
            static fn($input)=>$pagePreview->inspect($input));

        $this->register(self::TOOLS[7], 'Preview page edits',
            'Use insert_element with a column offset, optional before offset and node for a styled Title, Text Block, Button, Alert or Separator. Confirm existing Button fragment targets separately. Original Title and Text operations remain available. Use offsets and hash from inspect-page. Preview only.',
            ['type'=>'object','properties'=>[
                'page_id'=>['type'=>'integer','minimum'=>1],
                'source_hash'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
                'operations'=>['type'=>'array','minItems'=>1,'maxItems'=>20,'items'=>[
                    'type'=>'object','properties'=>[
                        'op'=>['type'=>'string','enum'=>['insert','insert_element','update','replace_text','move','duplicate','remove']],
                        'target'=>['type'=>'integer','minimum'=>0,'maximum'=>2000000],
                        'column'=>['type'=>'integer','minimum'=>0,'maximum'=>2000000],
                        'before'=>['type'=>'integer','minimum'=>0,'maximum'=>2000000],
                        'element'=>['type'=>'string','enum'=>['fusion_title','fusion_text']],
                        'node'=>DraftPreview::node_schema(),
                        'text'=>['type'=>'string','maxLength'=>4096],
                        'size'=>['type'=>'string','enum'=>['1','2','3','4','5','6']],
                        'attribute'=>['type'=>'string','enum'=>['size']],
                        'value'=>['type'=>'string','enum'=>['1','2','3','4','5','6']],
                    ],'required'=>['op'],'additionalProperties'=>false],
                ],
            ],'required'=>['page_id','source_hash','operations'],'additionalProperties'=>false],
            static fn($input)=>$pagePreview->preview($input));

        $this->register(self::TOOLS[8], 'Read stored Page Options',
            'Read selected Classic 7.17.2 page overrides (layout, header, footer, content, sidebar, title bar and SEO). Does not resolve template inheritance or run migration.',
            ['type'=>'object','properties'=>[
                'page_id'=>['type'=>'integer','minimum'=>1],
                'ids'=>['type'=>'array','maxItems'=>32,'uniqueItems'=>true,'items'=>['type'=>'string','enum'=>PageOptions::ids()]],
            ],'required'=>['page_id'],'additionalProperties'=>false],
            static fn($input)=>$pageOptions->read($input['page_id'],$input['ids']??[]));

        $this->register(self::TOOLS[9], 'Preview Page Options changes',
            'Preview supported scalar overrides or remove an override with reset=true. Requires page snapshot. No persistence; layout assignments and effective rendering still need native verification.',
            ['type'=>'object','properties'=>[
                'page_id'=>['type'=>'integer','minimum'=>1],
                'snapshot'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
                'changes'=>['type'=>'array','minItems'=>1,'maxItems'=>20,'items'=>[
                    'type'=>'object','properties'=>[
                        'id'=>['type'=>'string','enum'=>PageOptions::ids()],
                        'value'=>['type'=>'string','maxLength'=>2048],
                        'reset'=>['type'=>'boolean'],
                    ],'required'=>['id'],'additionalProperties'=>false,
                ]],
            ],'required'=>['page_id','snapshot','changes'],'additionalProperties'=>false],
            static fn($input)=>$pageOptions->preview($input['page_id'],$input['snapshot'],$input['changes']));

        $this->register(self::TOOLS[10], 'Discover specialized builders',
            'Report registered native object families, including Layouts, Sections, Forms, Off Canvas, Library, Templates and Mega Menus; not a feature certification.',
            $empty, static fn($input=null)=>$inventory->inspect());

        $this->register(self::TOOLS[11], 'List specialized builder objects',
            'List readable and editable native builder objects by family. Includes IDs, titles, statuses and verified taxonomy slugs; no form entries or content.',
            ['type'=>'object','properties'=>[
                'family'=>['type'=>'string','enum'=>BuilderInventory::families()],
                'offset'=>['type'=>'integer','minimum'=>0,'maximum'=>100000],
                'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>50],
            ],'required'=>['family'],'additionalProperties'=>false],
            static fn($input)=>$inventory->listing($input['family'],$input['offset']??0,$input['limit']??25));

        $this->register(self::TOOLS[12], 'Inspect element design controls and dynamic bindings',
            'Use the original byte offset from inspect-page. Returns available design controls, supported operations and protected dynamic binding labels. No binding values are evaluated.',
            ['type'=>'object','properties'=>[
                'page_id'=>['type'=>'integer','minimum'=>1],
                'offset'=>['type'=>'integer','minimum'=>0,'maximum'=>2000000],
            ],'required'=>['page_id','offset'],'additionalProperties'=>false],
            static fn($input)=>$elementPreview->inspect($input));

        $this->register(self::TOOLS[13], 'Preview element styling and dynamic title bindings',
            'Use controls from inspect-element-attributes. Replace by default, add an absent attribute explicitly, or bind element_content to post_title on a separate eligible element. Signed preview only.',
            ['type'=>'object','properties'=>[
                'page_id'=>['type'=>'integer','minimum'=>1],
                'source_hash'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
                'edits'=>['type'=>'array','minItems'=>1,'maxItems'=>20,'items'=>[
                    'type'=>'object','properties'=>[
                        'offset'=>['type'=>'integer','minimum'=>0,'maximum'=>2000000],
                        'op'=>['type'=>'string','enum'=>['replace','add','bind']],
                        'attribute'=>['type'=>'string','pattern'=>'^[a-zA-Z0-9_-]{1,160}$'],
                        'value'=>['type'=>'string','maxLength'=>160],
                    ],'required'=>['offset','attribute','value'],'additionalProperties'=>false],
                ],
            ],'required'=>['page_id','source_hash','edits'],'additionalProperties'=>false],
            static fn($input)=>$elementPreview->preview($input));

        $this->register(self::TOOLS[14], 'Revalidate a page change receipt',
            'Verify a signed page preview receipt against the current authorized page and regenerate the exact proposal. Reports edit lock and backup requirements. Does not authorize or execute a write.',
            ['type'=>'object','properties'=>[
                'kind'=>['type'=>'string','enum'=>['page-structure','page-attributes','page-options']],
                'page_id'=>['type'=>'integer','minimum'=>1],
                'before_hash'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
                'after_hash'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
                'operations'=>['type'=>'array','minItems'=>1,'maxItems'=>20,'items'=>['type'=>'object','additionalProperties'=>true]],
                'receipt'=>['type'=>'object','properties'=>[
                    'signature'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
                    'expires_at'=>['type'=>'integer','minimum'=>1],
                ],'required'=>['signature','expires_at'],'additionalProperties'=>false],
            ],'required'=>['kind','page_id','before_hash','after_hash','operations','receipt'],'additionalProperties'=>false],
            static fn($input)=>$gate->verify($input));

        $this->register(self::TOOLS[15], 'Read native layout assignments',
            'Inspect stored header, footer, page title bar and content assignments and condition IDs. Layout ID 0 means Global Layout. Not effective page resolution.',
            ['type'=>'object','properties'=>['layout_id'=>['type'=>'integer','minimum'=>0]],'required'=>['layout_id'],'additionalProperties'=>false],
            static fn($input)=>$layouts->read($input['layout_id']));

        $this->register(self::TOOLS[16], 'List native layout conditions',
            'Discover registered condition categories and whether a child selection is required. No condition evaluation or writes.',
            $empty, static fn($input=null)=>$layouts->conditions());

        $this->register(self::TOOLS[17], 'Preview layout assignments and conditions',
            'Preview matching published section assignments and non-child include/exclude conditions, or remove existing conditions. ID 0 is global; section ID 0 clears an assignment. No persistence.',
            ['type'=>'object','properties'=>[
                'layout_id'=>['type'=>'integer','minimum'=>0],
                'snapshot'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
                'operations'=>['type'=>'array','minItems'=>1,'maxItems'=>20,'items'=>[
                    'type'=>'object','properties'=>[
                        'op'=>['type'=>'string','enum'=>['assign','include','exclude','remove_condition']],
                        'slot'=>['type'=>'string','enum'=>['header','page_title_bar','content','footer']],
                        'section_id'=>['type'=>'integer','minimum'=>0],
                        'condition'=>['type'=>'string','maxLength'=>180],
                    ],'required'=>['op'],'additionalProperties'=>false],
                ],
            ],'required'=>['layout_id','snapshot','operations'],'additionalProperties'=>false],
            static fn($input)=>$layouts->preview($input['layout_id'],$input['snapshot'],$input['operations']));

        $this->register(self::TOOLS[18], 'List classic navigation menus',
            'List native WordPress menu IDs, titles and registered locations, with Avada navigation permission.',
            $empty, static fn($input=null)=>$menus->menus());

        $this->register(self::TOOLS[19], 'Inspect menu hierarchy and Avada metadata',
            'Read menu parent/order, reusable Mega Menu and Off Canvas references and selected visual metadata; no raw URLs or arbitrary metadata.',
            ['type'=>'object','properties'=>['menu_id'=>['type'=>'integer','minimum'=>1]],'required'=>['menu_id'],'additionalProperties'=>false],
            static fn($input)=>$menus->read($input['menu_id']));

        $this->register(self::TOOLS[20], 'Preview reusable Mega Menu assignments',
            'Preview assignment of published Mega Menus to existing top-level items. ID 0 removes assignment. Never saves or rebuilds navigation.',
            ['type'=>'object','properties'=>[
                'menu_id'=>['type'=>'integer','minimum'=>1],
                'snapshot'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
                'changes'=>['type'=>'array','minItems'=>1,'maxItems'=>20,'items'=>[
                    'type'=>'object','properties'=>[
                        'item_id'=>['type'=>'integer','minimum'=>1],
                        'mega_menu_id'=>['type'=>'integer','minimum'=>0],
                    ],'required'=>['item_id','mega_menu_id'],'additionalProperties'=>false],
                ],
            ],'required'=>['menu_id','snapshot','changes'],'additionalProperties'=>false],
            static fn($input)=>$menus->preview($input['menu_id'],$input['snapshot'],$input['changes']));

        $this->register(self::TOOLS[21], 'Read specialized builder settings',
            'Read reviewed stored Form or Off Canvas design, trigger, rule and behavior settings. Form notifications are summarized without recipients or message bodies; no submissions.',
            ['type'=>'object','properties'=>[
                'family'=>['type'=>'string','enum'=>BuilderSettings::families()],
                'object_id'=>['type'=>'integer','minimum'=>1],
            ],'required'=>['family','object_id'],'additionalProperties'=>false],
            static fn($input)=>$settings->read($input['family'],$input['object_id']));

        $this->register(self::TOOLS[22], 'Preview specialized builder settings',
            'Preview reviewed scalar form appearance or off-canvas design/trigger settings. Auth, privacy, notifications, integrations, and structured values remain report-only.',
            ['type'=>'object','properties'=>[
                'family'=>['type'=>'string','enum'=>BuilderSettings::families()],
                'object_id'=>['type'=>'integer','minimum'=>1],
                'snapshot'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
                'changes'=>['type'=>'array','minItems'=>1,'maxItems'=>20,'items'=>[
                    'type'=>'object','properties'=>[
                        'id'=>['type'=>'string','maxLength'=>160],
                        'value'=>['type'=>'string','maxLength'=>160],
                        'reset'=>['type'=>'boolean'],
                    ],'required'=>['id'],'additionalProperties'=>false],
                ],
            ],'required'=>['family','object_id','snapshot','changes'],'additionalProperties'=>false],
            static fn($input)=>$settings->preview($input['family'],$input['object_id'],$input['snapshot'],$input['changes']));

        $this->register(self::TOOLS[23], 'Inspect specialized builder content structure',
            'Read paginated element types and source offsets from Forms, Layout Sections, Off Canvas, Library, Templates, Mega Menus and Post Cards. Form field candidates are detected from registered elements; no field values or code.',
            ['type'=>'object','properties'=>[
                'family'=>['type'=>'string','enum'=>BuilderContent::families()],
                'object_id'=>['type'=>'integer','minimum'=>1],
                'offset'=>['type'=>'integer','minimum'=>0,'maximum'=>20000],
                'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>100],
            ],'required'=>['family','object_id'],'additionalProperties'=>false],
            static fn($input)=>$content->inspect($input['family'],$input['object_id'],$input['offset']??0,$input['limit']??100));

        $this->register(self::TOOLS[24], 'Get a batch of element schemas',
            'Retrieve up to eight native schema projections in one request. Response budget is bounded; remaining_ids can be retried. Includes grouped dependency metadata, not condition evaluation.',
            ['type'=>'object','properties'=>[
                'elements'=>['type'=>'array','minItems'=>1,'maxItems'=>8,'uniqueItems'=>true,
                    'items'=>['type'=>'string','pattern'=>'^[a-zA-Z0-9_-]{1,160}$']],
            ],'required'=>['elements'],'additionalProperties'=>false],
            static fn($input)=>$inspector->element_schemas($input['elements']));

        $this->register(self::TOOLS[25], 'Preview a new native Avada draft page',
            'Preview a native Flex page and signed receipt. Set layout to responsive for custom widths, design attributes, Buttons, Alerts and Separators. Buttons must target a container ID in that plan. Responsive plans cannot be sent to the writer.',
            DraftPreview::input_schema(),static fn($input)=>$draft->preview($input));

        $this->register(self::TOOLS[26], 'Verify a draft plan receipt',
            'Recompile a new draft proposal against the current reviewed native schema and authenticated identity. Verifies signed receipt, source and policy hashes; no creation or write authorization.',
            DraftPreview::verification_schema(),static fn($input)=>$draft->verify($input));

        if(DraftWriteGate::available()){
            $writer=new DraftWriter();
            wp_register_ability(DraftWriter::ABILITY,[
                'label'=>'Create a new explicitly approved Avada draft page',
                'description'=>'SCOPED TEST ONLY. Create one new unpublished page from an explicitly confirmed signed native plan. Durable duplicate protection. Never modifies an existing page. A needs_review result must not be retried automatically.',
                'category'=>self::CATEGORY,
                'input_schema'=>DraftWriter::input_schema(),
                'output_schema'=>['type'=>'object','additionalProperties'=>true],
                'permission_callback'=>[DraftWriteGate::class,'authorized'],
                'execute_callback'=>static fn($input)=>$writer->create($input),
                'meta'=>[
                    'public'=>false,'show_in_rest'=>false,
                    'annotations'=>['readonly'=>false,'destructive'=>false,'idempotent'=>true],
                    'mcp'=>['type'=>'tool','public'=>false],
                ],
            ]);
        }
    }

    private function register(string $name, string $label, string $description, array $input, callable $execute): void {
        wp_register_ability($name, [
            'label' => $label,
            'description' => $description,
            'category' => self::CATEGORY,
            'input_schema' => $input,
            'output_schema' => ['type' => 'object', 'additionalProperties' => true],
            'permission_callback' => [self::class, 'authorized'],
            'execute_callback' => PageReadGuard::wrap($name, $execute),
            'meta' => [
                'public' => false,
                'show_in_rest' => false,
                'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
                'mcp' => ['type' => 'tool', 'public' => false],
            ],
        ]);
    }

    public function register_server($adapter): void {
        if (!function_exists('wp_register_ability')) {
            return;
        }
        $adapter->create_server(
            'classic-avada',
            'mcp',
            'classic-avada',
            'Classic Avada MCP',
            DraftWriteGate::available()?'Classic Avada discovery and explicitly scoped draft creation (experimental).':'Read-only Classic Avada discovery and previews.',
            defined('AVADA_MCP_VERSION') ? AVADA_MCP_VERSION : 'development',
            [\WP\MCP\Transport\HttpTransport::class],
            \WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler::class,
            null,
            DraftWriteGate::available()?array_merge(self::TOOLS,[DraftWriter::ABILITY]):self::TOOLS,
            [],
            [],
            [self::class, 'authorized']
        );
    }
}
