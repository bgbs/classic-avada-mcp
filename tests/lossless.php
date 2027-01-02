<?php
declare(strict_types=1);
require __DIR__ . '/../src/Avada/LosslessDocument.php';
require_once __DIR__ . '/../src/Avada/DynamicBindings.php';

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

// Append at the original byte boundary. A replacement can end exactly there.
$batch = "🌈 [[fusion_title]]\r\n[fusion_title future = 'keep me' size=2 \t\r\n]Hé[/fusion_title]"
    . '[fusion_button/][fusion_imageframe]' . "\n[fusion_button  /]";
$b = LosslessDocument::parse($batch, $allowed, ['fusion_imageframe']);
$start = strpos($batch, '[fusion_title future');
$compact = strpos($batch, '[fusion_button/]');
$add = static fn(int $at, string $name, string $value): array => [
    'offset' => $at, 'attribute' => $name, 'value' => $value, 'op' => 'add',
];
$edits = [
    $add($compact, 'size', 'small'),
    $add($start, 'color', 'rgba(10, 20, 30, .5)'),
    $add(strpos($batch, '[fusion_imageframe]'), 'image_id', '42'),
    ['op'=>'replace', 'offset'=>$start, 'attribute'=>'size', 'value'=>'4'],
    $add($compact, 'color', 'var(--awb-color1)'),
    $add(strpos($batch, '[fusion_button  /]'), 'color', '#abc'),
];
$want = "🌈 [[fusion_title]]\r\n[fusion_title future = 'keep me' size=4 color=\"rgba(10, 20, 30, .5)\" \t\r\n]Hé[/fusion_title]"
    . '[fusion_button size="small" color="var(--awb-color1)"/][fusion_imageframe image_id="42"]'
    . "\n" . '[fusion_button color="#abc"  /]';
check($b->preview_attributes($b->hash(), $edits, allowInsert: true) === $want, 'Insertion reordered or normalized surrounding source.');
check($b->serialize() === $batch, 'Insertions changed the original document.');
rejected(fn() => $b->preview_attributes($b->hash(), $edits), 'Insertion implicitly enabled.');
rejected(fn() => $b->preview_attributes(str_repeat('0', 64), $edits, true), 'Stale insertion allowed.');
foreach ([
    [['offset'=>$compact, 'attribute'=>'size', 'value'=>'small']],
    [['offset'=>$compact, 'attribute'=>'size', 'value'=>'small', 'op'=>'replace']],
    [['offset'=>$start, 'attribute'=>'size', 'value'=>'3', 'op'=>null]],
    [['offset'=>$start, 'attribute'=>'size', 'value'=>'3', 'op'=>'upsert']],
    [$add($start, 'size', '3')],
    [$add($compact, 'size', 'small'), $add($compact, 'size', 'large')],
    [$add($compact, 'image_id', '42')],
    [$add(strpos($batch, '[fusion_title]'), 'color', '#abc')],
    [$add(strpos($batch, '[/fusion_title]'), 'size', '2')],
] as $bad) {
    rejected(fn() => $b->preview_attributes($b->hash(), $bad, true), 'Invalid insertion request accepted.');
}
foreach (['', '" extra="x', "'", "\0", "x\ny", 'x\\y', '{{post_title}}', '%7Bpost_title%7D', '&#123;foo', '[title]', 'url(bad)'] as $value) {
    rejected(fn() => $b->preview_attributes($b->hash(), [$add($compact, 'color', $value)], true), 'Unsafe attribute add accepted.');
}
foreach ([$pos, $dup, $empty, LosslessDocument::parse('[fusion_title SIZE="2"]H[/fusion_title]', $allowed)] as $bad) {
    rejected(fn() => $bad->preview_attributes($bad->hash(), [$add(0, 'size', '4')], true), 'Existing or ambiguous attribute accepted.');
}
foreach (['[fusion_title positional]', '[fusion_title size="2" SIZE="3"]', "[fusion_title \0]", '[fusion_title size="2]"]'] as $tag) {
    $bad = LosslessDocument::parse($tag . 'H[/fusion_title]', $allowed);
    rejected(fn() => $bad->preview_attributes($bad->hash(), [$add(0, 'color', '#fff')], true), 'Insertion on ambiguous tag accepted.');
}
$badName = 'size="2" extra';
$bad = LosslessDocument::parse('[fusion_title]H[/fusion_title]', ['fusion_title'=>[$badName]]);
rejected(fn() => $bad->preview_attributes($bad->hash(), [$add(0, $badName, 'foo')], true), 'Unsafe schema name accepted.');
rejected(fn() => $doc->preview_attributes($doc->hash(), [
    $add(strpos($source, '[fusion_button size="small"]Do not touch'), 'color', '#fff')
], true), 'Insertion under unknown wrapper accepted.');

