<?php
/** Offline checks of the actual SQL projection and decision logic. No site or login required. */
declare(strict_types=1);

use AvadaMcp\Tools\HostedPreflight;

if (PHP_SAPI !== 'cli' || defined('ABSPATH')) {
    exit(1);
}
require_once dirname(__DIR__,2).'/tools/HostedPreflight.php';
function expect_preflight(bool $ok): void {
    if (!$ok) {
        throw new RuntimeException('Hosted preflight contract failed.');
    }
}

$input = ['origin'=>'https://example.invalid','blog_id'=>1,'user_id'=>7,'page_id'=>11];
$valid = new ReflectionMethod(HostedPreflight::class, 'validInput');
expect_preflight($valid->invoke(null,$input));
expect_preflight($valid->invoke(null,['origin'=>'http://127.0.0.1:8123']+$input));
expect_preflight($valid->invoke(null,['page_id'=>null]+$input));
foreach (['http://example.invalid','https://example.invalid/','https://example.invalid:443',
    'https://foo@example.invalid','https://example.invalid?a','https://example.invalid#b',
    'https://127.0.0.1','https://example.localhost','http://localhost:8123',
    'http://127.0.0.1:65536','http://127.0.0.1:1023'] as $origin) {
    expect_preflight(!$valid->invoke(null,['origin'=>$origin]+$input));
}
foreach ([['user_id'=>0],['user_id'=>'7'],['blog_id'=>false],['page_id'=>-3],
    ['page_id'=>true],['page_id'=>[11]],['other'=>true]] as $invalid) {
    expect_preflight(!$valid->invoke(null,$invalid+$input));
}
expect_preflight(HostedPreflight::run($input)['decision']==='blocked');
expect_preflight(!HostedPreflight::failure()['authorized']);

$hash = hash('sha256','private-approval');
$marker = '_classic_avada_mcp_draft_v1_'.hash('sha256','1:'.$hash);
$record = ['state'=>'completed','reason'=>'verified','owner'=>7,'post_id'=>11,'plan_hash'=>$hash];
$plugins = ['classic-avada-mcp/avada-mcp.php', 'fusion-builder/fusion-builder.php',
    'fusion-core/fusion-core.php', 'mcp-adapter/mcp-adapter.php'];
$fixtures = [
    'options'=>[
        ['option_name'=>'home','v'=>$input['origin']], ['option_name'=>'siteurl','v'=>$input['origin']],
        ['option_name'=>'template','v'=>'Avada'], ['option_name'=>'stylesheet','v'=>'Avada'],
        ['option_name'=>'active_plugins','v'=>serialize(array_reverse($plugins))],
    ],
    'tables'=>[['n'=>'p_posts','e'=>'InnoDB'],['n'=>'p_postmeta','e'=>'InnoDB'],['n'=>'p_options','e'=>'InnoDB']],
    'index'=>[['present'=>1]],
    'draft'=>[['ID'=>11]],
    'metadata'=>[
        ['meta_key'=>'_classic_avada_mcp_draft_operation','v'=>$marker],
        ['meta_key'=>'fusion_builder_status','v'=>'active'],
        ['meta_key'=>'_wp_page_template','v'=>'100-width.php'],
        ['meta_key'=>'_fusion','v'=>serialize(['layout'=>'private-value'])],
    ],
    'ledger'=>[['v'=>json_encode($record),'autoload'=>'no']],
    'version'=>[['v'=>'1','autoload'=>'off']],
    'revisions'=>[['ordinary'=>1,'same_bytes'=>1]],
];

