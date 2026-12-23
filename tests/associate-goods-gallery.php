<?php
// Local configuration change, preserving all existing OR location groups and field definitions.
if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='local')exit;
if(get_option('itmar_product_post')!=='goods')throw new RuntimeException('Unexpected product post type');
require_once WP_PLUGIN_DIR.'/secure-custom-fields/secure-custom-fields.php';acf()->init();
register_post_type('goods',['label'=>'商品','public'=>true,'show_in_rest'=>true,'supports'=>['title','editor','excerpt','thumbnail','custom-fields']]);
global $wpdb;
$parents=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT g.ID FROM {$wpdb->posts} f JOIN {$wpdb->posts} g ON f.post_parent=g.ID WHERE f.post_type=%s AND f.post_excerpt=%s AND g.post_title=%s AND g.post_status=%s",'acf-field','gallery','作品情報','publish'));
if(count($parents)!==1)throw new RuntimeException('Expected exactly one gallery group');
$group=acf_get_field_group((int)$parents[0]);$fields=acf_get_fields($group);
if(!$group||!$fields||!acf_get_field_type('gallery'))throw new RuntimeException('Gallery field is unavailable');
$original=$group['location'];$rule=[['param'=>'post_type','operator'=>'==','value'=>'goods']];
$changed=!in_array($rule,$original,true);
if($changed){
    $backup=WP_CONTENT_DIR.'/uploads/itmar-local-backups';wp_mkdir_p($backup);
    if(file_put_contents($backup.'/goods-gallery-location-'.gmdate('Ymd-His').'.json',wp_json_encode(['group_id'=>$group['ID'],'group_key'=>$group['key'],'location'=>$original],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))===false)throw new RuntimeException('Cannot save location backup');
    $group['location'][]=$rule;
    if(!acf_update_field_group($group))throw new RuntimeException('Cannot save location');
}
acf_flush_field_group_cache($group);
$saved=acf_get_field_group($group['ID']);
if(array_slice($saved['location'],0,count($original))!==$original||!in_array($rule,$saved['location'],true))throw new RuntimeException('Location preservation failed');
if(wp_json_encode(acf_get_fields($saved))!==wp_json_encode($fields))throw new RuntimeException('Field definitions changed');
if(!acf_get_field_group_visibility($saved,['post_type'=>'goods']))throw new RuntimeException('Group is not visible for goods');
if(!acf_get_field_group_visibility($saved,['post_type'=>'product']))throw new RuntimeException('Original product visibility lost');
echo wp_json_encode(['changed'=>$changed,'group'=>$saved['title'],'location'=>$saved['location'],'goods_visible'=>true,'original_product_visible'=>true,'field_definitions_unchanged'=>true],JSON_UNESCAPED_UNICODE)."\n";
