<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

final class BuilderAccess {
    private const TYPES=['layouts'=>'fusion_tb_layout','layout_sections'=>'fusion_tb_section',
        'forms'=>'fusion_form','off_canvas'=>'awb_off_canvas','library'=>'fusion_element',
        'templates'=>'fusion_template','mega_menus'=>'fusion_element','post_cards'=>'fusion_element'];

    public static function authorized():bool{
        return is_user_logged_in()&&current_user_can('manage_options')&&strtolower(get_template())==='avada';
    }
    public static function families():array{return array_keys(self::TYPES);}
    public static function type(string $family):?string{return self::TYPES[$family]??null;}
    public static function error(string $message):\WP_Error{return new \WP_Error('avada_mcp_builder_unavailable',$message);}

    public static function post(string $family,int $id){
        if(!self::authorized()||!isset(self::TYPES[$family])||!post_type_exists(self::TYPES[$family])){
            return self::error('Native builder family unavailable.');
        }
        $p=get_post($id);
        if(!$p instanceof \WP_Post||$p->post_type!==self::TYPES[$family]||
            !in_array($p->post_status,['publish','draft','pending','private','future'],true)||
            !current_user_can('read_post',$id)||!current_user_can('edit_post',$id)){
            return self::error('No authorized builder object found.');
        }
        if($family==='post_cards'&&(!function_exists('fusion_is_post_card')||!fusion_is_post_card($id))){
            return self::error('Native Post Card classification failed.');
        }
        if($family==='mega_menus'&&(!taxonomy_exists('element_category')||!has_term('mega_menus','element_category',$id))){
            return self::error('Native Mega Menu classification failed.');
        }
        $cap=apply_filters('awb_role_manager_access_capability','edit_',$p->post_type,'page_options',$id);
        if(!is_string($cap)||$cap===''||($cap!=='edit_'&&!current_user_can($cap,$id))){
            return self::error('Avada role policy denies this object.');
        }
        return $p;
    }

    /** Do not invoke legacy metadata migration or expose arbitrary raw metadata. */
    public static function metadata(int $id,string $key){
        $rows=get_post_meta($id,$key,false);
        if(!is_array($rows)||count($rows)>1||(count($rows)===1&&!is_array($rows[0]))){
            return self::error('Duplicate or unsupported native metadata representation.');
        }
        return $rows[0]??[];
    }

    public static function positive_id($value):?int{
        if(is_int($value)&&$value>0){return $value;}
        if(is_string($value)&&preg_match('/^[1-9][0-9]{0,14}$/D',$value)){return (int)$value;}
        return null;
    }
}
