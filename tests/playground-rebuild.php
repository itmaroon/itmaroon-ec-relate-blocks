<?php
// Exercise the EC-owned create workflow using the already selected local work.
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local') exit;
use Itmar\ShopifyClassPackage\Interface\Admin\PlaygroundPage;
use Itmar\ShopifyClassPackage\Infrastructure\Demo\PlaygroundExperience;
use Itmar\ShowroomKit\Package;
wp_set_current_user(get_users(['role'=>'administrator','number'=>1])[0]->ID);
add_filter('http_request_args',static function($args,$url){
    $ca=WP_CONTENT_DIR.'/uploads/certs/itmar-relay-ca.pem';
    if(wp_parse_url($url,PHP_URL_HOST)==='downloads.wordpress.org'&&is_readable($ca))$args['sslcertificates']=$ca;
    return $args;
},100,2);
$path=PlaygroundExperience::development_path();
$source=get_option('itmar_ec_development_source',[]);
$publications=serialize(get_option('itmar_showroom_publications'));
$post=get_post((int)($source['id']??0));
if(!$post||($source['type']??'')!=='wp_block')throw new RuntimeException('Expected an existing local EC pattern');
$before=hash('sha256',$post->post_content);
$zip=new ZipArchive();if($zip->open($path)!==true)throw new RuntimeException('Existing preview missing');
$temp=wp_tempnam();file_put_contents($temp,$zip->getFromName('content/work.zip'));$zip->close();
try{$work=Package::read($temp);}finally{unlink($temp);}
wp_mkdir_p(__DIR__.'/output');
$backup=__DIR__.'/output/playground-owner-before-'.gmdate('Ymd-His').'.bundle.zip';
if(!copy($path,$backup))throw new RuntimeException('Cannot back up preview');
try {
    PlaygroundPage::create(['source'=>$source['type'].'|'.$source['id'],'ec_dialog_source'=>$source['dialogSource']??'','title'=>$source['title'],'license'=>$work['manifest']['license'],'login_template'=>$source['accountSources']['login']??'','register_template'=>$source['accountSources']['register']??'']);
    if($before!==hash('sha256',get_post($post->ID)->post_content)||$publications!==serialize(get_option('itmar_showroom_publications')))throw new RuntimeException('Source or publication changed');
    $zip=new ZipArchive();if($zip->open($path)!==true)throw new RuntimeException('New preview missing');
    $manifest=json_decode($zip->getFromName('manifest.json'),true,512,JSON_THROW_ON_ERROR);
    foreach($manifest['files'] as $name=>$info){$bytes=$zip->getFromName($name);if(strlen($bytes)!==$info['bytes']||hash('sha256',$bytes)!==$info['sha256'])throw new RuntimeException('Invalid bundle hash');}
    $nested=wp_tempnam();
    $entry=null;foreach(array_keys($manifest['files'])as$name)if(str_starts_with($name,'plugins/itmaroon-ec-relate-blocks.'))$entry=$name;
    if(!$entry)throw new RuntimeException('EC dependency missing');
    file_put_contents($nested,$zip->getFromName($entry));$zip->close();
    $plugin=new ZipArchive();$plugin->open($nested);
    foreach(['Infrastructure/Demo/PlaygroundCommerce.php','Infrastructure/Demo/PlaygroundExperience.php','Interface/Admin/PlaygroundPage.php']as$file)if($plugin->locateName('itmaroon-ec-relate-blocks/shopify-class-package/src/'.$file)===false)throw new RuntimeException('New EC generation code was not packaged');
    $plugin->close();unlink($nested);
    echo wp_json_encode(['ec_owned_creation'=>true,'bundle_integrity'=>true,'new_ec_classes_packaged'=>true,'source_pattern_and_publications_unchanged'=>true],JSON_PRETTY_PRINT).PHP_EOL;
} catch(Throwable $error) {
    copy($backup,$path);update_option('itmar_ec_development_source',$source,false);
    throw $error;
}
