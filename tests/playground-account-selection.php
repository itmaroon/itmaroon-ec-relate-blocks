<?php
// Actual WordPress packaging tests with disposable templates; all DB edits roll back.
if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='local')exit;
use Itmar\ShopifyClassPackage\Infrastructure\Demo\{PlaygroundCommerce,PlaygroundExperience};
use Itmar\ShopifyClassPackage\Interface\Admin\PlaygroundPage;
use Itmar\ShowroomKit\{Commerce,Package};
wp_set_current_user(get_users(['role'=>'administrator','number'=>1])[0]->ID);
add_filter('pre_http_request',static fn()=>new WP_Error('offline','Network forbidden in account selection tests'),PHP_INT_MAX);
$checks=[];$check=static function($name,$ok)use(&$checks){if(!$ok)throw new RuntimeException($name);$checks[]=$name;};
$old=get_option('itmar_ec_development_source',[]);
$bundleHash=hash_file('sha256',PlaygroundExperience::development_path());
$choices=PlaygroundCommerce::account_templates();
$selected=['login'=>array_key_first($choices['login']),'register'=>array_key_first($choices['register'])];
$check('both form kinds offer template choices',is_string($selected['login'])&&is_string($selected['register']));
$resolved=PlaygroundCommerce::account_sources($selected);
$fails=static function($call){try{$call();}catch(Throwable $error){return true;}return false;};
$check('missing source does not silently use fixed slugs',$fails(static fn()=>PlaygroundCommerce::account_sources([])));
$check('wrong form type is rejected',$fails(static fn()=>PlaygroundCommerce::account_sources(['login'=>$selected['register'],'register'=>$selected['login']])));
$check('non-template sources are rejected',$fails(static fn()=>PlaygroundCommerce::account_sources(['login'=>'page|1','register'=>$selected['register']])));
$check('create validates selections before building a work',$fails(static fn()=>PlaygroundPage::create([])));
global $wpdb;
foreach([$wpdb->posts,$wpdb->options]as$table)if($wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$table))!=='InnoDB')throw new RuntimeException('Rollback support required');
$wpdb->query('START TRANSACTION');$ids=[];$archives=[];$originalPrecision=ini_get('serialize_precision');
try{
    $custom=[];$slugs=['login'=>'fixture-login-'.wp_generate_uuid4(),'register'=>'fixture-register-'.wp_generate_uuid4()];
    foreach(['login'=>'itmar/coustom-login','register'=>'itmar/member-register']as$kind=>$target){
        $marker='Selected '.$kind.' template fixture';
        $link=home_url('/'.$slugs[$kind==='login'?'register':'login'].'/');
        $walk=function($blocks)use(&$walk,$target,$marker,$link){foreach($blocks as&$block){
            if($block['blockName']===$target){
                $block['innerBlocks'][]=parse_blocks('<!-- wp:paragraph --><p><a href="'.esc_url($link).'">'.$marker.'</a></p><!-- /wp:paragraph -->')[0];
                array_splice($block['innerContent'],count($block['innerContent'])-1,0,[null]);
            }else $block['innerBlocks']=$walk($block['innerBlocks']);
        }unset($block);return $blocks;};
        $raw=serialize_blocks($walk(parse_blocks($resolved[$kind]['content'])));
        $id=wp_insert_post(wp_slash(['post_type'=>'wp_template','post_status'=>'draft','post_name'=>'page-'.$slugs[$kind],'post_title'=>$marker,'post_content'=>$raw]),true);
        if(is_wp_error($id))throw new RuntimeException($id->get_error_message());
        $ids[]=$id;$custom[$kind]='wp_template_post|'.$id;
    }
    $listed=PlaygroundCommerce::account_templates();
    $check('arbitrary named templates are offered by form type',isset($listed['login'][$custom['login']],$listed['register'][$custom['register']])&&!isset($listed['login'][$custom['register']]));
    update_option('itmar_ec_development_source',array_merge($old,['accountSources'=>$custom]),false);
    ob_start();(new PlaygroundPage())->render();$html=ob_get_clean();
    $check('both required selects restore saved choices',str_contains($html,'name="login_template" required')&&str_contains($html,'name="register_template" required')&&str_contains($html,'value="'.$custom['login'].'"  selected=')&&str_contains($html,'value="'.$custom['register'].'"  selected='));
    $archives=Commerce::account_works('Selection fixture only');
    foreach($archives as$kind=>$file){
        $package=Package::read($file);
        $check($kind.' package uses the selected custom template',str_contains($package['content'],'Selected '.$kind.' template fixture'));
        $check($kind.' links follow the selected companion template',str_contains($package['content'],$kind==='login'?'/ec-demo-register/':'/ec-demo-account/')&&!str_contains($package['content'],$slugs[$kind==='login'?'register':'login']));
        $check($kind.' package excludes the source header and animation',!array_intersect(['core/site-logo','itmar/falling'],$package['manifest']['blocks']));
    }
    foreach($archives as$file)unlink($file);$archives=[];
    ini_set('serialize_precision','17');
    $archives=Commerce::account_works('Explicit selection fixture',$selected);
    $check('export restores the web server precision setting',ini_get('serialize_precision')==='17');
    ini_set('serialize_precision','-1');
    foreach($archives as$kind=>$file)$check('explicit '.$kind.' selection overrides previous saved source',!str_contains(Package::read($file)['content'],'Selected '.$kind.' template fixture'));
    $check('web-generated accounts pass the Playground precision check',count($archives)===2);
    wp_set_current_user(0);
    $check('uneditable saved templates are rejected',$fails(static fn()=>PlaygroundCommerce::account_sources($custom)));
}finally{
    ini_set('serialize_precision',$originalPrecision);
    foreach($archives as$file)if(is_file($file))unlink($file);
    $wpdb->query('ROLLBACK');
    foreach($ids as$id)clean_post_cache($id);
    wp_cache_delete('itmar_ec_development_source','options');wp_cache_delete('alloptions','options');
    wp_set_current_user(get_users(['role'=>'administrator','number'=>1])[0]->ID);
}
$check('tests preserve saved configuration and existing playground',$old===get_option('itmar_ec_development_source',[])&&$bundleHash===hash_file('sha256',PlaygroundExperience::development_path()));
echo wp_json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
