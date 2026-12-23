<?php
namespace Itmar\ShopifyClassPackage\Support;
if(!defined('ABSPATH'))exit;

/** Local media ownership and the ACF gallery boundary. Never deletes attachments. */
final class ProductImages {
    public static function gallery(int $postId): array {
        $value=function_exists('get_field')?get_field('gallery',$postId,false):null;
        if(!is_array($value))$value=get_post_meta($postId,'gallery',true);
        $ids=[];foreach(is_array($value)?$value:[]as$image){
            $id=is_array($image)?($image['ID']??$image['id']??0):$image;
            if(is_numeric($id)&&(int)$id>0)$ids[]=(int)$id;
        }
        return array_values(array_unique($ids));
    }
    private static function state(int $postId): array {
        return ['thumbnail'=>(int)get_post_thumbnail_id($postId),'gallery'=>self::gallery($postId)];
    }
    public static function canImport(int $postId): bool {
        $current=self::state($postId);$last=get_post_meta($postId,'_itmar_shopify_imported_images',true);
        return (!$current['thumbnail']&&!$current['gallery'])||(is_array($last)&&$current===$last);
    }
    public static function import(int $postId,array $images,string $domain,string $productId): void {
        if(!self::canImport($postId))return;
        if(!function_exists('media_sideload_image')){
            require_once ABSPATH.'wp-admin/includes/file.php';
            require_once ABSPATH.'wp-admin/includes/media.php';
            require_once ABSPATH.'wp-admin/includes/image.php';
        }
        $ids=[];
        foreach($images as$image){
            $url=(string)($image['url']??'');$host=strtolower((string)wp_parse_url($url,PHP_URL_HOST));
            if(wp_parse_url($url,PHP_URL_SCHEME)!=='https'||($host!=='cdn.shopify.com'&&!str_ends_with($host,'.shopifycdn.com')))throw new \RuntimeException('Invalid Shopify image host.');
            $source=hash('sha256',$domain.'|'.$productId.'|'.$url);
            $found=get_posts(['post_type'=>'attachment','post_status'=>'inherit','posts_per_page'=>1,'fields'=>'ids','meta_key'=>'_itmar_shopify_image_source','meta_value'=>$source]);
            $id=(int)($found[0]??0);
            if(!$id||!is_readable((string)get_attached_file($id))){
                $id=media_sideload_image($url,$postId,(string)($image['altText']??''),'id');
                if(is_wp_error($id))throw new \RuntimeException('Shopify image import failed: '.$id->get_error_message());
                update_post_meta($id,'_itmar_shopify_image_source',$source);
                update_post_meta($id,'_wp_attachment_image_alt',sanitize_text_field((string)($image['altText']??'')));
            }
            $ids[]=(int)$id;
        }
        $ids=array_values(array_unique($ids));$thumbnail=array_shift($ids)??0;
        // Downloads must all succeed before replacing the visible image references.
        if($thumbnail)set_post_thumbnail($postId,$thumbnail);else delete_post_thumbnail($postId);
        $fieldKey=null;
        if(function_exists('acf_get_field_groups'))foreach(acf_get_field_groups(['post_id'=>$postId])as$group){
            foreach(acf_get_fields($group)?:[]as$field)if(($field['name']??'')==='gallery'&&($field['type']??'')==='gallery'){$fieldKey=$field['key'];break 2;}
        }
        if($fieldKey&&function_exists('update_field'))update_field($fieldKey,$ids,$postId);
        else update_post_meta($postId,'gallery',$ids);
        update_post_meta($postId,'_itmar_shopify_imported_images',self::state($postId));
    }
}
