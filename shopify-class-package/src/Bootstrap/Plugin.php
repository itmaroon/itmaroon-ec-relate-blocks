<?php

namespace Itmar\ShopifyClassPackage\Bootstrap;

use Itmar\ShopifyClassPackage\Interface\Rest\CartController;
use Itmar\ShopifyClassPackage\Interface\Rest\CustomerController;
use Itmar\ShopifyClassPackage\Interface\Rest\ProductController;
use Itmar\ShopifyClassPackage\Interface\Rest\SettingsController;
use Itmar\ShopifyClassPackage\Infrastructure\Queue\CommerceQueue;
use Itmar\ShopifyClassPackage\Interface\Admin\CommerceSyncPage;
use Itmar\ShopifyClassPackage\Support\AdminAccessToken;
use Itmar\ShopifyClassPackage\Support\ShopifyApi;

if (! defined('ABSPATH')) exit;

final class Plugin
{
    public function boot(): void
    {
        \Itmar\ShopifyClassPackage\Support\SiteSettings::register();
        \Itmar\ShopifyClassPackage\Infrastructure\Demo\PlaygroundExperience::init();
        if (\Itmar\ShopifyClassPackage\Infrastructure\Demo\Commerce::enabled()) {
            (new \Itmar\ShopifyClassPackage\Infrastructure\Demo\Commerce())->boot();
            return;
        }
        ShopifyApi::registerMonitoring();
        // 固定トークンが無ければ、クライアント資格情報で発行したトークンを供給する
        AdminAccessToken::register();
        CommerceQueue::instance()->registerHooks();
        (new CommerceSyncPage())->register();
        (new \Itmar\ShopifyClassPackage\Interface\Admin\PlaygroundPage())->register();

        add_action('init', function () {
            (new CustomerController())->registerAjax();
            $productController = new ProductController();
            $productController->registerWpHooks();
            $productController->registerQueueHandler();
        });

        add_action('rest_api_init',  function () {
            (new CartController())->registerRest();
            (new CustomerController())->registerRest();
            (new ProductController())->registerRest();
            (new SettingsController())->register();
        }, 10);
    }
}
