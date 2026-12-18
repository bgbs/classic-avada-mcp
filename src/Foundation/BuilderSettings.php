<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

/** Stored form/off-canvas overrides only. No arbitrary metadata, emails,
 * submission records, integration endpoints, HTTP headers, or execution. */
final class BuilderSettings {
    private const YESNO=['enum',['yes','no']];
    private const ONOFF=['enum',['0','1']];
    private const OFF_CANVAS=[
        'type'=>['enum',['popup','sliding-bar']], 'off_canvas_state'=>['enum',['closed','opened']],
        'position'=>['enum',['top','right','bottom','left']], 'transition'=>['enum',['overlap','push']],
        'width'=>['dimension'],'height'=>['enum',['fit','full','custom']],'custom_height'=>['dimension'],'sb_height'=>['dimension'],
        'horizontal_position'=>['enum',['flex-start','center','flex-end']],
        'vertical_position'=>['enum',['flex-start','center','flex-end']],
        'content_layout'=>['enum',['column','row','block']],
        'align_content'=>['enum',['flex-start','center','flex-end','space-between','space-around','space-evenly']],
        'valign_content'=>['enum',['flex-start','center','flex-end','stretch']],
        'content_wrap'=>['enum',['wrap','nowrap']],
        'background_color'=>['color'],'border_color'=>['color'],'overlay_background_color'=>['color'],
        'margin'=>['spacing'],'padding'=>['spacing'],'border_radius'=>['spacing'],'border_width'=>['spacing'],
        'overlay'=>self::YESNO,'overlay_page_scrollbar'=>self::YESNO,
        'overlay_close_on_click'=>self::YESNO,'close_on_anchor_click'=>self::YESNO,'close_on_esc'=>self::YESNO,'close_button'=>self::YESNO,
        'close_button_color'=>['color'],'close_button_color_hover'=>['color'],
        'conditions_enabled'=>self::YESNO,
        'layout_conditions'=>['opaque_conditions'],
        'on_page_load'=>self::YESNO,'time_on_page'=>self::YESNO,'time_on_page_duration'=>['integer',0,86400],
        'on_scroll'=>self::YESNO,'scroll_direction'=>['enum',['up','down']],'scroll_to'=>['enum',['position','element']],
        'scroll_position'=>['dimension'],'on_click'=>self::YESNO,'exit_intent'=>self::YESNO,
        'after_inactivity'=>self::YESNO,'inactivity_duration'=>['integer',0,86400],
        'frequency'=>['enum',['forever','close','once','xtimes','session','day','week','month','xdays']],
        'frequency_xdays'=>['integer',1,3650],'frequency_xtimes'=>['integer',1,10000],
        'after_x_page_views'=>self::YESNO,'number_of_page_views'=>['integer',1,10000],
        'after_x_sessions'=>self::YESNO,'number_of_sessions'=>['integer',1,10000],
        'users'=>['enum',['all','logged-in','logged-out']],
        'device'=>['list',['desktop','tablet','mobile']],
    ];
    private const FORM=[
        'label_position'=>['enum',['above','below']],
        'form_input_height'=>['dimension'],'form_font_size'=>['dimension'],
        'form_bg_color'=>['color'],'form_text_color'=>['color'],'form_label_color'=>['color'],
        'form_placeholder_color'=>['color'],'form_border_color'=>['color'],'form_focus_border_color'=>['color'],
        'form_border_width'=>['spacing'],'field_margin'=>['spacing'],'form_border_radius'=>['integer',0,50],
        'steps_nav'=>['enum',['none','timeline','progress_bar']],
        'step_type'=>['enum',['above','below']],
        'form_confirmation_type'=>['list',['message','redirect','reload']],
        'redirect_timeout'=>['integer',0,5000,100],
        'member_only_form'=>['enum',['0','1','yes','no']],'form_type'=>['enum',['ajax','post','database','email','database_email','url']],
        'method'=>['enum',['post','get']],
        'form_actions'=>['list',['database','email','url','mailchimp','hubspot','off-canvas','login','register','lost_password','reset_password']],
        'notifications_enabled'=>self::ONOFF,'notifications'=>['notification_summary'],
        'privacy_store_ip_ua'=>self::YESNO,
    ];
    public static function families():array{return ['forms','off_canvas'];}
    private function specs(string $family):array{return match($family){'forms'=>self::FORM,'off_canvas'=>self::OFF_CANVAS,default=>[]};}
    private function state(string $family,int $id){
        $specs=$this->specs($family);
        if($specs===[]){return BuilderAccess::error('Settings family unsupported.');}
        $p=BuilderAccess::post($family,$id);if(is_wp_error($p)){return $p;}
        if(!class_exists('Fusion_Data_PostMeta')||\Fusion_Data_PostMeta::ROOT!=='_fusion'){return BuilderAccess::error('Native metadata API unavailable.');}
        $meta=BuilderAccess::metadata($id,'_fusion');if(is_wp_error($meta)){return $meta;}
        $items=[];
        foreach($specs as $key=>$spec){
            $present=array_key_exists($key,$meta);$value=$present?$this->project($spec,$meta[$key]):null;
            $items[$key]=['id'=>$key,'type'=>$spec[0],'source'=>$present?'stored':'unset',
                'value'=>$value,'value_available'=>!$present||$value!==null,
                'value_reason'=>$present&&$value===null?'stored_representation_unsupported':($present?'interpretable':'unset'),
                'stored_value_type'=>$present?get_debug_type($meta[$key]):null,
                'preview_supported'=>(!$present||$value!==null)&&$this->can_preview($family,$key,$spec)];
            if(in_array($spec[0],['enum','list'],true)){$items[$key]['choices']=$spec[1];}
            if($spec[0]==='integer'){$items[$key]['bounds']=['min'=>$spec[1],'max'=>$spec[2],'step'=>$spec[3]??1];}
        }
        // Protect the full stored settings state (including unexposed values)
        // without returning raw metadata, endpoints or notification recipients.
        $fingerprint=$this->fingerprint($meta);
        if($fingerprint===null){return BuilderAccess::error('Unsupported nested metadata.');}
        $snapshot=ChangeReceipt::snapshot('builder-settings',[$family,$id,$p->post_status,$p->post_modified_gmt,hash('sha256',$p->post_content),$fingerprint]);
        return ['items'=>$items,'snapshot'=>$snapshot,'specs'=>$specs];
    }

