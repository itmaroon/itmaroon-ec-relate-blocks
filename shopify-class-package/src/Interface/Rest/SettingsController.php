<?php

namespace Itmar\ShopifyClassPackage\Interface\Rest;

use Itmar\ShopifyClassPackage\Support\AdminAccessToken;
use Itmar\ShopifyClassPackage\Support\ShopifyApi;

use WP_REST_Request;
use WP_REST_Server;
use WP_Error;

if (! defined('ABSPATH')) exit;

final class SettingsController extends BaseController
{
    public function register(): void
    {
        // 保存：管理者のみ / RESTノンス必須 / ログイン必須
        register_rest_route($this->ns(), '/settings/save', [[
            'methods'             => WP_REST_Server::CREATABLE, // POST
            'callback'            => [$this, 'saveTokens'],
            'permission_callback' => $this->gate('manage_options', 'wp_rest', true),
        ]]);

        // 取得：管理UI用（トークンはマスク）
        register_rest_route($this->ns(), '/settings', [[
            'methods'             => WP_REST_Server::READABLE, // GET
            'callback'            => [$this, 'getSettings'],
            'permission_callback' => $this->gate('manage_options', 'wp_rest', true),
        ]]);
    }

    public function saveTokens(WP_REST_Request $request)
    {
        return new WP_Error('settings_moved', '接続設定は「ツール → EC連携設定」で保存してください。', ['status'=>409]);
    }
    public function getSettings(WP_REST_Request $request)
    {
        try {
            $mask = fn($v) => $v ? substr($v, 0, 4) . str_repeat('*', max(0, strlen($v) - 8)) . substr($v, -4) : '';

            $data = [
                'productPost'      => (string) get_option('itmar_product_post', ''),
                'shop_domain'      => (string) get_option('shopify_shop_domain', ''),
                'channel_name'     => (string) get_option('shopify_channel_name', ''),
                // トークンはマスク
                'api_secret'       => $mask((string) get_option(AdminAccessToken::CLIENT_SECRET_OPTION, '')),
                // クライアント ID は秘密情報ではないのでそのまま返す
                'client_id'        => (string) get_option(AdminAccessToken::CLIENT_ID_OPTION, ''),
                'admin_token'      => $mask(AdminAccessToken::storedStaticToken()),
                'auth_mode'        => $this->authMode(),
                'token_error'      => AdminAccessToken::lastError(),
                'storefront_token' => $mask((string) get_option('shopify_storefront_token', '')),
                'stripe_key'       => $mask((string) get_option('stripe_key', '')),
            ];
            return $this->ok(['settings' => $data]);
        } catch (\Throwable $e) {
            return $this->fail($e, 500);
        }
    }

    /** クライアント ID とシークレットが（今回の送信分か保存済みで）揃っているか */
    private function hasClientCredentials(): bool
    {
        return trim((string) get_option(AdminAccessToken::CLIENT_ID_OPTION, '')) !== ''
            && trim((string) get_option(AdminAccessToken::CLIENT_SECRET_OPTION, '')) !== '';
    }

    /** 接続方式：static（レガシーの固定トークン）/ client_credentials（Dev Dashboard のアプリ）/ none */
    private function authMode(): string
    {
        if (AdminAccessToken::storedStaticToken() !== '') return 'static';
        return $this->hasClientCredentials() ? 'client_credentials' : 'none';
    }
}
