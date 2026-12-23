<?php
// Isolated fixtures: no WordPress boot, credentials or network.
namespace Itmar\ShopifyClassPackage\Support {
    class ShopifyApi {
        public static function adminUrl($domain, $path) { return 'https://fixture.invalid/' . $path; }
    }
}
namespace Itmar\ShopifyClassPackage\Interface\Rest { abstract class BaseController {} }
namespace {
    define('ABSPATH', __DIR__);
    define('MINUTE_IN_SECONDS', 60);
    class WP_Error {}
    function sanitize_text_field($value) { return $value; }
    function esc_url_raw($value) { return $value; }
    function wp_json_encode($value) { return json_encode($value); }
    function is_wp_error($value) { return $value instanceof WP_Error; }
    function wp_remote_retrieve_body($response) { return $response; }
    function wp_remote_post($url, $args) {
        $GLOBALS['calls']++;
        $vars = json_decode($args['body'], true)['variables'];
        $offset = $vars['after'] === null ? 0 : (int) $vars['after'];
        return json_encode(['data' => ['products' => [
            'edges' => [], 'pageInfo' => ['hasNextPage' => true, 'endCursor' => (string) ($offset + $vars['first'])],
        ]]]);
    }
    require __DIR__ . '/../shopify-class-package/src/Interface/Rest/ProductController.php';
    $reflection = new \ReflectionClass(\Itmar\ShopifyClassPackage\Interface\Rest\ProductController::class);
    $controller = $reflection->newInstanceWithoutConstructor();
    $method = $reflection->getMethod('resolve_after_cursor_for_page_admin');
    foreach ([[0, 0, null, null, 0], [1, 0, null, '3', 1], [3, 0, null, '9', 3], [4, 2, '6', '12', 2], [3, 3, '9', '9', 0], [1, 1, '3', '3', 0]] as [$target, $anchor, $cursor, $expected, $calls]) {
        $GLOBALS['calls'] = 0;
        $actual = $method->invoke($controller, 'fixture.invalid', 'fixture', $target, 3, $anchor, $cursor, '');
        if ($actual !== $expected || $GLOBALS['calls'] !== $calls) {
            throw new \RuntimeException('Cursor boundary regression at page ' . $target);
        }
    }
    echo "PASS: six cursor boundary fixtures\n";
}
