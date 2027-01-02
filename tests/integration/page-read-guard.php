<?php
// Run against the packaged plugin and the disposable registry fixture. Only
// perturb request-local caches. No lab loader or version-specific result filter.
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local' || wp_using_ext_object_cache()
    || home_url() !== 'http://127.0.0.1:8089' || !getenv('MCP_REGISTRY_PAGE_ID')) {
    throw new RuntimeException('Expected the isolated integration site without a shared cache.');
}
class Fusion_Data_PostMeta { const ROOT = '_fusion'; }

function expect_page_read($ok, $case) {
    if (!$ok) throw new RuntimeException('Page read guard failed for '.$case);
}

$id = (int)getenv('MCP_REGISTRY_PAGE_ID');
$originalUser = get_current_user_id();
$admin = get_user_by('login','ci-admin');
$editor = get_user_by('login','ci-editor');
wp_set_current_user($admin->ID);
$page = get_post($id);
$meta = get_post_meta($id);
$cached = wp_cache_get($id,'posts');
$postsPage = get_option('page_for_posts');
$allOptions = wp_load_alloptions();
expect_page_read($page instanceof WP_Post && $page->post_status === 'draft' && is_object($cached)
    && isset($meta['_fusion']) && $meta['_wp_page_template'] === ['100-width.php']
    && !isset($meta['_edit_lock']) && (int)$postsPage !== $id, 'fixture');

$execute = static fn($verb,$args) => wp_get_ability('classic-avada/'.$verb)->execute($args);
$denied = static fn($value) => is_wp_error($value) && $value->get_error_code() === 'classic_avada_unverified_page_read';
$calls = [];
$positive = static function ($verb,$args) use ($execute,$id,&$calls) {
    $result = $execute($verb,$args);
    expect_page_read(is_array($result) && $result['page_id'] === $id && $result['persisted'] === false, $verb);
    $calls[] = [$verb,$args,$result];
    return $result;
};

$target = ['page_id'=>$id];
$index = $positive('inspect-page',$target);
$offsets = array_column($index['items'],'offset','element');
$attributes = $positive('inspect-element-attributes',$target + ['offset'=>$offsets['fusion_builder_container']]);
expect_page_read($attributes['source_hash'] === $index['source_hash'] && count($attributes['attributes']) === 2, 'attributes');
$read = $target + ['ids'=>['layout']];
$options = $positive('get-page-options',$read);
expect_page_read($options['items'][0]['value'] === 'boxed' && $options['page_template'] === '100-width.php'
    && !$options['is_posts_page'], 'stored options');

$source = $target + ['source_hash'=>$index['source_hash']];
$previews = [
    'page-structure'=>['preview-page',$source,'operations',[
        ['op'=>'replace_text','target'=>$offsets['fusion_text'],'text'=>'<p>Revised text</p>'],
    ]],
    'page-attributes'=>['preview-element-attributes',$source,'edits',[
        ['offset'=>$attributes['offset'],'attribute'=>'padding_top_small','value'=>'15px'],
    ]],
    'page-options'=>['preview-page-options',$target + ['snapshot'=>$options['snapshot']],'changes',[
        ['id'=>'layout','value'=>'wide'],
    ]],
];
foreach ($previews as $kind=>[$verb,$args,$key,$ops]) {
    $preview = $positive($verb,$args + [$key=>$ops]);
    $proof = $target + ['kind'=>$kind,'operations'=>$ops,'receipt'=>$preview['receipt'],
        'before_hash'=>$preview['before_hash'] ?? $preview['snapshot'],
        'after_hash'=>$preview['after_hash'] ?? $preview['proposed_hash']];
    $result = $positive('verify-change-receipt',$proof);
    expect_page_read($result['kind'] === $kind && $result['verified'] && !$result['write_supported'], $kind);
}