    private function fingerprint(array $value):?string{
        $count=0;$walk=function($v,$depth) use (&$walk,&$count){
            if(++$count>10000||$depth>16){return false;}
            if(is_array($v)){foreach($v as $x){if(!$walk($x,$depth+1)){return false;}}return true;}
            return $v===null||is_scalar($v);
        };
        if(!$walk($value,0)){return null;}
        $encoded=json_encode($value,JSON_INVALID_UTF8_SUBSTITUTE|JSON_PARTIAL_OUTPUT_ON_ERROR);
        return is_string($encoded)&&strlen($encoded)<=1000000?hash_hmac('sha256',$encoded,wp_salt('auth')):null;
    }

    private function can_preview(string $family,string $key,array $spec):bool{
        // Privacy, auth, actions and notifications are deliberately report-only.
        if($family==='forms'&&in_array($key,['form_type','method','form_actions','member_only_form','notifications_enabled','notifications','privacy_store_ip_ua','form_confirmation_type'],true)){return false;}
        return in_array($spec[0],['enum','integer','color','dimension'],true);
    }
    private function project(array $spec,$v){
        if(in_array($v,['','default'],true)){return $v;}
        if($spec[0]==='enum'){return is_scalar($v)&&in_array((string)$v,$spec[1],true)?(string)$v:null;}
        if($spec[0]==='integer'){
            if(!(is_int($v)||(is_string($v)&&preg_match('/^[0-9]{1,8}$/D',$v)))){return null;}
            $n=(int)$v;
            return $n>=$spec[1]&&$n<=$spec[2]&&($n-$spec[1])%($spec[3]??1)===0?$v:null;
        }
        if($spec[0]==='color'){return SchemaProjection::color($v)?$v:null;}
        if($spec[0]==='dimension'){return SchemaProjection::dimension($v)?$v:null;}
        if($spec[0]==='spacing'){
            if(!is_array($v)||count($v)>8||$v===[]){return null;}
            foreach($v as $k=>$x){if(!in_array($k,['top','right','bottom','left','top_left','top_right','bottom_left','bottom_right'],true)||($x!==''&&!SchemaProjection::dimension($x))){return null;}}
            return $v;
        }
        if($spec[0]==='list'){
            $items=is_array($v)?$v:[$v];
            return array_is_list($items)&&count($items)<=20&&count(array_filter($items,static fn($x)=>is_string($x)&&in_array($x,$spec[1],true)))===count($items)?$items:null;
        }
        if($spec[0]==='notification_summary'){
            // Builder 3.17.3 reads notifications from arrays or JSON strings.
            // Decode only bounded JSON; never return recipients/message fields.
            if(is_string($v)){
                if(strlen($v)>1000000){return null;}
                $v=json_decode($v,true,16);
            }
            if(!is_array($v)||!array_is_list($v)||count($v)>100){return null;}
            $count=0;$enabled=0;
            foreach($v as $row){if(!is_array($row)){return null;}$count++;if(in_array($row['notification_status']??null,['1',1,true],true)){$enabled++;}}
            return ['count'=>$count,'explicitly_enabled_count'=>$enabled,'recipient_and_message_data_omitted'=>true];
        }
        if($spec[0]==='opaque_conditions'){
            return is_array($v)?['stored_items'=>count($v),'raw_rules_omitted'=>true]:['stored'=>is_string($v)&&$v!=='','raw_rules_omitted'=>true];
        }
        return null;
    }
    public function read(string $family,int $id){
        $s=$this->state($family,$id);if(is_wp_error($s)){return $s;}
        return ['family'=>$family,'object_id'=>$id,'snapshot'=>$s['snapshot'],'items'=>array_values($s['items']),
            'value_semantics'=>'stored_overrides_only','persisted'=>false];
    }
    public function preview(string $family,int $id,string $snapshot,array $changes){
        $s=$this->state($family,$id);if(is_wp_error($s)){return $s;}
        if(!hash_equals($s['snapshot'],$snapshot)||!array_is_list($changes)||$changes===[]||count($changes)>20){return BuilderAccess::error('Stale or invalid settings preview.');}
        $out=[];$seen=[];
        foreach($changes as $c){
            if(!is_array($c)||array_diff(array_keys($c),['id','value','reset'])!==[]){return BuilderAccess::error('Invalid setting change.');}
            $key=$c['id']??null;$reset=$c['reset']??false;
            if(!is_string($key)||!isset($s['items'][$key])||isset($seen[$key])||!is_bool($reset)||($reset===array_key_exists('value',$c))){return BuilderAccess::error('Specify a unique setting and value or reset.');}
            $old=$s['items'][$key];
            if(!$old['preview_supported']||!$old['value_available']){return BuilderAccess::error('Setting is report-only or stored in an unsupported format.');}
            $seen[$key]=true;$value=$reset?null:($c['value']??null);
            if(!$reset&&(!is_string($value)||in_array($value,['','default'],true)||$this->project($s['specs'][$key],$value)===null)){return BuilderAccess::error('Value outside reviewed setting bounds.');}
            $out[]=['id'=>$key,'before'=>$old['value'],'after'=>$value,'operation'=>$reset?'remove_override':'set_override'];
        }
        return ['family'=>$family,'object_id'=>$id,'snapshot'=>$snapshot,'changes'=>$out,
            'persisted'=>false,'requires_native_dependency_validation'=>true];
    }
}
