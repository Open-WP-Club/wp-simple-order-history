<?php

/**
 * Plugin Name: WP Simple Order History
 * Tested up to: 7.1.4
 * Plugin URI: https://github.com/Open-WP-Club/wp-simple-order-history
 * Description: Adds a purchase history tab with review functionality to WooCommerce My Account page
 * Version: 1.1.0
 * Author: OpenWPClub
 * Author URI: https://openwpclub.com/
 * Text Domain: wp-simple-order-history
 * Requires at least: 6.8
 * Requires PHP: 8.2
 * WC requires at least: 6.0
 * WC tested up to: 11.2.2
 * Requires Plugins: woocommerce
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Check if WooCommerce is active
if (!in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) {
    return;
}

class WP_Simple_Order_History
{

    public function __construct()
    {
        // Initialize the plugin
        add_action('init', array($this, 'init'));

        // Add the endpoint
        add_action('init', array($this, 'add_endpoints'));

        // Add query vars
        add_filter('query_vars', array($this, 'add_query_vars'), 0);

        // Add to WooCommerce query vars
        add_filter('woocommerce_get_query_vars', array($this, 'add_wc_query_vars'));

        // Add tab to My Account menu
        add_filter('woocommerce_account_menu_items', array($this, 'add_menu_item'));

        // Add content to the new tab
        add_action('woocommerce_account_purchase-history_endpoint', array($this, 'tab_content'));

        // Register activation hook
        register_activation_hook(__FILE__, array($this, 'activate'));

        // Register deactivation hook
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }

    public function init()
    {
        add_filter('woocommerce_endpoint_purchase-history_title', array($this, 'endpoint_title'));
        // Add custom CSS
        add_action('wp_enqueue_scripts', array($this, 'enqueue_styles'));
    }

    public function add_query_vars($vars)
    {
        $vars[] = 'purchase-history';
        return $vars;
    }

    public function add_wc_query_vars($vars)
    {
        $vars['purchase-history'] = 'purchase-history';
        return $vars;
    }

    public function activate()
    {
        // First add the endpoint
        $this->add_endpoints();

        // Then flush rewrite rules
        flush_rewrite_rules();

        // Ensure the endpoint is added to WooCommerce settings
        update_option('woocommerce_myaccount_purchase_history_endpoint', 'purchase-history');
    }

    public function deactivate()
    {
        // Flush rewrite rules on deactivation
        flush_rewrite_rules();
    }

    public function add_endpoints()
    {
        add_rewrite_endpoint('purchase-history', EP_ROOT | EP_PAGES);
    }

    public function endpoint_title()
    {
        return __('Purchase History', 'wp-simple-order-history');
    }

    public function add_menu_item($items)
    {
        // Insert purchase history tab after dashboard
        $new_items = array();
        foreach ($items as $key => $item) {
            $new_items[$key] = $item;
            if ($key === 'dashboard') {
                $new_items['purchase-history'] = __('Purchase History', 'wp-simple-order-history');
            }
        }
        return $new_items;
    }

    public function enqueue_styles()
    {
        if (is_account_page()) {
            wp_enqueue_style(
                'wp-simple-order-history',
                plugins_url('assets/css/style.css', __FILE__),
                array(),
                '1.0.0'
            );
        }
    }

    /**
     * Products the customer has reviewed: by account, and by the account or
     * billing email for reviews left before logging in. Only the given
     * products are looked up: the ones on the current page.
     *
     * @return int[] Product IDs
     */
    private function get_reviewed_products($user_id, array $emails, array $product_ids)
    {
        $ids = array();
        if (!$product_ids) {
            return $ids;
        }
        $queries = array(array('user_id' => $user_id));
        foreach (array_unique(array_filter($emails)) as $email) {
            $queries[] = array('author_email' => $email);
        }
        foreach ($queries as $query) {
            $comments = get_comments($query + array(
                'type' => 'review',
                'status' => 'approve',
                'post__in' => $product_ids,
                'fields' => 'all',
            ));
            foreach ($comments as $comment) {
                $ids[] = (int) $comment->comment_post_ID;
            }
        }

        return array_values(array_unique($ids));
    }

    private function render_purchase_table($orders, $reviewed_products)
    {
?>
        <div class="wp-simple-order-history-wrapper">
            <table class="woocommerce-orders-table wp-simple-order-history-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Order', 'wp-simple-order-history'); ?></th>
                        <th><?php esc_html_e('Product', 'wp-simple-order-history'); ?></th>
                        <th><?php esc_html_e('Purchase Date', 'wp-simple-order-history'); ?></th>
                        <th><?php esc_html_e('Actions', 'wp-simple-order-history'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $order):
                        foreach ($order->get_items() as $item):
                            $product = $item->get_product();
                            if (!$product) continue;
                            // Reviews belong to the product, not to one of its variations.
                            $review_id = $product->get_parent_id() ?: $product->get_id();
                    ?>
                            <tr>
                                <td>
                                    <a href="<?php echo esc_url($order->get_view_order_url()); ?>" class="order-number">
                                        #<?php echo esc_html($order->get_order_number()); ?>
                                    </a>
                                </td>
                                <td>
                                    <?php if ($product->get_image_id()): ?>
                                        <img src="<?php echo esc_url(wp_get_attachment_image_url($product->get_image_id(), 'thumbnail')); ?>"
                                            class="product-thumbnail"
                                            alt="<?php echo esc_attr($product->get_name()); ?>">
                                    <?php endif; ?>
                                    <a href="<?php echo esc_url($product->get_permalink()); ?>" class="product-link">
                                        <?php echo esc_html($product->get_name()); ?>
                                    </a>
                                </td>
                                <td>
                                    <?php echo $order->get_date_created() ? esc_html($order->get_date_created()->date_i18n(get_option('date_format'))) : ''; ?>
                                </td>
                                <td class="actions">
                                    <?php if (!in_array($review_id, $reviewed_products, true)): ?>
                                        <a href="<?php echo esc_url($product->get_permalink() . '#review_form'); ?>"
                                            class="button wp-simple-order-history-review-button">
                                            <?php esc_html_e('Write Review', 'wp-simple-order-history'); ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="wp-simple-order-history-reviewed-badge">
                                            <?php esc_html_e('Reviewed', 'wp-simple-order-history'); ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                    <?php endforeach;
                    endforeach; ?>
                </tbody>
            </table>
        </div>
<?php
    }

    /**
     * Orders shown per page. Filterable with `wp_simple_order_history_per_page`.
     */
    public function per_page()
    {
        return max(1, (int) apply_filters('wp_simple_order_history_per_page', 10));
    }

    /**
     * One page of the customer's paid orders, newest first.
     *
     * @return array{orders: WC_Order[], pages: int}
     */
    public function orders_page($user_id, $page)
    {
        // The statuses are keys such as "completed": their translated names
        // matched no order on translated sites.
        $result = wc_get_orders(array(
            'customer_id' => $user_id,
            'status' => wc_get_is_paid_statuses(),
            'limit' => $this->per_page(),
            'page' => max(1, (int) $page),
            'paginate' => true,
            'orderby' => 'date',
            'order' => 'DESC',
        ));

        return array(
            'orders' => $result->orders,
            'pages' => (int) $result->max_num_pages,
        );
    }

    /**
     * Products, by the ID their reviews are stored under, in these orders.
     *
     * @param WC_Order[] $orders
     * @return int[]
     */
    private function review_ids($orders)
    {
        $ids = array();
        foreach ($orders as $order) {
            foreach ($order->get_items() as $item) {
                $product = $item->get_product();
                if ($product) {
                    $ids[] = $product->get_parent_id() ?: $product->get_id();
                }
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * @param string|int $current_page The endpoint value: the page number in /purchase-history/2/.
     */
    public function tab_content($current_page = 1)
    {
        $page = max(1, absint($current_page));
        $user_id = get_current_user_id();
        $result = $this->orders_page($user_id, $page);
        $customer_orders = $result['orders'];

        if (empty($customer_orders)) {
            echo '<div class="woocommerce-message woocommerce-message--info">';
            echo esc_html__('No purchase history found.', 'wp-simple-order-history');
            echo '</div>';
            return;
        }

        // Get reviewed products
        $customer = new WC_Customer($user_id);
        $reviewed_products = $this->get_reviewed_products($user_id, array($customer->get_email(), $customer->get_billing_email()), $this->review_ids($customer_orders));

        $this->render_purchase_table($customer_orders, $reviewed_products);
        $this->render_pagination($page, $result['pages']);
    }

    /**
     * Previous and next links, styled like the WooCommerce orders list.
     */
    private function render_pagination($page, $pages)
    {
        if ($pages <= 1) {
            return;
        }

        echo '<div class="woocommerce-pagination woocommerce-pagination--without-numbers woocommerce-Pagination">';
        if ($page > 1) {
            echo '<a class="woocommerce-button woocommerce-button--previous woocommerce-Button woocommerce-Button--previous button" href="' . esc_url(wc_get_endpoint_url('purchase-history', $page - 1)) . '">' . esc_html__('Previous', 'wp-simple-order-history') . '</a>';
        }
        if ($page < $pages) {
            echo '<a class="woocommerce-button woocommerce-button--next woocommerce-Button woocommerce-Button--next button" href="' . esc_url(wc_get_endpoint_url('purchase-history', $page + 1)) . '">' . esc_html__('Next', 'wp-simple-order-history') . '</a>';
        }
        echo '</div>';
    }
}

// Initialize the plugin
new WP_Simple_Order_History();

// The plugin reads orders only through wc_get_orders(), so it works with
// High-Performance Order Storage.
add_action('before_woocommerce_init', function () {
    if (class_exists('\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});
