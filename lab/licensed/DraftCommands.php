<?php
declare(strict_types=1);

namespace AvadaMcp\Lab;

use AvadaMcp\Lab\DraftStore as Edit;

/**
 * Explicit, private lab entry only. This file has no side effects on load.
 * The separate endpoint never appends a writer to the distributed server.
 */
final class DraftCommands {
    private const PREVIEW = 'classic-avada-lab/preview-draft-edits';
    private const APPLY = 'classic-avada-lab/apply-draft-edits';
    private const REVERT = 'classic-avada-lab/revert-draft-edit';

    public static function boot(): void {
        if (!Runtime::local()) {
            return;
        }
        $allowed = static function (): bool {
            try {
                if (self::available()) {
                    foreach (Runtime::scope()['page_ids'] as $id) {
                        if (Runtime::permitted($id)) {
                            return true;
                        }
                    }
                }
                return false;
            } catch (\Throwable $e) {
                return false;
            }
        };
        add_action('wp_abilities_api_init', static function () use ($allowed): void {
            if (!self::available()) {
                return;
            }
            foreach (self::commands() as $name => [$label, $description, $schema]) {
                $readonly = $name === self::PREVIEW;
                wp_register_ability($name, [
                    'label' => $label,
                    'description' => $description,
                    'category' => 'classic-avada',
                    'input_schema' => $schema,
                    'output_schema' => ['type'=>'object', 'additionalProperties'=>true],
                    'permission_callback' => $allowed,
                    'execute_callback' => static function ($input) use ($name, $allowed) {
                        if (!$allowed() || !is_array($input)) {
                            return new \WP_Error('lab_access_denied', 'Local draft scope unavailable.');
                        }
                        return self::execute($name, $input);
                    },
                    'meta' => [
                        'public'=>false, 'show_in_rest'=>false,
                        'annotations'=>['readonly'=>$readonly,'destructive'=>!$readonly,'idempotent'=>$readonly],
                        'mcp'=>['type'=>'tool','public'=>false],
                    ],
                ]);
            }
        }, 20);
        add_action('mcp_adapter_init', static function ($adapter) use ($allowed): void {
            if (!self::available() || !function_exists('wp_register_ability')) {
                return;
            }
            $adapter->create_server(
                'classic-avada-lab', 'mcp', 'classic-avada-lab', 'Classic Avada local draft lab',
                'Explicit disposable fixture only. Do not retry ambiguous results.', AVADA_MCP_VERSION,
                [\WP\MCP\Transport\HttpTransport::class],
                \WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler::class,
                null, [self::PREVIEW, self::APPLY, self::REVERT], [], [], $allowed
            );
        }, 20);
    }

    private static function available(): bool {
        return Runtime::local() && defined('AVADA_MCP_VERSION') && AVADA_MCP_VERSION === Runtime::VERSION
            && class_exists(Edit::class) && !wp_using_ext_object_cache();
    }

    private static function execute(string $name, array $input): array {
        $page = $name === self::PREVIEW ? ($input['page_id'] ?? null) : ($input['proof']['page_id'] ?? null);
        if (!is_int($page) || !Runtime::permitted($page)) {
            return ['status'=>'refused', 'reason'=>'wrong_fixture'];
        }
        try {
            $result = match ($name) {
                self::PREVIEW => Edit::preview_edits($page, $input['source_hash'], $input['operations']),
                self::APPLY => Edit::apply_edits($input['proof'], ($input['confirm_edit'] ?? null) === true),
                self::REVERT => Edit::revert_edits($input['proof'], ($input['confirm_revert'] ?? null) === true),
            };
            return $result + ['retry_automatically'=>false];
        } catch (\Throwable $e) {
            // No exception text, private form data, HTTP headers or SQL in responses.
            if ($name === self::PREVIEW) {
                $reason = in_array($e->getMessage(), ['stale_source','editor_lock_present','preview_state_changed'], true)
                    ? $e->getMessage() : 'preview_unavailable';
                return ['status'=>'refused', 'reason'=>$reason];
            }
            return ['status'=>'needs_review', 'reason'=>'submission_interrupted', 'retry_automatically'=>false];
        }
    }

    private static function object(array $properties, ?array $required = null): array {
        return ['type'=>'object','properties'=>$properties,'required'=>$required ?? array_keys($properties),
            'additionalProperties'=>false];
    }

    private static function commands(): array {
        $id = ['type'=>'integer','minimum'=>1];
        $hash = ['type'=>'string','pattern'=>'^[a-f0-9]{64}$','maxLength'=>64];
        $confirm = ['type'=>'boolean','enum'=>[true]];
        $offset = ['type'=>'integer','minimum'=>0,'maximum'=>131072];
        $size = ['type'=>'string','enum'=>['1','2','3','4','5','6']];
        $operations = ['type'=>'array','minItems'=>1,'maxItems'=>20,'items'=>self::object([
            'op'=>['type'=>'string','enum'=>['insert','update','replace_text','move','duplicate','remove']],
            'target'=>$offset, 'column'=>$offset, 'before'=>$offset,
            'element'=>['type'=>'string','enum'=>['fusion_title','fusion_text']],
            'text'=>['type'=>'string','minLength'=>1,'maxLength'=>4096],
            'attribute'=>['type'=>'string','enum'=>['size']], 'size'=>$size, 'value'=>$size,
        ], ['op'])];
        $base = ['page_id'=>$id,'source_hash'=>$hash];
        $signed = $base + ['snapshot'=>$hash,'after_hash'=>$hash,
            'receipt'=>self::object(['expires_at'=>$id,'signature'=>$hash])];
        return [
            self::PREVIEW => [
                'Preview local draft edits',
                'Use the source hash and original byte offsets from inspect-page. Review changes and expected native revision count before confirming. Only explicitly selected, unlocked local drafts are eligible.',
                self::object($base + ['operations'=>$operations]),
            ],
            self::APPLY => [
                'Apply approved local draft edits',
                'Apply the exact preview proof after explicit confirmation. Keep the returned short-lived revert proof. Do not retry if the outcome is uncertain.',
                self::object(['proof'=>self::object($signed + ['operations'=>$operations]),'confirm_edit'=>$confirm]),
            ],
            self::REVERT => [
                'Revert one approved local draft edit',
                'Restore the exact pre-edit content from the verified baseline revision with the issued revert proof and explicit confirmation. Intervening changes invalidate the proof.',
                self::object(['proof'=>self::object($signed + ['revision_id'=>$id]),'confirm_revert'=>$confirm]),
            ],
        ];
    }
}
