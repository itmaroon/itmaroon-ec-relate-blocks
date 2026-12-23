<?php
namespace Itmar\ShopifyClassPackage\Infrastructure\Demo;
use Itmar\ShowroomKit\{Bundle, Commerce, Content, Exporter, Package, Publications, Support};
if(!defined('ABSPATH'))exit;

/** EC introduction entry, independent of the showroom post type. */
final class PlaygroundExperience {
    public static function init(): void {add_action('template_redirect',[self::class,'serve'],-1);}
    public static function development_path(): string {
        return wp_upload_dir()['basedir'].'/itmar-showroom-development/ec-local.bundle.zip';
    }
    public static function save_development(string $work, array $source, string $title): void {
        if(!Bundle::development_allowed())Support::fail('EC開発用Playgroundはローカル環境の管理者のみ作成できます。');
        $package=Package::read($work);
        if(!Commerce::contains($package['content']))Support::fail('商品ブロックを含むECパターンを選択してください。');
        if(!in_array('itmar/product-block',$package['manifest']['blocks'],true)||!in_array('itmar/cart-block',$package['manifest']['blocks'],true))Support::fail('商品ブロックとカートブロックを含むパターンを選択してください。');
        $bundle=Bundle::create($work,'fictional',true,$source['accountSources']??null);$temp=null;
        try{
            $path=self::development_path();$dir=dirname($path);
            if(!wp_mkdir_p($dir)||is_link($path))Support::fail('EC開発用Bundleの保存先を確認してください。');
            $temp=tempnam($dir,'.ec-');
            if(!$temp||!copy($bundle,$temp))Support::fail('EC開発用Bundleを保存できません。');
            $zip=new \ZipArchive();if($zip->open($temp)!==true)Support::fail('EC開発用Bundleを確認できません。');
            $manifest=Support::decode($zip->getFromName('manifest.json'));
            $blueprint=Support::decode($zip->getFromName('blueprint.json'));$zip->close();
            if(empty($manifest['developmentOnly'])||!isset($manifest['files']['runtime/commerce-guard.php'])||($blueprint['features']['networking']??true)!==false)Support::fail('分離されたEC開発用Bundleではありません。');
            if(!rename($temp,$path))Support::fail('EC開発用Bundleを更新できません。');$temp=null;
            update_option('itmar_ec_development_source',array_merge($source,['title'=>sanitize_text_field($title),'updated'=>gmdate('c'),'bundleSha256'=>hash_file('sha256',$path)]),false);
        }finally{if($temp&&is_file($temp))unlink($temp);unlink($bundle);}
    }
    public static function serve(): void {
        if(!isset($_GET['isk_ec_kit'])&&!isset($_GET['isk_ec_experience'])&&!isset($_GET['isk_ec_asset']))return;
        if(!class_exists(Bundle::class))wp_die('EC体験にはITMAR Showroom Kitを有効にしてください。','EC体験',['response'=>503]);
        if(isset($_GET['isk_ec_kit']))Support::download(Bundle::plugin_zip(),'itmar-showroom-kit-'.ITMAR_SHOWROOM_KIT_VERSION.'.zip');
        if(!isset($_GET['isk_ec_experience'])&&!isset($_GET['isk_ec_asset']))return;
        $intro=get_permalink((int)get_option('itmar_ec_intro_page',681));
        $guide_id=(int)get_option('itmar_ec_tutorial_page');
        $tutorial=$guide_id>0?get_permalink($guide_id):'';
        $publication=(string)get_option('itmar_ec_experience_publication','');
        $local=wp_get_environment_type()==='local'&&is_file(self::development_path());
        if($publication!==''&&!$local){
            $item=Publications::get($publication);
            $file=wp_upload_dir()['basedir'].'/itmar-showroom-bundles/'.$publication.'.bundle.zip';
            if(!is_file($file))wp_die('体験データを確認できません。','EC体験',['response'=>503]);
            $zip=new \ZipArchive();
            if($zip->open($file)!==true)wp_die('体験データを確認できません。');
            $info=json_decode((string)$zip->getFromName('manifest.json'),true);
            $blueprint=json_decode((string)$zip->getFromName('blueprint.json'),true);$zip->close();
            if(!is_array($info)||!empty($info['developmentOnly'])||!isset($info['files']['runtime/commerce-guard.php'])||($blueprint['features']['networking']??true)!==false)wp_die('分離されたEC体験用の公開データを設定してください。','EC体験',['response'=>503]);
        }else{
            // Development ZIPs are never served on a public/production installation.
            $file=$local?self::development_path():ITMAR_SHOWROOM_KIT_DIR.'/tests/output/ec-local.bundle.zip';
            if(wp_get_environment_type()!=='local'||!is_file($file))wp_die('<p>EC体験は公開準備中です。</p><p><a href="'.esc_url($intro).'">紹介ページへ戻る</a></p>','EC体験',['response'=>503]);
            $z=new \ZipArchive();if($z->open($file)!==true)wp_die('体験データを確認できません。');
            $manifest=json_decode($z->getFromName('manifest.json'),true);$z->close();
            if(($manifest['developmentOnly']??false)!==true)wp_die('体験データの設定を確認してください。');
        }
        Publications::serve_file($file,isset($_GET['isk_ec_asset'])?'isk_asset':'isk_playground','EC商品サイトを体験する',add_query_arg('isk_ec_asset','1',home_url('/')),$intro,$tutorial?:'');
    }
}
