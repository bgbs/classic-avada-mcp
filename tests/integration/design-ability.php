<?php
// Disposable CI only: actual WordPress input preparation, synthetic schema.
function design_check($condition,$message){
    if(!$condition){throw new RuntimeException($message);}
}
wp_set_current_user(get_user_by('login','ci-admin')->ID);
$stored=['responsive'=>'1','mobile_zoom'=>'on','site_width'=>'1200px','unrelated_fixture'=>'keep'];
update_option('fusion_options',$stored);
$read=wp_get_ability('classic-avada/get-global-design');
$preview=wp_get_ability('classic-avada/preview-global-design');
$r=$read->execute(['ids'=>['responsive','mobile_zoom','site_width']]);
design_check(is_array($r)&&count($r['items'])===3,'Synthetic native schema unavailable.');
foreach([false,0,0.0,'0','off','no',true,1,1.0,'1','on','yes'] as $v){
    $expected=in_array($v,[false,0,0.0,'0','off','no'],true)?'0':'1';
    $p=$preview->execute(['snapshot'=>$r['snapshot'],'changes'=>[
        ['id'=>'responsive','value'=>$v],['id'=>'mobile_zoom','value'=>$v]
    ]]);
    design_check(is_array($p)&&$p['changes'][0]['after']===$expected&&$p['changes'][1]['after']===$expected&&!$p['persisted'],
        'Real WP ability rejected supported Boolean alias or returned wrong normalization: '.json_encode($v));
}
foreach([0.5,2,-1,'0.0','1.0','maybe'] as $v){
    foreach(['responsive','mobile_zoom'] as $id){
        design_check(is_wp_error($preview->execute(['snapshot'=>$r['snapshot'],'changes'=>[['id'=>$id,'value'=>$v]]])),
            'Real WP ability accepted unsupported Boolean: '.json_encode($v));
    }
}
design_check(get_option('fusion_options')===$stored,'Ability preview changed actual stored options.');
echo "Real WordPress ability switch aliases, numeric input preparation and non-mutation passed.\n";