$rejectRead = static function ($case) use ($execute,$read,$denied) {
    expect_page_read($denied($execute('get-page-options',$read)), $case);
};
$editorErrors = static function () use ($admin,$editor,$calls,$execute,$denied) {
    wp_set_current_user($editor->ID);
    try {
        expect_page_read(!current_user_can('manage_options'), 'limited account');
        $errors = [];
        foreach ($calls as [$verb,$args]) {
            $error = $execute($verb,$args);
            expect_page_read(is_wp_error($error) && !$denied($error), 'Editor refusal '.$verb);
            $errors[] = $error->get_error_code();
        }
        return $errors;
    } finally {
        wp_set_current_user($admin->ID);
    }
};
try {
    $permissions = $editorErrors();
    // An expired cached lock leaves source hashes and Page Options snapshots
    // valid. Every callback could otherwise succeed, including all three proofs.
    wp_cache_set($id,['_edit_lock'=>['100:'.$admin->ID]] + $meta,'post_meta');
    foreach ($calls as [$verb,$args]) {
        expect_page_read($denied($execute($verb,$args)), 'lock drift '.$verb.' '.($args['kind'] ?? ''));
    }
    expect_page_read($editorErrors() === $permissions, 'permission errors preserved');
    wp_cache_set($id,$meta,'post_meta');

    $wrong = clone $cached;
    $wrong->post_content .= ' discarded';
    wp_cache_set($id,$wrong,'posts');
    $rejectRead('stale body with same modification time');
    wp_cache_set($id,$cached,'posts');

    foreach ([
        'Page Options'=>['_fusion'=>[serialize(['layout'=>'wide'])]],
        'template'=>['_wp_page_template'=>['default']],
        'Builder'=>['fusion_builder_status'=>['inactive']],
        'duplicate'=>['fusion_builder_status'=>['active','active']],
    ] as $case=>$change) {
        wp_cache_set($id,$change + $meta,'post_meta');
        $rejectRead($case);
    }
    foreach (['_fusion','_wp_page_template'] as $key) {
        $missing = $meta;
        unset($missing[$key]);
        wp_cache_set($id,$missing,'post_meta');
        $rejectRead('missing '.$key);
    }
    wp_cache_set($id,$meta,'post_meta');

    // The aggregate map still agrees with storage. Only the keyed API used by
    // Page Options sees a different, well-formed layout.
    $override = static fn($value,$postId,$key) => $postId === $id && $key === '_fusion' ? [['layout'=>'wide']] : $value;
    add_filter('get_post_metadata',$override,PHP_INT_MAX,3);
    try {
        expect_page_read(get_post_meta($id) === $meta && get_post_meta($id,'_fusion',false) === [['layout'=>'wide']], 'keyed override');
        $rejectRead('keyed-only Page Options drift');
    } finally {
        remove_filter('get_post_metadata',$override,PHP_INT_MAX);
    }

    wp_cache_set('alloptions',['page_for_posts'=>(string)$id] + $allOptions,'options');
    expect_page_read((int)get_option('page_for_posts') === $id, 'cached posts page');
    $rejectRead('posts page drift');
} finally {
    wp_cache_set('alloptions',$allOptions,'options');
    wp_cache_set($id,$cached,'posts');
    wp_cache_set($id,$meta,'post_meta');
    wp_set_current_user($originalUser);
}

wp_set_current_user($admin->ID);
try {
    expect_page_read(get_option('page_for_posts') === $postsPage, 'restored posts page');
    foreach ($calls as [$verb,$args,$expected]) {
        $actual = $execute($verb,$args);
        expect_page_read(is_array($actual) && isset($actual['receipt']) === isset($expected['receipt']), 'restored '.$verb);
        // A new signature can expire one second later. The original receipts
        // must still verify successfully after restoring the warm caches.
        unset($actual['receipt'],$expected['receipt']);
        expect_page_read($actual === $expected, 'stable '.$verb);
    }
} finally {
    wp_set_current_user($originalUser);
}
echo "Packaged page read checks passed for seven abilities and three receipt kinds.\n";