function inspect_preflight(array $rows, array $input): array {
    $seen = [];
    $query = static function (string $sql) use ($rows,&$seen): array {
        expect_preflight(str_starts_with($sql,'SELECT ') && !str_contains($sql,';')
            && (bool)preg_match('/ LIMIT [0-9]+$/D',$sql) && !str_contains($sql,'FOR UPDATE'));
        $key = match (true) {
            str_contains($sql,'SELECT option_name,')=>'options',
            str_contains($sql,'information_schema.TABLES')=>'tables',
            str_contains($sql,'information_schema.STATISTICS')=>'index',
            str_contains($sql,'SELECT ID FROM p_posts')=>'draft',
            str_contains($sql,'SELECT meta_key,')=>'metadata',
            str_contains($sql,"option_name='_classic_avada_mcp_draft_v1_")=>'ledger',
            str_contains($sql,"option_name='_classic_avada_edit_version_11'")=>'version',
            str_contains($sql,'FROM p_posts r JOIN p_posts')=>'revisions',
        };
        if ($key==='draft') {
            foreach (['ID=11','post_author=7',"post_status='draft'","post_type='page'",'post_parent=0',
                "post_password=''","OCTET_LENGTH(post_content) BETWEEN 1 AND 131072"] as $clause) {
                expect_preflight(str_contains($sql,$clause));
            }
        }
        $seen[] = $key;
        return $rows[$key];
    };
    $audit = new HostedPreflight();
    (new ReflectionMethod($audit,'storage'))->invoke($audit,$input,$query,'p_');
    $report = (new ReflectionMethod($audit,'report'))->invoke($audit);
    expect_preflight($report['authorized']===false && in_array('owner_approval',$report['unverified'],true));
    expect_preflight(!preg_match('~invalid|private|\.php|/|:/{2}|[0-9]{2,}~',json_encode($report)));
    return [$report,$seen];
}

[$result,$queries] = inspect_preflight($fixtures,$input);
expect_preflight($result['decision']==='unverified' && $queries===array_keys($fixtures));
[$site,$queries] = inspect_preflight($fixtures,['page_id'=>null]+$input);
expect_preflight(in_array('no_selected_fixture',$site['unverified'],true) && !in_array('draft',$queries,true));
$cases = [
    ['stored_origins','options',0,'v','https://elsewhere.invalid'],
    ['stored_origins','options',1,'v','https://elsewhere.invalid'],
    ['parent_theme','options',2,'v','unknown'],
    ['active_plugins','options',4,'v',serialize([...$plugins,'private/other.php'])],
    ['transactional_tables','tables',1,'e','MyISAM'],
    ['completed_creation','metadata',0,'v',"' OR TRUE"],
    ['active_builder','metadata',1,'v','inactive'],
    ['full_width_template','metadata',2,'v','default'],
    ['page_options','metadata',3,'v','invalid'],
    ['completed_creation','ledger',0,'autoload','yes'],
    ['version_and_inverse_room','version',0,'v','0'],
    ['version_and_inverse_room','version',0,'v','999999998'],
    ['version_and_inverse_room','version',0,'autoload','yes'],
    ['ordinary_revision_baseline','revisions',0,'ordinary',0],
    ['ordinary_revision_baseline','revisions',0,'same_bytes',0],
];
foreach (['state'=>'pending','owner'=>9,'post_id'=>22,'reason'=>'unknown','plan_hash'=>str_repeat('1',64)] as $key=>$value) {
    $cases[] = ['completed_creation','ledger',0,'v',json_encode([$key=>$value]+$record)];
}
foreach ($cases as [$code,$section,$row,$key,$value]) {
    $data = $fixtures;
    $data[$section][$row][$key] = $value;
    [$result,$queries] = inspect_preflight($data,$input);
    expect_preflight($result['decision']==='blocked' && in_array($code,$result['blocked'],true));
    if ($code==='stored_origins') {
        expect_preflight($queries===['options']);
    }
    if ($section==='metadata' && $row===0) {
        expect_preflight(!in_array('ledger',$queries,true));
    }
}
foreach ([
    ['owned_unpublished_draft','draft',[]], ['unique_option_name','index',[]],
    ['completed_creation','ledger',[]], ['version_and_inverse_room','version',[]],
    ['ordinary_revision_baseline','revisions',[]],
    ['no_editor_lock','metadata',[...$fixtures['metadata'],['meta_key'=>'_edit_lock','v'=>null]]],
    ['active_builder','metadata',[...$fixtures['metadata'],$fixtures['metadata'][1]]],
    ['revision_slots_for_edit_and_inverse','revisions',array_fill(0,31,$fixtures['revisions'][0])],
] as [$code,$section,$rows]) {
    [$result,$queries] = inspect_preflight([$section=>$rows]+$fixtures,$input);
    expect_preflight(in_array($code,$result['blocked'],true));
    if ($section==='draft') {
        expect_preflight(!in_array('metadata',$queries,true));
    }
}
echo "Hosted preflight target, SQL bounds, redaction and refusal checks passed.\n";
