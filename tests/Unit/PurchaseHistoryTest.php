<?php

use PHPUnit\Framework\TestCase;

final class PurchaseHistoryTest extends TestCase
{
    private WP_Simple_Order_History $plugin;

    protected function setUp(): void
    {
        wsoh_reset();
        $this->plugin = new WP_Simple_Order_History();
    }

    public function test_orders_are_fetched_one_page_at_a_time(): void
    {
        $this->plugin->orders_page(5, 3);

        $query = $GLOBALS['wsoh']['order_queries'][0];
        $this->assertTrue($query['paginate']);
        $this->assertSame(10, $query['limit']);
        $this->assertSame(3, $query['page']);
        $this->assertSame(5, $query['customer_id']);
        $this->assertSame(array('processing', 'completed'), $query['status']);
    }

    public function test_page_size_is_filterable_and_never_unbounded(): void
    {
        add_filter('wp_simple_order_history_per_page', static fn() => -1);
        $this->assertSame(1, $this->plugin->per_page());

        wsoh_reset();
        add_filter('wp_simple_order_history_per_page', static fn() => 25);
        $this->assertSame(25, $this->plugin->per_page());
    }

    public function test_reviews_are_looked_up_only_for_products_on_the_page(): void
    {
        wsoh_reset(array(
            new Test_Order(101, array(new Test_Product(7), new Test_Product(9, 8))),
            new Test_Order(102, array(new Test_Product(7))),
        ), 1);
        $GLOBALS['wsoh']['reviews'] = array(8, 50);

        $html = $this->render(1);

        foreach ($GLOBALS['wsoh']['comment_queries'] as $query) {
            $this->assertSame(array(7, 8), $query['post__in']);
        }
        $this->assertCount(3, $GLOBALS['wsoh']['comment_queries'], 'by account, account email and billing email');
        // The variation's parent (8) was reviewed; product 7 was not.
        $this->assertSame(1, substr_count($html, 'wp-simple-order-history-reviewed-badge'));
        $this->assertSame(2, substr_count($html, 'wp-simple-order-history-review-button'));
    }

    public function test_pagination_links(): void
    {
        wsoh_reset(array(new Test_Order(101, array(new Test_Product(7)))), 3);

        $first = $this->render('');
        $this->assertStringNotContainsString('woocommerce-button--previous', $first);
        $this->assertStringContainsString('purchase-history/2/', $first);
        $this->assertSame(1, $GLOBALS['wsoh']['order_queries'][0]['page']);

        $middle = $this->render('2');
        $this->assertStringContainsString('purchase-history/1/', $middle);
        $this->assertStringContainsString('purchase-history/3/', $middle);

        $last = $this->render('3');
        $this->assertStringNotContainsString('woocommerce-button--next', $last);
    }

    public function test_single_page_has_no_pagination(): void
    {
        wsoh_reset(array(new Test_Order(101, array(new Test_Product(7)))), 1);

        $this->assertStringNotContainsString('woocommerce-pagination', $this->render(1));
    }

    public function test_no_orders(): void
    {
        $html = $this->render(1);

        $this->assertStringContainsString('No purchase history found.', $html);
        $this->assertSame(array(), $GLOBALS['wsoh']['comment_queries']);
    }

    private function render($page): string
    {
        ob_start();
        $this->plugin->tab_content($page);
        return (string) ob_get_clean();
    }
}
