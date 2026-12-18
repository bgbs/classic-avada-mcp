<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

final class PageAccess {
    /** Read only. Do not call the vendor metadata getter: it can migrate data. */
    public static function get(int $id,bool $builder=false) {
        if (!is_user_logged_in() || !current_user_can('manage_options') || strtolower(get_template())!=='avada') {
            return new \WP_Error('avada_mcp_page_unavailable','Classic Avada administrator context required.');
        }
        $p=get_post($id);
        if (!$p instanceof \WP_Post || $p->post_type!=='page' || !in_array($p->post_status,['publish','draft','pending','private','future'],true) ||
            !current_user_can('read_post',$id) || !current_user_can('edit_post',$id)) {
            return new \WP_Error('avada_mcp_page_unavailable','No accessible editable page found.');
        }
        if ($builder && (!function_exists('fusion_builder_map') || get_post_meta($id,'fusion_builder_status',true)!=='active')) {
            return new \WP_Error('avada_mcp_page_unavailable','Active Classic Builder page required.');
        }
        // Honor the vendor role-manager override when it resolves a capability.
        // The native placeholder edit_ is not itself a WordPress capability.
        $cap=apply_filters('awb_role_manager_access_capability','edit_','page','page_options',$id);
        if (!is_string($cap) || $cap==='' || ($cap!=='edit_' && !current_user_can($cap,$id))) {
            return new \WP_Error('avada_mcp_page_unavailable','Avada role policy denies page options.');
        }
        return $p;
    }
}
