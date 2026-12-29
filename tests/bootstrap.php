<?php
/**
 * Stand-ins for the WordPress and WooCommerce functions the plugin calls, so
 * it can be tested without a WordPress install. Calls are recorded in
 * $GLOBALS['wsoh'] for the tests to inspect.
 */

define('ABSPATH', __DIR__ . '/');

$GLOBALS['wsoh'] = array();

function wsoh_reset(array $orders = array(), int $pages = 1): void
{
    $GLOBALS['wsoh'] = array(
        'filters' => array(),
        'order_queries' => array(),
        'comment_queries' => array(),
        'orders' => $orders,
        'pages' => $pages,
        'reviews' => array(),
    );
}
wsoh_reset();

function add_action($hook, $callback, $priority = 10, $args = 1) { return true; }
function add_filter($hook, $callback, $priority = 10, $args = 1)
{
    $GLOBALS['wsoh']['filters'][$hook][] = $callback;
    return true;
}
function apply_filters($hook, $value, ...$args)
{
    foreach ($GLOBALS['wsoh']['filters'][$hook] ?? array() as $callback) {
        $value = $callback($value, ...$args);
    }
    return $value;
}
function register_activation_hook($file, $callback) {}
function register_deactivation_hook($file, $callback) {}
function get_option($name, $default = false)
{
    return 'active_plugins' === $name ? array('woocommerce/woocommerce.php') : $default;
}
function get_current_user_id() { return 5; }
function absint($value) { return abs((int) $value); }
function __($text, $domain = null) { return $text; }
function esc_html__($text, $domain = null) { return htmlspecialchars($text, ENT_QUOTES); }
function esc_html_e($text, $domain = null) { echo htmlspecialchars($text, ENT_QUOTES); }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_attr($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_url($url) { return (string) $url; }
function wp_get_attachment_image_url($id, $size) { return 'https://example.test/img-' . $id . '.jpg'; }
function wc_get_is_paid_statuses() { return array('processing', 'completed'); }
function wc_get_endpoint_url($endpoint, $value = '') { return 'https://example.test/my-account/' . $endpoint . '/' . $value . '/'; }

function wc_get_orders(array $args)
{
    $GLOBALS['wsoh']['order_queries'][] = $args;
    return (object) array(
        'orders' => $GLOBALS['wsoh']['orders'],
        'total' => count($GLOBALS['wsoh']['orders']),
        'max_num_pages' => $GLOBALS['wsoh']['pages'],
    );
}

function get_comments(array $args)
{
    $GLOBALS['wsoh']['comment_queries'][] = $args;
    return array_map(
        static fn($id) => (object) array('comment_post_ID' => $id),
        array_values(array_intersect($GLOBALS['wsoh']['reviews'], $args['post__in']))
    );
}

class WC_Customer
{
    public function __construct($id) {}
    public function get_email() { return 'customer@example.test'; }
    public function get_billing_email() { return 'billing@example.test'; }
}

final class Test_Product
{
    public function __construct(private int $id, private int $parent = 0) {}
    public function get_id() { return $this->id; }
    public function get_parent_id() { return $this->parent; }
    public function get_name() { return 'Product ' . $this->id; }
    public function get_permalink() { return 'https://example.test/product-' . $this->id . '/'; }
    public function get_image_id() { return 0; }
}

final class Test_Item
{
    public function __construct(private ?Test_Product $product) {}
    public function get_product() { return $this->product; }
}

final class Test_Order
{
    /** @param Test_Product[] $products */
    public function __construct(private int $id, private array $products) {}
    public function get_items() { return array_map(static fn($p) => new Test_Item($p), $this->products); }
    public function get_view_order_url() { return 'https://example.test/order/' . $this->id . '/'; }
    public function get_order_number() { return (string) $this->id; }
    public function get_date_created() { return null; }
}

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/wp-simple-order-history.php';