// Only the canonical, explicitly approved post-title binding may be inserted.
$binding = base64_encode('{"element_content":{"data":"post_title","include_context":"no"}}');
$bind = $add(0, 'dynamic_params', $binding);
$bindable = [
    'fusion_title'=>['size', 'dynamic_params'],
    'fusion_text'=>['dynamic_params'],
    'fusion_button'=>['dynamic_params'],
];
foreach (['fusion_title', 'fusion_text'] as $tag) {
    $raw = '[' . $tag . ']Fallback[/' . $tag . ']';
    $d = LosslessDocument::parse($raw, $bindable);
    $bound = '[' . $tag . ' dynamic_params="' . $binding . '"]Fallback[/' . $tag . ']';
    check($d->preview_attributes($d->hash(), [$bind], true) === $bound, 'Canonical binding changed original content.');
    rejected(fn() => $d->preview_attributes($d->hash(), [$bind]), 'Implicit dynamic insertion accepted.');
    $unapproved = LosslessDocument::parse($raw, $allowed);
    rejected(fn() => $unapproved->preview_attributes($unapproved->hash(), [$bind], true), 'Binding bypassed attribute allowlist.');
    foreach (['plain', rtrim($binding, '='), base64_encode('{"element_content":{"data":"post_content"}}')] as $value) {
        rejected(fn() => $d->preview_attributes($d->hash(), [$add(0, 'dynamic_params', $value)], true), 'Arbitrary binding accepted.');
    }
    $existing = LosslessDocument::parse($bound, $bindable);
    rejected(fn() => $existing->preview_attributes($existing->hash(), [$bind], true), 'Second binding accepted.');
    rejected(fn() => $existing->preview_attributes($existing->hash(), [
        ['offset'=>0, 'attribute'=>'dynamic_params', 'value'=>$binding]
    ], true), 'Existing binding was editable.');
}
foreach ([
    '[fusion_button]Go[/fusion_button]', '[fusion_text /]', '[fusion_text][fusion_title]H[/fusion_title][/fusion_text]',
    '[fusion_text][/fusion_text]', '[fusion_title title_link="yes"]H[/fusion_title]', '[fusion_text]{{dynamic}}[/fusion_text]',
] as $raw) {
    $d = LosslessDocument::parse($raw, $bindable);
    rejected(fn() => $d->preview_attributes($d->hash(), [$bind], true), 'Binding accepted outside an eligible title or text leaf.');
}
$raw = '[fusion_title size=2]Fallback[/fusion_title][fusion_title]Other[/fusion_title]';
$d = LosslessDocument::parse($raw, $bindable);
$style = ['offset'=>0, 'attribute'=>'size', 'value'=>'3'];
foreach ([[$bind, $style], [$style, $bind]] as $bad) {
    rejected(fn() => $d->preview_attributes($d->hash(), $bad, true), 'Mixed style and binding on a single target.');
}
check($d->preview_attributes($d->hash(), [$bind, $add(strpos($raw, '[fusion_title]'), 'size', '3')], true)
    === '[fusion_title size=2 dynamic_params="' . $binding . '"]Fallback[/fusion_title][fusion_title size="3"]Other[/fusion_title]',
    'Independent styling and binding changed unrelated bytes.');
foreach ([
    '[fusion_title DYNAMIC_PARAMS = "existing"]Fallback[/fusion_title]',
    '[fusion_text dynamic_data="existing"][fusion_title]Fallback[/fusion_title][/fusion_text]',
    "[fusion_text id=x\u{200B}dynamic_params=unsafe][fusion_title]Fallback[/fusion_title][/fusion_text]",
] as $raw) {
    $d = LosslessDocument::parse($raw, $bindable);
    rejected(fn() => $d->preview_attributes($d->hash(), [
        $add(strpos($raw, '[fusion_title'), 'size', '4')
    ], true), 'Edit in dynamic context accepted.');
}

echo "Lossless source partition, protected regions, replacements and explicit attribute insertions passed.\n";
