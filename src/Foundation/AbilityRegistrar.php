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
    ];

    public function register_hooks(): void {
        add_action('wp_abilities_api_categories_init', [$this, 'register_category']);
        add_action('wp_abilities_api_init', [$this, 'register_abilities']);
        add_action('mcp_adapter_init', [$this, 'register_server']);
    }

    public static function authorized(): bool {
        // Conservative alpha policy; a narrower delegated role is a later milestone.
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
            'Page through the live builder registry without forcing initialization. A false registry_ready means it is unavailable in this request.',
            $page, static fn($input = null) => $inspector->list_elements(is_array($input) ? $input : []));

        $this->register(self::TOOLS[2], 'Get element schema summary',
            'Return field identifiers, types and dependency/choice/default presence for one registered element. Does not expose raw defaults or callbacks.',
            [
                'type' => 'object',
                'properties' => ['element' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 160, 'pattern' => '^[a-zA-Z0-9_-]+$']],
                'required' => ['element'],
                'additionalProperties' => false,
            ],
            static fn($input) => $inspector->element_schema((string) ($input['element'] ?? '')));

        $this->register(self::TOOLS[3], 'List global option schemas',
            'Discover Global Options field identifiers and types from the native theme schema. Omits saved values, defaults and sensitive field names.',
            $page, static fn($input = null) => $inspector->list_global_options(is_array($input) ? $input : []));
    }

    private function register(string $name, string $label, string $description, array $input, callable $execute): void {
        wp_register_ability($name, [
            'label' => $label,
            'description' => $description,
            'category' => self::CATEGORY,
            'input_schema' => $input,
            'output_schema' => ['type' => 'object', 'additionalProperties' => true],
            'permission_callback' => [self::class, 'authorized'],
            'execute_callback' => $execute,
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
            'Read-only Classic Avada discovery (development preview).',
            defined('AVADA_MCP_VERSION') ? AVADA_MCP_VERSION : '0.4.0-alpha.1',
            [\WP\MCP\Transport\HttpTransport::class],
            \WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler::class,
            null,
            self::TOOLS,
            [],
            [],
            [self::class, 'authorized']
        );
    }
}
