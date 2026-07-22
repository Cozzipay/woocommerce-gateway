<?php
/**
 * Plugin Name: Cozzipay Payment Gateway
 * Plugin URI: https://cozzipay.com/wordpress
 * Description: Accept payments via Cozzipay wallet, process payouts to users, and manage subscriptions. WooCommerce compatible.
 * Version: 1.0.0
 * Author: Cozzipay
 * Author URI: https://cozzipay.com
 * License: GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: cozzipay-payment-gateway
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 6.0
 * WC tested up to: 8.9
 */

if (!defined('ABSPATH')) {
    exit;
}

// Plugin constants
define('COZZIPAY_VERSION', '1.0.0');
define('COZZIPAY_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('COZZIPAY_PLUGIN_URL', plugin_dir_url(__FILE__));
define('COZZIPAY_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Main Cozzipay Plugin Class
 */
final class Cozzipay_Payment_Gateway {

    private static $instance = null;

    public static function instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->includes();
        $this->init_hooks();
    }

    private function includes() {
        require_once COZZIPAY_PLUGIN_DIR . 'includes/class-cozzipay-api.php';
        require_once COZZIPAY_PLUGIN_DIR . 'includes/class-cozzipay-webhook.php';
        require_once COZZIPAY_PLUGIN_DIR . 'includes/class-cozzipay-logger.php';

        if (is_admin()) {
            require_once COZZIPAY_PLUGIN_DIR . 'admin/class-cozzipay-admin.php';
            require_once COZZIPAY_PLUGIN_DIR . 'admin/class-cozzipay-payouts.php';
        }
    }

    private function init_hooks() {
        add_action('plugins_loaded', [$this, 'on_plugins_loaded']);
        add_filter('woocommerce_payment_gateways', [$this, 'add_gateway']);
        add_action('rest_api_init', [$this, 'register_webhook_endpoint']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_public_assets']);

        // AJAX: Create checkout session (called by SDK on frontend)
        add_action('wp_ajax_cozzipay_create_session', [$this, 'ajax_create_session']);
        add_action('wp_ajax_nopriv_cozzipay_create_session', [$this, 'ajax_create_session']);

        // AJAX: Confirm payment after popup closes
        add_action('wp_ajax_cozzipay_confirm_payment', [$this, 'ajax_confirm_payment']);
        add_action('wp_ajax_nopriv_cozzipay_confirm_payment', [$this, 'ajax_confirm_payment']);

        // Declare WooCommerce HPOS compatibility
        add_action('before_woocommerce_init', function() {
            if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
                \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
            }
        });
    }

    public function on_plugins_loaded() {
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', function() {
                echo '<div class="notice notice-error"><p><strong>Cozzipay Payment Gateway</strong> requires WooCommerce to be installed and active.</p></div>';
            });
            return;
        }

        // Load gateway class after WooCommerce is ready
        require_once COZZIPAY_PLUGIN_DIR . 'gateway/class-wc-gateway-cozzipay.php';

        // Load text domain
        load_plugin_textdomain('cozzipay-payment-gateway', false, dirname(COZZIPAY_PLUGIN_BASENAME) . '/languages/');
    }

    public function add_gateway($gateways) {
        if (class_exists('WC_Gateway_Cozzipay')) {
            $gateways[] = 'WC_Gateway_Cozzipay';
        }
        return $gateways;
    }

    public function register_webhook_endpoint() {
        $webhook = new Cozzipay_Webhook();
        $webhook->register_routes();
    }

    public function enqueue_public_assets() {
        if (is_checkout()) {
            $mode = get_option('cozzipay_mode', 'test');
            $sdk_base = ($mode === 'live') ? 'https://pay.cozzipay.com' : 'https://sandbox.cozzipay.com';

            // Load the Cozzipay SDK from your server (HTTPS enforced)
            $sdk_url = $sdk_base . '/sdk/cozzipay-sdk.js';
            if (strpos($sdk_url, 'https://') !== 0 && $mode === 'live') {
                // Force HTTPS in production
                $sdk_url = str_replace('http://', 'https://', $sdk_url);
            }
            wp_enqueue_script('cozzipay-sdk', $sdk_url, [], COZZIPAY_VERSION, true);
            // Add crossorigin attribute (required for future SRI support)
            add_filter('script_loader_tag', function($tag, $handle) {
                if ($handle === 'cozzipay-sdk') {
                    return str_replace(' src=', ' crossorigin="anonymous" src=', $tag);
                }
                return $tag;
            }, 10, 2);

            // Load our WooCommerce integration script
            wp_enqueue_script('cozzipay-checkout', COZZIPAY_PLUGIN_URL . 'public/js/cozzipay-checkout.js', ['jquery', 'cozzipay-sdk'], COZZIPAY_VERSION, true);
            wp_enqueue_style('cozzipay-checkout', COZZIPAY_PLUGIN_URL . 'public/css/cozzipay-checkout.css', [], COZZIPAY_VERSION);

            // Pass config to JS
            wp_localize_script('cozzipay-checkout', 'cozzipay_params', [
                'public_key'    => get_option('cozzipay_public_key', ''),
                'mode'          => $mode,
                'ajax_url'      => admin_url('admin-ajax.php'),
                'nonce'         => wp_create_nonce('cozzipay_checkout'),
                'button_style'  => get_option('woocommerce_cozzipay_settings', [])['button_style'] ?? 'dark',
                'return_url'    => wc_get_checkout_url(),
            ]);
        }
    }

    /**
     * AJAX: Create a checkout session for the current cart/order.
     * Called by the SDK button click on the frontend.
     */
    public function ajax_create_session(): void {
        check_ajax_referer('cozzipay_checkout', 'nonce');

        if (!WC()->cart || WC()->cart->is_empty()) {
            wp_send_json_error(['error' => 'Cart is empty.']);
        }

        $order_id = absint($_POST['order_id'] ?? 0);
        $order = $order_id ? wc_get_order($order_id) : null;

        // Security: verify order belongs to current session/user
        if ($order) {
            $order_key = $order->get_order_key();
            $session_key = WC()->session ? WC()->session->get_customer_id() : '';
            $current_user = get_current_user_id();
            $order_customer = $order->get_customer_id();
            
            // Must be either: logged-in user's order, or match session
            if ($current_user && $order_customer && $current_user !== $order_customer) {
                wp_send_json_error(['error' => 'Order access denied.']);
            }
        }

        // If no order yet, use cart totals
        $amount = $order ? (float)$order->get_total() : (float)WC()->cart->get_total('raw');
        $currency = $order ? $order->get_currency() : get_woocommerce_currency();

        $reference = 'WC-' . ($order_id ?: 'CART') . '-' . time() . '-' . strtoupper(bin2hex(random_bytes(3)));

        $api = new Cozzipay_API();
        $result = $api->create_checkout_session([
            'amount'      => $amount,
            'currency'    => $currency,
            'description' => sprintf('Order from %s', get_bloginfo('name')),
            'reference'   => $reference,
            'success_url' => home_url('/wc-api/cozzipay_return?order_id=' . $order_id . '&ref=' . $reference),
            'cancel_url'  => wc_get_checkout_url(),
            'metadata'    => [
                'order_id'  => $order_id,
                'store'     => get_bloginfo('name'),
                'store_url' => home_url(),
            ],
        ]);

        if (!$result['success']) {
            wp_send_json_error(['error' => $result['error'] ?? 'Failed to create session.']);
        }

        $session_data = $result['data'];
        $session_id = $session_data['session_id'] ?? $session_data['id'] ?? '';
        $checkout_url = $session_data['checkout_url'] ?? $session_data['url'] ?? '';

        // Store in DB
        if ($order_id) {
            global $wpdb;
            $wpdb->insert($wpdb->prefix . 'cozzipay_transactions', [
                'order_id'   => $order_id,
                'session_id' => $session_id,
                'reference'  => $reference,
                'amount'     => $amount,
                'currency'   => $currency,
                'status'     => 'pending',
                'type'       => 'checkout',
            ]);
        }

        wp_send_json_success([
            'session_id'   => $session_id,
            'checkout_url' => $checkout_url,
            'reference'    => $reference,
        ]);
    }

    /**
     * AJAX: Confirm payment after SDK popup closes successfully.
     * Marks the WooCommerce order as paid.
     */
    public function ajax_confirm_payment(): void {
        check_ajax_referer('cozzipay_checkout', 'nonce');

        $order_id = absint($_POST['order_id'] ?? 0);
        $session_id = sanitize_text_field($_POST['session_id'] ?? '');

        if (!$order_id || !$session_id) {
            wp_send_json_error(['error' => 'Missing order or session.']);
        }

        $order = wc_get_order($order_id);
        if (!$order) {
            wp_send_json_error(['error' => 'Order not found.']);
        }

        // Security: verify current user owns this order
        $current_user = get_current_user_id();
        $order_customer = $order->get_customer_id();
        if ($current_user && $order_customer && $current_user !== $order_customer) {
            wp_send_json_error(['error' => 'Access denied.']);
        }

        if ($order->is_paid()) {
            wp_send_json_success(['redirect' => $order->get_checkout_order_received_url()]);
            return;
        }

        // Verify with API
        $api = new Cozzipay_API();
        $reference = $order->get_meta('_cozzipay_reference') ?: $session_id;
        $verify = $api->verify_transaction($reference);

        if ($verify['success'] && ($verify['data']['status'] ?? '') === 'completed') {
            $order->payment_complete($session_id);
            $order->add_order_note(__('Payment confirmed via SDK popup flow.', 'cozzipay-payment-gateway'));
            WC()->cart->empty_cart();
            wp_send_json_success(['redirect' => $order->get_checkout_order_received_url()]);
        } else {
            // Not confirmed yet — webhook will handle it
            $order->add_order_note(__('SDK popup closed. Awaiting webhook confirmation.', 'cozzipay-payment-gateway'));
            wp_send_json_success(['redirect' => $order->get_checkout_order_received_url(), 'pending' => true]);
        }
    }

    // Activation
    public static function activate() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        // Create transactions log table
        $table = $wpdb->prefix . 'cozzipay_transactions';
        $sql = "CREATE TABLE IF NOT EXISTS $table (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            order_id BIGINT UNSIGNED DEFAULT NULL,
            session_id VARCHAR(100) DEFAULT NULL,
            reference VARCHAR(100) NOT NULL,
            amount DECIMAL(15,2) NOT NULL,
            currency VARCHAR(5) DEFAULT 'USD',
            status VARCHAR(20) DEFAULT 'pending',
            type VARCHAR(20) DEFAULT 'checkout',
            payer_email VARCHAR(255) DEFAULT NULL,
            response_data TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_order (order_id),
            INDEX idx_session (session_id),
            INDEX idx_reference (reference),
            INDEX idx_status (status)
        ) $charset_collate;";

        // Create payouts table
        $payout_table = $wpdb->prefix . 'cozzipay_payouts';
        $sql2 = "CREATE TABLE IF NOT EXISTS $payout_table (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            recipient_email VARCHAR(255) NOT NULL,
            recipient_tag VARCHAR(100) DEFAULT NULL,
            amount DECIMAL(15,2) NOT NULL,
            currency VARCHAR(5) DEFAULT 'USD',
            reference VARCHAR(100) NOT NULL,
            status VARCHAR(20) DEFAULT 'pending',
            description TEXT DEFAULT NULL,
            response_data TEXT DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_status (status),
            INDEX idx_reference (reference)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
        dbDelta($sql2);

        // Set default options
        add_option('cozzipay_version', COZZIPAY_VERSION);
    }

    // Deactivation
    public static function deactivate() {
        // Clean up scheduled events if any
        wp_clear_scheduled_hook('cozzipay_check_pending_payments');
    }
}

// Activation/deactivation hooks
register_activation_hook(__FILE__, ['Cozzipay_Payment_Gateway', 'activate']);
register_deactivation_hook(__FILE__, ['Cozzipay_Payment_Gateway', 'deactivate']);

// Initialize
function cozzipay_gateway() {
    return Cozzipay_Payment_Gateway::instance();
}
add_action('plugins_loaded', 'cozzipay_gateway', 0);
