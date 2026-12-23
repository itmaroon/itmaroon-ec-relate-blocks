<?php
namespace Itmar\ShopifyClassPackage\Support;
if(!defined('ABSPATH'))exit;

/** Administrator-selected ACF/SCF image sources, scoped to the product post type. */
final class ProductImageFields {
    public const OPTION='itmar_shopify_image_fields';
    public static function available(string $type): array {
        if(!function_exists('acf_get_field_groups'))return [];
        $result=[];$posts=null;
        foreach(acf_get_field_groups()as$group){
            $visible=acf_get_field_group_visibility($group,['post_type'=>$type]);
            if(!$visible){
                $posts??=get_posts(['post_type'=>$type,'post_status'=>['publish','draft','pending','private'],'numberposts'=>-1,'fields'=>'ids']);
                foreach($posts as$id)if(acf_get_field_group_visibility($group,['post_type'=>$type,'post_id'=>$id])){$visible=true;break;}
            }
            if(!$visible)continue;
            $walk=static function($fields,$prefix='',$label='',$root=null,$path=[])use(&$walk,&$result){
                foreach($fields as$f){
                    $name=$prefix.($f['name']??'');$title=$label.($f['label']??$f['name']??'');
                    $nextPath=$root?array_merge($path,[['key'=>$f['key'],'name'=>$f['name']]]):[];
                    if(in_array($f['type']??'',['image','gallery'],true))$result[$f['key']]=['key'=>$f['key'],'name'=>$name,'label'=>$title,'type'=>$f['type'],'root'=>$root??$f['key'],'path'=>$nextPath];
                    if(($f['type']??'')==='group')$walk($f['sub_fields']??acf_get_fields($f)?:[],$name.'_',$title.' / ',$root??$f['key'],$nextPath);
                }
            };
            $walk(acf_get_fields($group)?:[],'',($group['title']??'').' / ');
        }
        return$result;
    }
    public static function selection(string $type,array $fields): array {
        $settings=get_option(self::OPTION,[]);
        if(is_array($settings)&&array_key_exists($type,$settings))return(array)$settings[$type];
        // Preserve existing installations until an administrator saves a selection.
        return array_keys(array_filter($fields,static fn($f)=>$f['name']==='gallery'));
    }
    public static function save(string $type,array $keys): void {
        $available=self::available($type);
        foreach($keys as$key)if(!is_string($key)||!isset($available[$key]))throw new \InvalidArgumentException('選択できない画像フィールドが含まれています。画面を再読み込みしてください。');
        $settings=get_option(self::OPTION,[]);$settings=is_array($settings)?$settings:[];
        $settings[$type]=array_values(array_unique($keys));update_option(self::OPTION,$settings,false);
    }
    public static function images(int $postId): array {
        $type=get_post_type($postId);$settings=get_option(self::OPTION,[]);
        if(!is_array($settings)||!array_key_exists($type,$settings))return ProductImages::gallery($postId);
        $fields=self::available($type);$ids=[];
        foreach((array)$settings[$type]as$key){
            if(!isset($fields[$key]))throw new \RuntimeException('送信対象の画像フィールドが見つかりません。EC連携設定で設定を確認してください。');
            $f=$fields[$key];$value=get_field($f['root'],$postId,false);
            foreach($f['path']as$part)$value=is_array($value)?($value[$part['key']]??$value[$part['name']]??null):null;
            if($value===null||$value===false)$value=get_post_meta($postId,$f['name'],true);
            $images=$f['type']==='image'?[$value]:(is_array($value)?$value:[]);
            foreach($images as$image){$id=is_array($image)?($image['ID']??$image['id']??0):$image;if(is_numeric($id)&&(int)$id>0)$ids[]=(int)$id;}
        }
        return array_values(array_unique($ids));
    }
}
