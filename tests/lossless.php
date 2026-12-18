<?php
declare(strict_types=1);
require __DIR__ . '/../src/Avada/LosslessDocument.php';

use AvadaMcp\Avada\LosslessDocument;

function check(bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
}
function rejected(callable $call, string $message): void {
    try {
        $call();
    } catch (RuntimeException|InvalidArgumentException $e) {
        return;
    }
    throw new RuntimeException($message);
}
$allowed = [
    'fusion_builder_container' => ['padding_top'],
    'fusion_builder_row' => [],
    'fusion_builder_column' => ['type'],
    'fusion_title' => ['size', 'color'],
    'fusion_button' => ['size', 'color'],
    'fusion_text' => [],
    'fusion_imageframe' => ['image_id'],
];
$source = <<<'SOURCE'
<!-- outside: [fusion_title size="4"]ignore[/fusion_title] -->
intro 🌈
[fusion_builder_container  padding_top = '20px' future="keep"]
[fusion_builder_row][fusion_builder_column type="1_1"]
Before <b>mixed text</b> [fusion_title size = "2" color='#123456']Hi[/fusion_title] after.
[unknown-wrapper version="new"][fusion_button size="small"]Do not touch[/fusion_button][/unknown-wrapper]
[[fusion_title]]
<code>[fusion_title size="3"]ignore[/fusion_title]</code>
<a title='[fusion_button size="small"]'>Link</a>
[fusion_button size="small" color="#111111"]Go[/fusion_button]
[fusion_imageframe image_id="42" /]
[/fusion_builder_column][/fusion_builder_row]
[/fusion_builder_container]
trailing
SOURCE;
$doc = LosslessDocument::parse($source, $allowed);
check($doc->serialize() === $source, 'Mixed content round trip lost bytes.');
check($doc->is_editable(), json_encode($doc->diagnostics()));
$last = 0;
foreach ($doc->tokens() as $t) {
    check($t['start'] === $last && substr($source, $t['start'], $t['end'] - $t['start']) === $t['raw'], 'Source partition has a gap or overlap.');
    $last = $t['end'];
}
check($last === strlen($source), 'Partition omits final bytes.');
$targets = array_values(array_filter($doc->tokens(), static fn($t) => $t['targetable'] ?? false));
check(count($targets) === 6, 'Opaque text or unknown wrapper became targetable.');
$button = strpos($source, '[fusion_button size="small" color="#111111"]');
$title = strpos($source, '[fusion_title size = "2"');
$container = strpos($source, '[fusion_builder_container');
$result = $doc->preview_attributes($doc->hash(), [
    ['offset' => $title, 'attribute' => 'size', 'value' => '3'],
    ['offset' => $button, 'attribute' => 'color', 'value' => '#abcdef'],
    ['offset' => $container, 'attribute' => 'padding_top', 'value' => '32px'],
]);
$expected = str_replace(
    ["padding_top = '20px'", 'size = "2"', 'color="#111111"'],
    ["padding_top = '32px'", 'size = "3"', 'color="#abcdef"'],
    $source
);
check($result === $expected && $doc->serialize() === $source, 'Preview altered unrelated source or original object.');
check($doc->preview_attributes($doc->hash(), []) === $source, 'Empty preview changed source.');
rejected(fn() => $doc->preview_attributes(str_repeat('0', 64), []), 'Stale hash accepted.');
rejected(fn() => $doc->preview_attributes($doc->hash(), [
    ['offset' => strpos($source, '[fusion_button size="small"]Do not touch'), 'attribute' => 'size', 'value' => 'large'],
]), 'Edit inside unknown wrapper accepted.');
rejected(fn() => $doc->preview_attributes($doc->hash(), [
    ['offset' => $container, 'attribute' => 'future', 'value' => 'changed'],
]), 'Unapproved attribute accepted.');
rejected(fn() => $doc->preview_attributes($doc->hash(), [
    ['offset' => $button, 'attribute' => 'color', 'value' => '"][fusion_text]'],
]), 'Structural injection accepted.');
rejected(fn() => $doc->preview_attributes($doc->hash(), [
    ['offset' => $title, 'attribute' => 'size', 'value' => '4'],
    ['offset' => $title, 'attribute' => 'size', 'value' => '5'],
]), 'Duplicate patch accepted.');

