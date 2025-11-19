<?php
/*
 * Plugin Name: SavPay
 * Plugin URI: https://wordpress.org/plugins/savpay/
 * Description: This plugin allows your customers to pay with Bkash, Nagad,Rocket,Upay,Tap,all mobile banking services and Bank payment like Islami Bank, Brack Bank, DBBL , City Bank,IFIC, AB Bank and support 30+ Bangladeshi Bank . also support international payment system like Binance. All Payment Solution via Software On Payment Technologies Bangladesh
 * Author: Imamhasanemon
 * Author URI: https://imamhasanemon.com/
 * Version: 1.0.0
 * Requires at least: 5.2
 * Requires PHP: 7.2
 * License: GPL v2 or later
 * Text Domain: savpay
 * Language: English
 */

// Enqueue CSS for icon size styling
add_action('wp_enqueue_scripts', 'savpay_enqueue_styles');
function savpay_enqueue_styles() {
    if (is_checkout()) {
        wp_enqueue_style('savpay-style', plugin_dir_url(__FILE__) . 'assets/css/savpay-style.css');
    }
}

add_action('plugins_loaded', 'savpay_init_gateway_class');

function savpay_init_gateway_class()
{
    if (!class_exists('WC_Payment_Gateway')) return;

    class WC_savpay_Gateway extends WC_Payment_Gateway
    {
        public function __construct()
        {
            $this->id = 'savpay';
            $this->icon = 'https://merchant.sav.com.bd/public/uploads/admin/sav-pay-logo.png';
            $this->has_fields = false;
            $this->method_title = __('SavPay', 'savpay');
            $this->method_description = __('Pay with savpay mobile and bank gateway.', 'savpay');
            $this->supports = array('products');

            $this->init_form_fields();
            $this->init_settings();

            $this->title = $this->get_option('title');
            $this->description = $this->get_option('description');
            $this->enabled = $this->get_option('enabled');

            add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
            add_action('woocommerce_api_' . strtolower(get_class($this)), array($this, 'handle_webhook'));
        }

        public function init_form_fields()
        {
            $this->form_fields = array(
                'enabled' => array(
                    'title' => 'Enable/Disable',
                    'label' => 'Enable savpay',
                    'type' => 'checkbox',
                    'description' => '',
                    'default' => 'no'
                ),
                'title' => array(
                    'title' => 'Title',
                    'type' => 'text',
                    'description' => 'This controls the title which the user sees during checkout.',
                    'default' => 'SavPay Gateway',
                ),
                'apikeys' => array(
                    'title' => 'Enter API Key',
                    'type' => 'text',
                    'description' => '',
                    'default'     => '******************',
                    'desc_tip'    => true,
                ),
                'currency_rate' => array(
                    'title' => 'Enter USD to BDT Rate',
                    'type' => 'number',
                    'description' => '',
                    'default' => '120',
                    'desc_tip'    => true,
                ),
                'is_digital' => array(
                    'title'       => 'Enable/Disable Digital product',
                    'label'       => 'Enable Digital product',
                    'type' => 'checkbox',
                    'description' => '',
                    'default' => 'no'
                ),
                'payment_site' => array(
                    'title' => 'Payment Site URL',
                    'type' => 'text',
                    'description'       => '',
                    'default' => 'https://pay.sav.com.bd/',
                    'desc_tip'          => true,
                    
                ),

                'description' => array(
                    'title'       => 'Description',
                    'type'        => 'textarea',
                    'description' => 'This controls the description which the user sees during checkout.',
                    
                    'default' => '💳 মোবাইল ব্যাংকিং(Bkash,Rocket,Nagad,Upay) বা ব্যাংক ট্রান্সফার এর মাধ্যমে নিরাপদে পেমেন্ট করুন।',
                    'desc_tip'    => true,
                ),


                'Company' => array(
                    'title'        => 'Sav Technologies',
                    'type'         => 'title',
                    'description'  => 'Powered by <strong>SavPay</strong><br/>SavPay is a sub-brand of <strong>Sav Technologies</strong>.',
                ),
                

            );
        }

        public function process_payment($order_id)
        {
            global $woocommerce;
            $order = wc_get_order($order_id);
            $current_user = wp_get_current_user();

            $subtotal = WC()->cart->subtotal;
            $shipping_total = WC()->cart->get_shipping_total();
            $fees = WC()->cart->get_fee_total();
            $discount_excl_tax_total = WC()->cart->get_cart_discount_total();
            $discount_tax_total = WC()->cart->get_cart_discount_tax_total();
            $discount_total = $discount_excl_tax_total + $discount_tax_total;
            $total = $subtotal + $shipping_total + $fees - $discount_total;

            if ($order->get_currency() == 'USD') {
                $total = $total * $this->get_option('currency_rate');
            }

            if ($order->get_status() != 'completed') {
                $order->update_status('pending', __('Customer is being redirected to savpay', 'savpay'));
            }

            $data = array(
                "cus_name"    => $current_user->user_firstname,
                "cus_email"   => $current_user->user_email,
                "amount"      => $total,
                "webhook_url" => site_url('/?wc-api=wc_savpay_gateway&order_id=' . $order->get_id()),
                "success_url" => $this->get_return_url($order),
                "cancel_url"  => wc_get_checkout_url()
            );

            $header = array(
                "api" => $this->get_option('apikeys'),
                "url" => $this->get_option('payment_site') . "api/payment/create"
            );

            $response = $this->create_payment($data, $header);

            $data = json_decode($response, true);

            return array(
                'result'   => 'success',
                'redirect' => $data['payment_url']
            );
        }

        public function create_payment($data = "", $header = '')
        {
            $headers = array(
                'Content-Type: application/json',
                'API-KEY: ' . $header['api'],
            );
            $url = $header['url'];
            $curl = curl_init();
            $data = json_encode($data);

            curl_setopt_array($curl, array(
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_ENCODING => '',
                CURLOPT_MAXREDIRS => 10,
                CURLOPT_TIMEOUT => 0,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_CUSTOMREQUEST => 'POST',
                CURLOPT_POSTFIELDS => $data,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_VERBOSE => true
            ));
            curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

            $response = curl_exec($curl);
            curl_close($curl);
            return $response;
        }

        public function update_order_status($order)
        {
            $transactionId = $_REQUEST['transactionId'];
            $data = array(
                "transaction_id" => $transactionId,
            );
            $header = array(
                "api" => $this->get_option('apikeys'),
                "url" => $this->get_option('payment_site') . "api/payment/verify"
            );

            $response = $this->create_payment($data, $header);
            $data = json_decode($response, true);

            if ($order->get_status() != 'completed') {
                if ($data['status'] == "COMPLETED") {
                    $transaction_id = $data['transaction_id'];
                    $amount = $data['amount'];
                    $sender_number = $data['cus_email'];
                    $payment_method = 'savpay';

                    if ($this->get_option('is_digital') === 'yes') {
                        $order->update_status('completed', __("savpay payment was successfully completed. Payment Method: {$payment_method}, Amount: {$amount}, Transaction ID: {$transaction_id}, Sender Number: {$sender_number}", 'savpay'));
                        $order->reduce_order_stock();
                        $order->add_order_note(__('Payment completed via PGW URL checkout. trx id: ' . $transaction_id, 'savpay'));
                        $order->payment_complete();
                    } else {
                        $order->update_status('processing', __("savpay payment was successfully processed. Payment Method: {$payment_method}, Amount: {$amount}, Transaction ID: {$transaction_id}, Sender Number: {$sender_number}", 'savpay'));
                        $order->reduce_order_stock();
                        $order->payment_complete();
                    }
                    return true;
                } else {
                    $order->update_status('on-hold', __('savpay payment was successfully on-hold. Transaction id not found. Please check it manually.', 'savpay'));
                    return true;
                }
            }
        }

        public function handle_webhook()
        {
            $order_id = $_GET['order_id'];
            $order = wc_get_order($order_id);

            if ($order) {
                $this->update_order_status($order);
            }

            status_header(200);
            echo json_encode(['message' => 'Webhook received and processed.']);
            exit();
        }
    }

    function savpay_add_gateway_class($gateways)
    {
        $gateways[] = 'WC_savpay_Gateway';
        return $gateways;
    }
    add_filter('woocommerce_payment_gateways', 'savpay_add_gateway_class');
}

function savpay_handle_webhook()
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $transactionId = $_REQUEST['transactionId'];
        $data = array(
            "transaction_id" => $transactionId,
        );
        $header = array(
            "api" => get_option('apikeys'),
            "url" => get_option('payment_site') . "api/payment/verify"
        );

        $response = create_payment($data, $header);
        $data = json_decode($response, true);

        if (isset($_GET['success1']) && $data['status'] == "COMPLETED") {
            $order_id = $_GET['success1'];
            $order = wc_get_order($order_id);

            if ($order) {
                $order->update_status('completed', __('Payment confirmed via webhook.', 'savpay'));
                $order->reduce_order_stock();
                $order->payment_complete();
            }
        }
    }

    status_header(200);
    echo json_encode(['message' => 'Webhook received and processed.']);
    exit();
}

add_action('rest_api_init', function () {
    register_rest_route('savpay/v1', '/webhook', array(
        'methods' => 'POST',
        'callback' => 'savpay_handle_webhook',
    ));
});