$fixtures = [
    '',
    "  \r\nPlain text with UTF-8: \xE2\x98\x83\r\n",
    '[fusion_text]First [fusion_text]Nested[/fusion_text] Last[/fusion_text]',
    '[fusion_title size=2]Title[/fusion_title]',
    '[third-party foo="bar" /] [fusion_imageframe image_id="1"/]',
    '[unknown_tag]raw[/unknown_tag]',
    '<script>const x = "[fusion_title]";</script>',
    '[[fusion_title size="2"]]',
    "[fusion_text]\n<p>before</p>[unknown-tag]x[/unknown-tag]\n[/fusion_text]",
    '[fusion_title size="2"]Unclosed',
    '[fusion_text][fusion_title]crossed[/fusion_text][/fusion_title]',
    '[fusion_title size="2]"]quote[/fusion_title]',
    '[fusion_title size="2]unclosed',
    '[[fusion_title]escaped body[/fusion_title]]',
    '<!-- unterminated [fusion_title]',
    '<pre>[fusion_title]opaque',
    str_repeat('[fusion_text]', 130) . str_repeat('[/fusion_text]', 130),
];
foreach ($fixtures as $fixture) {
    $p = LosslessDocument::parse($fixture, $allowed);
    check($p->serialize() === $fixture, 'Fixture failed exact reconstruction.');
}
foreach (array_slice($fixtures, 9) as $fixture) {
    $p = LosslessDocument::parse($fixture, $allowed);
    check(!$p->is_editable(), 'Malformed or ambiguous fixture remained editable.');
    rejected(fn() => $p->preview_attributes($p->hash(), []), 'Ambiguous preview allowed.');
}

$nested = LosslessDocument::parse('[fusion_text][fusion_text]X[/fusion_text][/fusion_text]', $allowed);
$tags = $nested->tokens();
check($tags[0]['pair'] === 4 && $tags[1]['pair'] === 3, 'Same-tag nesting failed.');
$single = LosslessDocument::parse('[fusion_imageframe image_id="1"]', $allowed, ['fusion_imageframe']);
check($single->is_editable() && $single->tokens()[0]['kind'] === 'single', 'Explicit bare standalone rule failed.');
$dup = LosslessDocument::parse('[fusion_title size="2" SIZE="3"]Title[/fusion_title]', $allowed);
rejected(fn() => $dup->preview_attributes($dup->hash(), [['offset'=>0, 'attribute'=>'size','value'=>'4']]), 'Duplicate source attributes accepted.');
$pos = LosslessDocument::parse('[fusion_title size="2" positional]Title[/fusion_title]', $allowed);
rejected(fn() => $pos->preview_attributes($pos->hash(), [['offset'=>0, 'attribute'=>'size','value'=>'4']]), 'Positional attributes accepted.');
$empty = LosslessDocument::parse('[fusion_title size=""]Title[/fusion_title]', $allowed);
check($empty->preview_attributes($empty->hash(), [['offset'=>0, 'attribute'=>'size','value'=>'3']]) === '[fusion_title size="3"]Title[/fusion_title]', 'Empty quoted attribute failed.');
$unquoted = LosslessDocument::parse('[fusion_title size=2]Title[/fusion_title]', $allowed);
check($unquoted->preview_attributes($unquoted->hash(), [['offset'=>0, 'attribute'=>'size','value'=>'3']]) === '[fusion_title size=3]Title[/fusion_title]', 'Unquoted replacement failed.');
rejected(fn() => $unquoted->preview_attributes($unquoted->hash(), [['offset'=>0, 'attribute'=>'size','value'=>'a b']]), 'Unsafe unquoted replacement accepted.');

$punct = '[third+party][fusion_title size="2"]Keep[/fusion_title][/third+party]';
$p = LosslessDocument::parse($punct, $allowed);
check($p->is_editable() && $p->serialize() === $punct, 'Punctuation in unknown tag not preserved.');
rejected(fn() => $p->preview_attributes($p->hash(), [['offset'=>strpos($punct, '[fusion_title'), 'attribute'=>'size','value'=>'3']]), 'Unknown punctuation wrapper was not protected.');
$unicode = '[外部][fusion_title size="2"]Keep[/fusion_title][/外部]';
$p = LosslessDocument::parse($unicode, $allowed);
check($p->serialize() === $unicode && $p->is_editable(), 'Unicode wrapper not preserved.');
rejected(fn() => $p->preview_attributes($p->hash(), [['offset'=>strpos($unicode, '[fusion_title'), 'attribute'=>'size','value'=>'3']]), 'Unknown Unicode wrapper was not protected.');

echo "Lossless source partition, fixtures, nesting, protected regions, and immutable attribute previews passed.\n";
