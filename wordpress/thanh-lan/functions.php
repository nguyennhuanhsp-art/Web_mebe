<?php
if (!defined('ABSPATH')) {
    exit;
}

add_action('after_setup_theme', function () {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_image_size('thanh-lan-card', 960, 640, true);
    add_theme_support('woocommerce');
    add_theme_support('html5', array('search-form', 'gallery', 'caption'));
});

add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style(
        'thanh-lan-fonts',
        'https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;600;700&family=Great+Vibes&family=Playfair+Display:wght@600;700&display=swap',
        array(),
        null
    );
    wp_enqueue_style('thanh-lan-site', get_template_directory_uri() . '/assets/site.css', array('thanh-lan-fonts'), '1.9.6');
    wp_enqueue_style('thanh-lan', get_stylesheet_uri(), array('thanh-lan-site'), '1.5.3');
    wp_enqueue_script('thanh-lan-site', get_template_directory_uri() . '/assets/site.js', array(), '1.8.3', true);
    wp_localize_script('thanh-lan-site', 'thanhLanLead', array(
        'ajax' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('thanh_lan_lead'),
    ));
});

function thanh_lan_header_cart() {
    $count = 0;
    $has_items = isset($_COOKIE['woocommerce_items_in_cart']) && $_COOKIE['woocommerce_items_in_cart'] !== '0';
    if ($has_items && function_exists('WC') && WC()->cart) {
        $count = WC()->cart->get_cart_contents_count();
    }
    $url = function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/');
    echo '<a class="header-cart" href="' . esc_url($url) . '" aria-label="Giỏ hàng">';
    echo '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" d="M6 6h15l-1.6 9H8z"/><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" d="M6 6 5 3H2"/><circle cx="9" cy="20" r="1.4" fill="currentColor" stroke="none"/><circle cx="18" cy="20" r="1.4" fill="currentColor" stroke="none"/></svg>';
    echo '<span class="count">' . esc_html((string) $count) . '</span></a>';
}
add_filter('woocommerce_add_to_cart_fragments', function ($fragments) {
    ob_start();
    thanh_lan_header_cart();
    $fragments['a.header-cart'] = ob_get_clean();
    return $fragments;
});

add_filter('woocommerce_enqueue_styles', function ($styles) {
    if (function_exists('is_cart') && (is_cart() || is_checkout())) {
        return $styles;
    }
    return array();
});

add_action('wp_enqueue_scripts', function () {
    if (is_admin()) {
        return;
    }
    $shop_screen = function_exists('is_woocommerce') && (is_woocommerce() || is_cart() || is_checkout() || is_account_page());
    if ($shop_screen) {
        return;
    }
    foreach (array('wc-cart-fragments', 'woocommerce', 'wc-add-to-cart', 'jquery-blockui', 'js-cookie', 'sourcebuster-js', 'wc-order-attribution') as $handle) {
        wp_dequeue_script($handle);
        wp_deregister_script($handle);
    }
    foreach (array('wc-blocks-style', 'wc-blocks-packages-style', 'wc-blocks-vendors-style') as $handle) {
        wp_dequeue_style($handle);
    }
    if (!is_user_logged_in()) {
        wp_deregister_script('heartbeat');
    }
}, 100);

add_action('wp_enqueue_scripts', function () {
    if (is_admin()) {
        return;
    }
    wp_dequeue_style('global-styles');
    wp_dequeue_style('classic-theme-styles');
    if (!is_singular('post')) {
        wp_dequeue_style('wp-block-library');
        wp_dequeue_style('wp-block-library-theme');
    }
}, 100);

add_action('init', function () {
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('admin_print_scripts', 'print_emoji_detection_script');
    remove_action('wp_print_styles', 'print_emoji_styles');
    remove_action('admin_print_styles', 'print_emoji_styles');
    remove_filter('the_content_feed', 'wp_staticize_emoji');
    remove_filter('comment_text_rss', 'wp_staticize_emoji');
    remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
    add_filter('emoji_svg_url', '__return_false');
});
add_filter('tiny_mce_plugins', function ($plugins) {
    return is_array($plugins) ? array_diff($plugins, array('wpemoji')) : array();
});
add_filter('wp_revisions_to_keep', function () {
    return 3;
});
add_filter('xmlrpc_enabled', '__return_false');

add_filter('woocommerce_product_tabs', function ($tabs) {
    if (isset($tabs['description'])) {
        $tabs['description']['title'] = 'Mô tả';
    }
    return $tabs;
});
add_filter('woocommerce_product_description_heading', function () {
    return 'Mô tả';
});
add_filter('woocommerce_product_related_products_heading', function () {
    return 'Chọn thêm cùng nhóm';
});
add_filter('pre_option_woocommerce_cart_redirect_after_add', function () {
    return 'no';
});
add_filter('woocommerce_add_to_cart_redirect', '__return_empty_string');

function thanh_lan_added_actions($product_id = 0) {
    $shop = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/cua-hang/');
    if ($product_id) {
        $terms = get_the_terms($product_id, 'product_cat');
        if ($terms && !is_wp_error($terms)) {
            $link = get_term_link($terms[0]);
            if (!is_wp_error($link)) {
                $shop = $link;
            }
        }
    }
    $cart = function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/');
    return '<span class="added-actions"><a class="button continue" href="' . esc_url($shop) . '">Tiếp tục mua sắm</a><a class="button to-cart" href="' . esc_url($cart) . '">Đến giỏ hàng</a></span>';
}
add_filter('wc_add_to_cart_message_html', function ($message, $products) {
    $id = 0;
    if (is_array($products) && $products) {
        $id = (int) array_key_first($products);
    }
    $name = $id ? get_the_title($id) : '';
    $line = $name !== '' ? 'Đã thêm “' . esc_html($name) . '” vào giỏ.' : 'Đã thêm vào giỏ.';
    return '<span class="added-line">' . $line . '</span>' . thanh_lan_added_actions($id);
}, 10, 2);
add_action('woocommerce_after_single_product_summary', function () {
    global $product;
    if (!$product || !function_exists('WC') || !WC()->cart) {
        return;
    }
    $found = false;
    foreach (WC()->cart->get_cart() as $item) {
        if ((int) $item['product_id'] === (int) $product->get_id()) {
            $found = true;
            break;
        }
    }
    if (!$found) {
        return;
    }
    echo '<div class="pick-more" id="chon-them"><p>Mua thêm sản phẩm cùng nhóm bên dưới, hoặc xem giỏ hàng.</p>' . thanh_lan_added_actions($product->get_id()) . '</div>';
}, 15);
add_filter('woocommerce_output_related_products_args', function ($args) {
    $args['posts_per_page'] = 3;
    $args['columns'] = 3;
    return $args;
});
add_filter('woocommerce_related_products', function ($related, $product_id) {
    $terms = get_the_terms($product_id, 'product_cat');
    if (!$terms || is_wp_error($terms) || !function_exists('wc_get_products')) {
        return $related;
    }
    $slugs = array();
    foreach ($terms as $term) {
        $slugs[] = $term->slug;
    }
    $ids = wc_get_products(array(
        'status' => 'publish',
        'limit' => 3,
        'exclude' => array((int) $product_id),
        'category' => $slugs,
        'return' => 'ids',
        'orderby' => 'title',
        'order' => 'ASC',
    ));
    return $ids ? $ids : $related;
}, 10, 2);

if (class_exists('SVW_Shipping_Method_Ghn')) {
    class Thanh_Lan_Zone_GHN extends SVW_Shipping_Method_Ghn {
        public function __construct($instance_id = 0) {
            parent::__construct();
            thanh_lan_fill_carrier_settings($this, $instance_id);
        }
    }
}
if (class_exists('SVW_Shipping_Method_Ghtk')) {
    class Thanh_Lan_Zone_GHTK extends SVW_Shipping_Method_Ghtk {
        public function __construct($instance_id = 0) {
            parent::__construct();
            thanh_lan_fill_carrier_settings($this, $instance_id);
        }
    }
}
function thanh_lan_fill_carrier_settings($method, $instance_id) {
    $method->instance_id = absint($instance_id);
    $method->supports[] = 'shipping-zones';
    $global = get_option('woocommerce_' . $method->id . '_settings', array());
    if (!is_array($global)) {
        $global = array();
    }
    foreach (array('enabled', 'title', 'sender_province', 'sender_district', 'sender_ward', 'sender_token') as $key) {
        $value = $method->get_option($key);
        if (($value === '' || $value === null || $value === false) && isset($global[$key]) && $global[$key] !== '') {
            $value = $global[$key];
        }
        if ($key === 'enabled' && ($value === '1' || $value === 1)) {
            $value = 'yes';
        }
        $method->$key = $value;
    }
}
add_filter('woocommerce_shipping_methods', function ($methods) {
    if (isset($methods['svw_ghn']) && class_exists('Thanh_Lan_Zone_GHN')) {
        $methods['svw_ghn'] = 'Thanh_Lan_Zone_GHN';
    }
    if (isset($methods['svw_ghtk']) && class_exists('Thanh_Lan_Zone_GHTK')) {
        $methods['svw_ghtk'] = 'Thanh_Lan_Zone_GHTK';
    }
    return $methods;
}, 20);
add_filter('woocommerce_product_get_weight', 'thanh_lan_default_weight', 10, 2);
add_filter('woocommerce_product_variation_get_weight', 'thanh_lan_default_weight', 10, 2);
function thanh_lan_default_weight($weight, $product) {
    if ($weight === '' || $weight === null || (float) $weight <= 0) {
        return '0.3';
    }
    return $weight;
}
add_action('init', function () {
    if (get_option('thanh_lan_saved_weights') === 'yes' || !function_exists('wc_get_products')) {
        return;
    }
    $ids = wc_get_products(array(
        'status' => 'publish',
        'limit' => -1,
        'return' => 'ids',
    ));
    foreach ($ids as $id) {
        $product = wc_get_product($id);
        if (!$product) {
            continue;
        }
        $raw = $product->get_data()['weight'];
        if ($raw === '' || $raw === null || (float) $raw <= 0) {
            $product->set_weight('0.3');
            $product->save();
        }
    }
    update_option('thanh_lan_saved_weights', 'yes', false);
});
function thanh_lan_copy_billing_to_shipping($order) {
    if (!is_object($order) || !method_exists($order, 'get_billing_address_1')) {
        return false;
    }
    if ($order->get_shipping_address_1()) {
        return false;
    }
    if (!$order->get_billing_address_1()) {
        return false;
    }
    $fields = array('first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone');
    foreach ($fields as $field) {
        $value = $order->{'get_billing_' . $field}();
        if ($field === 'country' && $value === '') {
            $value = 'VN';
        }
        if ($value !== '' && $value !== null) {
            $order->{'set_shipping_' . $field}($value);
        }
    }
    foreach (array('province', 'district', 'ward') as $part) {
        $value = (string) $order->get_meta('_billing_svw_' . $part);
        if ($value === '' || $value === '0') {
            $value = (string) $order->get_meta('billing_svw_' . $part);
        }
        if ($value !== '' && $value !== '0') {
            $order->update_meta_data('_shipping_svw_' . $part, $value);
            $order->update_meta_data('shipping_svw_' . $part, $value);
        }
    }
    return true;
}

add_action('woocommerce_checkout_create_order', function ($order) {
    $data = array();
    if (isset($_POST['post_data'])) {
        parse_str(wp_unslash($_POST['post_data']), $data);
    }
    foreach ($_POST as $key => $value) {
        if (is_string($key) && strpos($key, 'billing_svw_') === 0) {
            $data[$key] = $value;
        }
    }
    $map = array(
        'billing_svw_province' => 'province_id',
        'billing_svw_district' => 'district_id',
        'billing_svw_ward' => 'ward_id',
    );
    foreach ($map as $field => $session_key) {
        $value = isset($data[$field]) ? wc_clean(wp_unslash($data[$field])) : '';
        if (($value === '' || $value === '0') && function_exists('WC') && WC()->session) {
            $value = (string) WC()->session->get($session_key);
        }
        if ($value !== '' && $value !== '0') {
            $order->update_meta_data($field, $value);
            $order->update_meta_data('_' . $field, $value);
        }
    }
    thanh_lan_copy_billing_to_shipping($order);
}, 20);
add_action('woocommerce_checkout_create_order_shipping_item', function ($item, $package_key, $package) {
    if ($item->get_meta('pick_province') && $item->get_meta('province')) {
        return;
    }
    foreach (thanh_lan_ghtk_route_meta($package) as $key => $value) {
        $item->add_meta_data($key, $value, true);
    }
}, 20, 3);
add_action('admin_init', function () {
    if (get_option('thanh_lan_carrier_meta_copy') === '2' || !function_exists('wc_get_orders')) {
        return;
    }
    $orders = wc_get_orders(array(
        'limit' => 30,
        'orderby' => 'date',
        'order' => 'DESC',
        'return' => 'objects',
    ));
    foreach ($orders as $order) {
        thanh_lan_repair_carrier_meta($order);
    }
    update_option('thanh_lan_carrier_meta_copy', '2', false);
});
add_action('admin_init', function () {
    if (get_option('thanh_lan_shipping_address_copy') === 'yes' || !function_exists('wc_get_orders')) {
        return;
    }
    $orders = wc_get_orders(array(
        'limit' => 30,
        'orderby' => 'date',
        'order' => 'DESC',
        'return' => 'objects',
    ));
    foreach ($orders as $order) {
        if (thanh_lan_copy_billing_to_shipping($order)) {
            $order->save();
        }
    }
    update_option('thanh_lan_shipping_address_copy', 'yes', false);
});
add_action('woocommerce_checkout_update_order_review', function ($post_data) {
    if (!function_exists('WC') || !WC()->session) {
        return;
    }
    $data = array();
    parse_str((string) $post_data, $data);
    $map = array(
        'province_id' => 'billing_svw_province',
        'district_id' => 'billing_svw_district',
        'ward_id' => 'billing_svw_ward',
    );
    foreach ($map as $session_key => $field) {
        if (!empty($data[$field])) {
            WC()->session->set($session_key, wc_clean(wp_unslash($data[$field])));
        }
    }
});
add_filter('woocommerce_cart_shipping_packages', function ($packages) {
    $payment = (function_exists('WC') && WC()->session) ? (string) WC()->session->get('chosen_payment_method') : '';
    foreach ($packages as $index => $package) {
        $packages[$index]['thanh_lan_payment'] = $payment;
        $packages[$index]['thanh_lan_ship_label'] = 'tam-tinh';
    }
    return $packages;
});
add_filter('woocommerce_cart_needs_shipping_address', '__return_false');
add_filter('woocommerce_get_country_locale_default', function ($locale) {
    $locale['phone'] = array(
        'label' => 'Số điện thoại',
        'placeholder' => 'Số điện thoại',
        'required' => false,
        'priority' => 20,
    );
    return $locale;
});
add_filter('woocommerce_get_country_locale', function ($locale) {
    $locale['VN']['address_1'] = array(
        'label' => 'Địa chỉ',
        'placeholder' => 'Số nhà, tên đường',
        'required' => true,
        'priority' => 70,
    );
    $locale['VN']['address_2'] = array(
        'label' => 'Địa chỉ thêm',
        'placeholder' => 'Ấp, tòa nhà, nếu có',
        'required' => false,
        'hidden' => false,
        'priority' => 80,
    );
    $locale['VN']['state'] = array('required' => false, 'hidden' => true);
    $locale['VN']['postcode'] = array('required' => false, 'hidden' => true);
    $locale['VN']['city'] = array('required' => false, 'hidden' => true);
    return $locale;
});
add_filter('woocommerce_checkout_fields', function ($fields) {
    if (isset($fields['billing']['billing_country'])) {
        $fields['billing']['billing_country']['required'] = false;
        $fields['billing']['billing_country']['class'] = array('thanh-lan-hide');
        $fields['billing']['billing_country']['default'] = 'VN';
    }
    if (isset($fields['billing']['billing_state'])) {
        $fields['billing']['billing_state']['required'] = false;
        $fields['billing']['billing_state']['class'] = array('thanh-lan-hide');
    }
    $rows = array(
        'billing_first_name' => array('label' => 'Tên', 'placeholder' => 'Tên người nhận', 'priority' => 10, 'class' => array('form-row-first')),
        'billing_phone' => array('label' => 'Số điện thoại', 'placeholder' => 'Số điện thoại', 'priority' => 20, 'class' => array('form-row-last'), 'required' => false),
        'billing_email' => array('label' => 'Email', 'placeholder' => 'email@gmail.com', 'priority' => 30, 'class' => array('form-row-wide')),
        'billing_svw_province' => array('priority' => 40, 'class' => array('form-row-first')),
        'billing_svw_district' => array('priority' => 50, 'class' => array('form-row-last')),
        'billing_svw_ward' => array('priority' => 60, 'class' => array('form-row-wide')),
        'billing_address_1' => array('label' => 'Địa chỉ', 'placeholder' => 'Số nhà, tên đường', 'priority' => 70, 'class' => array('form-row-wide')),
        'billing_address_2' => array('label' => 'Địa chỉ thêm', 'placeholder' => 'Ấp, tòa nhà, nếu có', 'priority' => 80, 'class' => array('form-row-wide'), 'required' => false),
    );
    foreach ($rows as $key => $conf) {
        if (!isset($fields['billing'][$key])) {
            continue;
        }
        $fields['billing'][$key] = array_merge($fields['billing'][$key], $conf);
    }
    if (isset($fields['order']['order_comments'])) {
        $fields['order']['order_comments']['label'] = 'Ghi chú đơn hàng';
        $fields['order']['order_comments']['placeholder'] = 'Ghi chú giao hàng, nếu có';
    }
    return $fields;
}, 110);
add_filter('woocommerce_package_rates', function ($rates, $package) {
    $payment = isset($package['thanh_lan_payment']) ? $package['thanh_lan_payment'] : '';
    if ($payment === '' && function_exists('WC') && WC()->session) {
        $payment = (string) WC()->session->get('chosen_payment_method');
    }
    $prepaid = ($payment === 'bacs');
    $carriers = array();
    foreach ($rates as $rate_id => $rate) {
        $method = $rate->get_method_id();
        $is_carrier = in_array($method, array('svw_shipping_ghn', 'svw_ghn', 'svw_shipping_ghtk', 'svw_ghtk'), true);
        if (!$is_carrier) {
            continue;
        }
        if ($prepaid) {
            thanh_lan_make_rate_free($rate);
        } elseif (method_exists($rate, 'set_label')) {
            $rate->set_label('Phí ship tạm tính theo đơn vị vận chuyển');
        }
        $carriers[$rate_id] = $rate;
    }
    if (count($carriers) > 1) {
        $kept_id = '';
        foreach ($carriers as $rate_id => $rate) {
            if ((float) $rate->get_cost() > 0) {
                $kept_id = $rate_id;
                break;
            }
            if ($kept_id === '') {
                $kept_id = $rate_id;
            }
        }
        $carriers = array($kept_id => $carriers[$kept_id]);
    }
    if ($prepaid && !$carriers) {
        $meta = thanh_lan_ghtk_route_meta($package);
        if ($meta) {
            $rate = new WC_Shipping_Rate('thanh_lan_ghtk_free', 'Phí ship tạm tính theo đơn vị vận chuyển — miễn phí', 0, array(), 'svw_shipping_ghtk');
            foreach ($meta as $key => $value) {
                $rate->add_meta_data($key, $value);
            }
            $carriers['thanh_lan_ghtk_free'] = $rate;
        }
    }
    if (!$prepaid && !$carriers) {
        $fee = thanh_lan_ghtk_fee($package);
        if ($fee > 0) {
            $rate = new WC_Shipping_Rate('thanh_lan_ghtk', 'Phí ship tạm tính theo đơn vị vận chuyển', $fee, array(), 'svw_shipping_ghtk');
            foreach (thanh_lan_ghtk_route_meta($package) as $key => $value) {
                $rate->add_meta_data($key, $value);
            }
            $carriers['thanh_lan_ghtk'] = $rate;
        }
    }
    return $carriers;
}, 100, 2);
add_filter('woocommerce_shipping_package_name', function () {
    return 'Đơn vị giao hàng';
});
add_filter('woocommerce_shipping_chosen_method', function ($chosen, $rates) {
    if ($chosen && isset($rates[$chosen])) {
        return $chosen;
    }
    $ids = array_keys($rates);
    return $ids ? $ids[0] : $chosen;
}, 10, 2);
add_action('woocommerce_review_order_before_order_total', function () {
    if (!function_exists('WC') || !WC()->cart || !WC()->cart->needs_shipping() || !WC()->session) {
        return;
    }
    $packages = WC()->shipping()->get_packages();
    $chosen = (array) WC()->session->get('chosen_shipping_methods', array());
    $cost = 0.0;
    $found = false;
    foreach ($packages as $index => $package) {
        $rate_id = isset($chosen[$index]) ? $chosen[$index] : '';
        if ($rate_id === '' || empty($package['rates'][$rate_id])) {
            continue;
        }
        $cost += (float) $package['rates'][$rate_id]->get_cost();
        $found = true;
    }
    if ($found) {
        $amount = $cost <= 0 ? 'Miễn phí' : wc_price($cost);
        echo '<tr class="checkout-ship-fee"><th>Phí vận chuyển</th><td data-title="Phí vận chuyển">' . wp_kses_post($amount) . '</td></tr>';
    }
});
function thanh_lan_ghtk_route_meta($package) {
    if (!class_exists('SVW_Ultility')) {
        return array();
    }
    $settings = get_option('woocommerce_svw_shipping_ghtk_settings', array());
    $dest = isset($package['destination']) ? $package['destination'] : array();
    $province = SVW_Ultility::get_detail_province(isset($dest['province']) ? $dest['province'] : '');
    $district = SVW_Ultility::get_detail_district(isset($dest['district']) ? $dest['district'] : '');
    $from_province = SVW_Ultility::get_detail_province(isset($settings['sender_province']) ? $settings['sender_province'] : '');
    $from_district = SVW_Ultility::get_detail_district(isset($settings['sender_district']) ? $settings['sender_district'] : '');
    if ($province === '' || $district === '' || $from_province === '' || $from_district === '') {
        return array();
    }
    $weight = 0.0;
    if (!empty($package['contents'])) {
        foreach ($package['contents'] as $item) {
            $product = isset($item['data']) ? $item['data'] : null;
            $item_weight = $product ? (float) $product->get_weight() : 0;
            if ($item_weight <= 0) {
                $item_weight = 0.3;
            }
            $weight += $item_weight * max(1, (int) $item['quantity']);
        }
    }
    if (get_option('woocommerce_weight_unit') === 'g') {
        $weight = $weight / 1000;
    }
    if ($weight <= 0) {
        $weight = 0.3;
    }
    return array(
        'pick_province' => $from_province,
        'pick_district' => $from_district,
        'province' => $province,
        'district' => $district,
        'total_weight' => $weight,
    );
}

function thanh_lan_repair_carrier_meta($order) {
    if (!class_exists('SVW_Ultility') || !is_object($order) || !method_exists($order, 'get_items')) {
        return false;
    }
    $settings = get_option('woocommerce_svw_shipping_ghtk_settings', array());
    $from_province = SVW_Ultility::get_detail_province(isset($settings['sender_province']) ? $settings['sender_province'] : '');
    $from_district = SVW_Ultility::get_detail_district(isset($settings['sender_district']) ? $settings['sender_district'] : '');
    $province_id = (string) $order->get_meta('_shipping_svw_province');
    if ($province_id === '') {
        $province_id = (string) $order->get_meta('_billing_svw_province');
    }
    $district_id = (string) $order->get_meta('_shipping_svw_district');
    if ($district_id === '') {
        $district_id = (string) $order->get_meta('_billing_svw_district');
    }
    $province = SVW_Ultility::get_detail_province($province_id);
    $district = SVW_Ultility::get_detail_district($district_id);
    if ($from_province === '' || $from_district === '' || $province === '' || $district === '') {
        return false;
    }
    $weight = 0.0;
    foreach ($order->get_items() as $product_item) {
        $product = $product_item->get_product();
        $item_weight = $product ? (float) $product->get_weight() : 0.3;
        if ($item_weight <= 0) {
            $item_weight = 0.3;
        }
        $weight += $item_weight * max(1, (int) $product_item->get_quantity());
    }
    if (get_option('woocommerce_weight_unit') === 'g') {
        $weight = $weight / 1000;
    }
    if ($weight <= 0) {
        $weight = 0.3;
    }
    $changed = false;
    foreach ($order->get_items('shipping') as $item) {
        $current = (float) $item->get_meta('total_weight');
        $needs_places = !$item->get_meta('pick_province') || !$item->get_meta('province');
        $needs_weight = abs($current - $weight) > 1;
        if (!$needs_places && !$needs_weight) {
            continue;
        }
        $item->update_meta_data('pick_province', $from_province);
        $item->update_meta_data('pick_district', $from_district);
        $item->update_meta_data('province', $province);
        $item->update_meta_data('district', $district);
        $item->update_meta_data('total_weight', $weight);
        $item->save();
        $changed = true;
    }
    return $changed;
}

function thanh_lan_make_rate_free($rate) {
    if (!is_object($rate)) {
        return;
    }
    if (method_exists($rate, 'set_cost')) {
        $rate->set_cost(0);
    }
    if (method_exists($rate, 'set_taxes')) {
        $rate->set_taxes(array());
    }
    $label = 'Phí ship tạm tính theo đơn vị vận chuyển — miễn phí';
    if (method_exists($rate, 'set_label')) {
        $rate->set_label($label);
    }
}

function thanh_lan_connect_prepaid_carrier($order) {
    if (!is_object($order) || !method_exists($order, 'get_payment_method') || $order->get_payment_method() !== 'bacs') {
        return false;
    }
    $changed = false;
    if (!$order->get_items('shipping')) {
        $item = new WC_Order_Item_Shipping();
        $item->set_method_id('svw_shipping_ghtk');
        $item->set_method_title('GHTK — miễn phí');
        $item->set_total(0);
        $order->add_item($item);
        $changed = true;
    }
    foreach ($order->get_items('shipping') as $item) {
        $method = (string) $item->get_method_id();
        if (strpos($method, 'ghn') !== false || strpos($method, 'ghtk') !== false) {
            continue;
        }
        $item->set_method_id('svw_shipping_ghtk');
        $item->set_method_title('GHTK — miễn phí');
        $item->set_total(0);
        $item->save();
        $changed = true;
    }
    thanh_lan_repair_carrier_meta($order);
    if ($changed) {
        $order->set_shipping_total(0);
        $order->save();
    }
    return $changed;
}

add_action('add_meta_boxes', function () {
    if (!is_admin() || !function_exists('wc_get_order')) {
        return;
    }
    $id = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0;
    if (!$id && isset($_GET['post'])) {
        $id = absint(wp_unslash($_GET['post']));
    }
    if (!$id) {
        return;
    }
    $order = wc_get_order($id);
    if ($order) {
        thanh_lan_connect_prepaid_carrier($order);
    }
}, 1);

function thanh_lan_waybill_panel($order_id) {
    static $shown = array();
    $order_id = absint($order_id);
    if (!$order_id || isset($shown[$order_id]) || !function_exists('wc_get_order')) {
        return;
    }
    $order = wc_get_order($order_id);
    if (!$order) {
        return;
    }
    $shown[$order_id] = true;
    $note = get_transient('thanh_lan_waybill_note_' . get_current_user_id());
    if (is_string($note) && $note !== '') {
        delete_transient('thanh_lan_waybill_note_' . get_current_user_id());
        echo '<p class="thanh-lan-waybill-note">' . esc_html($note) . '</p>';
    }
    echo '<div class="thanh-lan-waybill">';
    foreach (array('ghtk' => 'GHTK', 'ghn' => 'GHN') as $carrier => $label) {
        $meta = $carrier === 'ghn' ? '_ghn_code' : '_ghtk_code';
        $code = (string) $order->get_meta($meta);
        if ($code === '') {
            $code = (string) get_post_meta($order_id, $meta, true);
        }
        echo '<p><strong>' . esc_html($label) . '</strong><br />';
        if ($code !== '') {
            $print = $carrier === 'ghn' ? 'https://khachhang.ghn.vn/manage-order' : 'https://khachhang.giaohangtietkiem.vn/web/van-hanh/don-hang';
            echo 'Mã vận đơn: <strong>' . esc_html($code) . '</strong><br />';
            echo '<a class="button" href="' . esc_url($print) . '" target="_blank" rel="noopener">In vận đơn ' . esc_html($label) . '</a>';
        } else {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('thanh_lan_waybill');
            echo '<input type="hidden" name="action" value="thanh_lan_waybill" />';
            echo '<input type="hidden" name="order_id" value="' . esc_attr((string) $order_id) . '" />';
            echo '<input type="hidden" name="carrier" value="' . esc_attr($carrier) . '" />';
            echo '<button type="submit" class="button button-primary">Tạo vận đơn ' . esc_html($label) . '</button>';
            echo '</form>';
        }
        echo '</p>';
    }
    echo '</div>';
}

add_action('svw_woocommerce_shipping_actions_start', 'thanh_lan_waybill_panel');

add_action('add_meta_boxes', function () {
    if (!function_exists('wc_get_page_screen_id')) {
        return;
    }
    add_meta_box('thanh_lan_waybill', 'GHTK và GHN', function ($post_or_order) {
        $id = ($post_or_order instanceof WC_Order) ? $post_or_order->get_id() : (is_object($post_or_order) ? (int) $post_or_order->ID : 0);
        thanh_lan_waybill_panel($id);
    }, array('shop_order', wc_get_page_screen_id('shop-order')), 'side', 'high');
}, 30);

add_action('admin_post_thanh_lan_waybill', function () {
    if (!current_user_can('edit_shop_orders') && !current_user_can('manage_woocommerce')) {
        wp_die('Chị chưa có quyền tạo vận đơn.');
    }
    check_admin_referer('thanh_lan_waybill');
    $order_id = isset($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0;
    $carrier = isset($_POST['carrier']) ? sanitize_key(wp_unslash($_POST['carrier'])) : '';
    $order = $order_id ? wc_get_order($order_id) : false;
    $back = $order ? $order->get_edit_order_url() : admin_url();
    if (!$order || !in_array($carrier, array('ghtk', 'ghn'), true) || !function_exists('thanh_lan_desk_push_ghtk')) {
        wp_safe_redirect($back);
        exit;
    }
    $result = $carrier === 'ghn' ? thanh_lan_desk_push_ghn($order) : thanh_lan_desk_push_ghtk($order);
    $message = is_wp_error($result) ? $result->get_error_message() : ('Đã tạo vận đơn ' . strtoupper($carrier) . ': ' . $result);
    set_transient('thanh_lan_waybill_note_' . get_current_user_id(), $message, MINUTE_IN_SECONDS);
    wp_safe_redirect($back);
    exit;
});

add_action('admin_head', function () {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || (strpos((string) $screen->id, 'shop_order') === false && strpos((string) $screen->id, 'woocommerce_page_wc-orders') === false)) {
        return;
    }
    echo '<style>#woocommerce-shipping-actions .svw-create-order,#woocommerce-shipping-actions .cd-popup,#woocommerce-shipping-actions .svw-exits{display:none !important}.thanh-lan-waybill p{margin:0 0 12px}.thanh-lan-waybill .button{margin-top:6px}.thanh-lan-waybill-note{padding:8px 10px;background:#f3f8fc;border-radius:8px}</style>';
});

function thanh_lan_ghtk_fee($package) {
    if (!defined('SVW_API_GHTK_URL') || !class_exists('SVW_Ultility')) {
        return 0;
    }
    $settings = get_option('woocommerce_svw_shipping_ghtk_settings', array());
    if (empty($settings['sender_token'])) {
        return 0;
    }
    $dest = isset($package['destination']) ? $package['destination'] : array();
    $province = SVW_Ultility::get_detail_province(isset($dest['province']) ? $dest['province'] : '');
    $district = SVW_Ultility::get_detail_district(isset($dest['district']) ? $dest['district'] : '');
    $from_province = SVW_Ultility::get_detail_province(isset($settings['sender_province']) ? $settings['sender_province'] : '');
    $from_district = SVW_Ultility::get_detail_district(isset($settings['sender_district']) ? $settings['sender_district'] : '');
    if ($province === '' || $district === '' || $from_province === '' || $from_district === '') {
        return 0;
    }
    $weight = 0.0;
    if (!empty($package['contents'])) {
        foreach ($package['contents'] as $item) {
            $product = isset($item['data']) ? $item['data'] : null;
            $item_weight = $product ? (float) $product->get_weight() : 0;
            if ($item_weight <= 0) {
                $item_weight = 0.3;
            }
            $weight += $item_weight * max(1, (int) $item['quantity']);
        }
    }
    if (get_option('woocommerce_weight_unit') === 'g') {
        $weight = $weight / 1000;
    }
    if ($weight <= 0) {
        $weight = 0.3;
    }
    $key = 'tl_ghtk_' . md5($from_province . '|' . $from_district . '|' . $province . '|' . $district . '|' . $weight);
    $cached = get_transient($key);
    if ($cached !== false) {
        return (float) $cached;
    }
    $response = wp_remote_get(SVW_API_GHTK_URL . '/services/shipment/fee?' . http_build_query(array(
        'pick_province' => $from_province,
        'pick_district' => $from_district,
        'province' => $province,
        'district' => $district,
        'weight' => $weight,
    )), array(
        'timeout' => 20,
        'headers' => array('Token' => $settings['sender_token']),
    ));
    $fee = 0.0;
    if (!is_wp_error($response)) {
        $data = json_decode(wp_remote_retrieve_body($response));
        if (isset($data->fee->fee) && (float) $data->fee->fee > 0) {
            $fee = (float) $data->fee->fee;
        }
    }
    set_transient($key, $fee, $fee > 0 ? 15 * MINUTE_IN_SECONDS : MINUTE_IN_SECONDS);
    return $fee;
}
add_filter('gettext', function ($translated, $text, $domain) {
    if ($domain !== 'woocommerce') {
        return $translated;
    }
    $shop_words = array(
        'Description' => 'Mô tả',
        'Related products' => 'Sản phẩm liên quan',
        'Add to cart' => 'Thêm vào giỏ',
        'View cart' => 'Xem giỏ hàng',
        'Cart' => 'Giỏ hàng',
        'Checkout' => 'Thanh toán',
        'Place order' => 'Tiếp Tục Đặt Đơn',
        'Proceed to checkout' => 'Đến trang thanh toán',
        'Update cart' => 'Cập nhật giỏ',
        'Subtotal' => 'Tạm tính',
        'Total' => 'Tổng',
        'Shipping' => 'Vận chuyển',
        'Read more' => 'Xem sản phẩm',
        'Continue shopping' => 'Tiếp tục mua',
        '&ldquo;%s&rdquo; has been added to your cart.' => 'Đã thêm “%s” vào giỏ hàng.',
        'Billing details' => 'Thông tin nhận hàng',
        'Additional information' => 'Ghi chú',
        'Your order' => 'Đơn hàng',
        'Have a coupon?' => 'Có mã giảm giá?',
        'Click here to enter your code' => 'Bấm để nhập mã',
        'Order notes' => 'Ghi chú đơn hàng',
        'No shipping method has been selected. Please double check your address, or contact us if you need any help.' => 'Chưa tính được phí vận chuyển. Chị chọn đủ Tỉnh, Quận/Huyện và Phường/Xã. Nếu chuyển khoản trước thì phí ship là miễn phí.',
        'There are no shipping options available. Please ensure that your address has been entered correctly, or contact us if you need any help.' => 'Chưa tính được phí vận chuyển. Chị chọn đủ Tỉnh, Quận/Huyện và Phường/Xã.',
        'Notes about your order, e.g. special notes for delivery.' => 'Ghi chú giao hàng, nếu có',
    );
    if (isset($shop_words[$text])) {
        return $shop_words[$text];
    }
    return $translated;
}, 10, 3);

add_action('admin_footer', function () {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || $screen->id !== 'shop_order' || empty($_GET['post'])) {
        return;
    }
    $order = wc_get_order(absint($_GET['post']));
    if (!$order || $order->get_payment_method() !== 'cod') {
        return;
    }
    $total = (int) round((float) $order->get_total());
    echo '<script>document.querySelectorAll(".svw-submit-order-shipping-ghtk,.svw-submit-order-shipping-ghn").forEach(function(button){button.setAttribute("data-pick_money","' . esc_js((string) $total) . '");});document.querySelectorAll("label").forEach(function(label){if(label.textContent.indexOf("Thu Hộ")===-1)return;var cell=label.closest(".svw-col-7");if(cell&&cell.nextElementSibling){cell.nextElementSibling.textContent="' . esc_js((string) $total) . ' VNĐ";}});</script>';
});

remove_action('woocommerce_before_shop_loop', 'woocommerce_result_count', 20);
remove_action('woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 30);

add_filter('document_title_parts', function ($parts) {
    if (is_404()) {
        $parts['title'] = 'Trang này không còn';
    }
    if (function_exists('is_cart') && is_cart()) {
        $parts['title'] = 'Giỏ hàng';
    }
    if (function_exists('is_checkout') && is_checkout() && !is_order_received_page()) {
        $parts['title'] = 'Thanh toán';
    }
    return $parts;
});

function thanh_lan_product_blurb() {
    global $product;
    if (!$product) {
        return;
    }
    $text = trim(wp_strip_all_tags($product->get_short_description()));
    if ($text === '') {
        return;
    }
    echo '<p class="product-blurb">' . esc_html($text) . '</p>';
}
add_action('woocommerce_after_shop_loop_item_title', 'thanh_lan_product_blurb', 8);

function thanh_lan_use_label($product_id) {
    $terms = get_the_terms($product_id, 'product_cat');
    $slugs = array();
    if ($terms && !is_wp_error($terms)) {
        foreach ($terms as $term) {
            $slugs[] = $term->slug;
        }
    }
    if (in_array('cham-soc-bau', $slugs, true)) {
        return array('Bầu và mẹ sau sinh', 'for-both');
    }
    if (in_array('cham-soc-be', $slugs, true)) {
        return array('Bé', 'for-baby');
    }
    if (in_array('cham-soc-me', $slugs, true)) {
        return array('Mẹ sau sinh', 'for-mother');
    }
    return array('', '');
}

function thanh_lan_product_label() {
    global $product;
    if (!$product) {
        return;
    }
    list($text, $class) = thanh_lan_use_label($product->get_id());
    if ($text === '') {
        return;
    }
    echo '<p class="product-label ' . esc_attr($class) . '">' . esc_html($text) . '</p>';
}
add_action('woocommerce_shop_loop_item_title', 'thanh_lan_product_label', 5);
add_action('woocommerce_single_product_summary', 'thanh_lan_product_label', 4);

function thanh_lan_is_tram($product) {
    return $product && $product->get_slug() === 'tinh-dau-tram-bao-ngoc';
}


function thanh_lan_render_slider($slides) {
    echo '<div class="images product-slider" data-product-slider>';
    echo '<div class="product-slides">';
    foreach ($slides as $slide) {
        if ($slide[0] === 'video') {
            $url = wp_get_attachment_url($slide[1]);
            echo '<video class="product-slide" controls playsinline preload="metadata" aria-label="' . esc_attr($slide[2]) . '"><source src="' . esc_url($url) . '" type="video/mp4" /></video>';
            continue;
        }
        $image = wp_get_attachment_image($slide[1], 'large', false, array(
            'class' => 'product-slide',
            'alt' => $slide[2],
            'loading' => 'eager',
        ));
        echo $image ? $image : '';
    }
    echo '</div>';
    echo '<button class="product-nav prev" type="button" aria-label="Ảnh trước">‹</button>';
    echo '<button class="product-nav next" type="button" aria-label="Ảnh sau">›</button>';
    echo '<div class="product-dots">';
    foreach ($slides as $index => $slide) {
        echo '<button type="button" aria-label="Xem ảnh ' . ($index + 1) . '"></button>';
    }
    echo '</div></div>';
}

function thanh_lan_product_slider() {
    global $product;
    if (!$product) {
        return;
    }
    if (thanh_lan_is_tram($product)) {
        thanh_lan_render_slider(array(
            array('image', 325, 'Chai tinh dầu tràm Bảo Ngọc 50 ml'),
            array('image', 323, 'Hộp tinh dầu tràm Bảo Ngọc 50 ml'),
            array('image', 326, 'Chai tinh dầu tràm Bảo Ngọc đặt trên đá giữa lá tràm'),
            array('image', 327, 'Chai tinh dầu tràm Bảo Ngọc đặt trên đá cạnh suối'),
            array('video', 324, 'Video tinh dầu tràm Bảo Ngọc'),
        ));
        return;
    }
    $ids = array();
    $thumb = (int) $product->get_image_id();
    if ($thumb) {
        $ids[] = $thumb;
    }
    foreach ($product->get_gallery_image_ids() as $id) {
        $id = (int) $id;
        if ($id && !in_array($id, $ids, true)) {
            $ids[] = $id;
        }
    }
    if (count($ids) < 2) {
        woocommerce_show_product_images();
        return;
    }
    $slides = array();
    foreach ($ids as $id) {
        $alt = get_post_meta($id, '_wp_attachment_image_alt', true);
        if ($alt === '') {
            $alt = $product->get_name();
        }
        $slides[] = array('image', $id, $alt);
    }
    thanh_lan_render_slider($slides);
}
remove_action('woocommerce_before_single_product_summary', 'woocommerce_show_product_images', 20);
add_action('woocommerce_before_single_product_summary', 'thanh_lan_product_slider', 20);

function thanh_lan_shop_note() {
    echo '<p class="shop-note">Sản phẩm được phân phối trong hệ thống Thanh Lan Spa và các cơ sở chăm sóc mẹ &amp; bé các bệnh viện Xuyên Á trên toàn quốc. Liên hệ để được báo giá sỉ.</p>';
}
add_action('woocommerce_before_shop_loop', 'thanh_lan_shop_note', 5);
add_action('woocommerce_before_single_product', 'thanh_lan_shop_note', 5);

remove_action('wp_head', 'wp_site_icon', 99);

add_action('wp_head', function () {
    $base = trailingslashit(get_template_directory_uri()) . 'assets/';
    $share = $base . 'share-thanh-lan.png';
    $title = wp_get_document_title();
    $desc = 'Mẹ và bé, trước và sau sinh. Thanh Lan Spa chăm sóc mẹ bầu, mẹ sau sinh và bé. Hotline 0975.399.319.';
    if (is_singular()) {
        $excerpt = trim(wp_strip_all_tags(get_the_excerpt()));
        if ($excerpt !== '') {
            $desc = wp_html_excerpt($excerpt, 180, '…');
        }
        $url = get_permalink();
    } else {
        global $wp;
        $path = isset($wp->request) ? trim((string) $wp->request, '/') : '';
        $url = $path === '' ? home_url('/') : home_url('/' . $path . '/');
    }
    echo '<link rel="icon" href="' . esc_url($base . 'favicon.ico') . '" sizes="any" />' . "\n";
    echo '<link rel="icon" href="' . esc_url($base . 'favicon-32.png') . '" type="image/png" sizes="32x32" />' . "\n";
    echo '<link rel="icon" href="' . esc_url($base . 'favicon-192.png') . '" type="image/png" sizes="192x192" />' . "\n";
    echo '<link rel="apple-touch-icon" href="' . esc_url($base . 'apple-touch-icon.png') . '" />' . "\n";
    echo '<meta property="og:locale" content="vi_VN" />' . "\n";
    echo '<meta property="og:type" content="website" />' . "\n";
    echo '<meta property="og:site_name" content="Thanh Lan Spa" />' . "\n";
    echo '<meta property="og:title" content="' . esc_attr($title) . '" />' . "\n";
    echo '<meta property="og:description" content="' . esc_attr($desc) . '" />' . "\n";
    echo '<meta property="og:url" content="' . esc_url($url) . '" />' . "\n";
    echo '<meta property="og:image" content="' . esc_url($share) . '" />' . "\n";
    echo '<meta property="og:image:secure_url" content="' . esc_url($share) . '" />' . "\n";
    echo '<meta property="og:image:type" content="image/png" />' . "\n";
    echo '<meta property="og:image:width" content="1200" />' . "\n";
    echo '<meta property="og:image:height" content="630" />' . "\n";
    echo '<meta property="og:image:alt" content="Thanh Lan Spa — Mẹ và bé, trước và sau sinh" />' . "\n";
    echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
    echo '<meta name="twitter:title" content="' . esc_attr($title) . '" />' . "\n";
    echo '<meta name="twitter:description" content="' . esc_attr($desc) . '" />' . "\n";
    echo '<meta name="twitter:image" content="' . esc_url($share) . '" />' . "\n";
}, 1);

function thanh_lan_privacy_url() {
    $id = (int) get_option('thanh_lan_privacy_page', 0);
    if ($id && get_post_status($id) === 'publish') {
        return get_permalink($id);
    }
    return home_url('/chinh-sach-bao-mat/');
}

function thanh_lan_privacy_html() {
    $phone = '0975.399.319';
    $mail = 'thanhlanspa238@gmail.com';
    $html = '<main class="policy">';
    $html .= '<h1>Chính sách bảo mật</h1>';
    $html .= '<p class="updated">Áp dụng cho thông tin đơn hàng và địa chỉ giao hàng. Cập nhật ngày 3/12/2026.</p>';
    $html .= '<p class="callout">Khi đặt hàng, khách để lại họ tên, số điện thoại và địa chỉ để Thanh Lan Spa giao đúng đơn. Những thông tin này chỉ dùng cho việc giao hàng và chăm sóc đơn.</p>';
    $html .= '<h2>Thông tin chúng tôi nhận khi khách đặt hàng</h2><ul>';
    $html .= '<li>Họ tên người nhận.</li>';
    $html .= '<li>Số điện thoại để shipper và cửa hàng liên hệ.</li>';
    $html .= '<li>Địa chỉ giao hàng: số nhà, đường, phường hoặc xã, quận hoặc huyện, tỉnh hoặc thành phố.</li>';
    $html .= '<li>Sản phẩm, số lượng và ghi chú đơn.</li>';
    $html .= '<li>Cách thanh toán: chuyển khoản trước hoặc ship COD, trả khi nhận hàng.</li>';
    $html .= '</ul>';
    $html .= '<h2>Những thông tin này dùng để làm gì</h2><ul>';
    $html .= '<li>Giao hàng đúng người, đúng địa chỉ.</li>';
    $html .= '<li>Gọi hoặc nhắn khi cần xác nhận đơn và giờ nhận.</li>';
    $html .= '<li>Đối soát đơn, phí ship và hỗ trợ nếu đơn cần kiểm tra lại.</li>';
    $html .= '<li>Chuyển tên, số điện thoại và địa chỉ cho đơn vị vận chuyển đang giao đơn đó, là GHTK hoặc GHN, để họ lấy hàng và giao hàng.</li>';
    $html .= '</ul>';
    $html .= '<h2>Chúng tôi không làm những việc này</h2><ul>';
    $html .= '<li>Không bán số điện thoại, địa chỉ hay nội dung đơn cho bên quảng cáo.</li>';
    $html .= '<li>Không gửi thông tin khách cho người không liên quan đến đơn hàng.</li>';
    $html .= '<li>Không lưu số thẻ ngân hàng. Tiền chuyển khoản vào tài khoản của công ty.</li>';
    $html .= '</ul>';
    $html .= '<h2>Thời gian lưu</h2>';
    $html .= '<p>Thông tin được lưu cùng đơn hàng trên website để cửa hàng tra cứu và giao hàng. Khi khách muốn sửa hoặc xóa, cửa hàng xử lý theo yêu cầu nếu đơn không còn nghĩa vụ giao nhận.</p>';
    $html .= '<h2>Liên hệ khi cần sửa thông tin</h2>';
    $html .= '<p>CÔNG TY TNHH TM&amp;DV THANH LAN, số 77 đường 537, Ấp Bàu Trăn, Xã Nhuận Đức, TPHCM. Hotline ' . esc_html($phone) . '. Email ' . esc_html($mail) . '.</p>';
    $html .= '</main>';
    return $html;
}

function thanh_lan_privacy_ensure() {
    if (wp_doing_ajax()) {
        return;
    }
    $id = (int) get_option('thanh_lan_privacy_page', 0);
    $page = $id ? get_post($id) : null;
    if (!$page || $page->post_type !== 'page' || $page->post_status !== 'publish') {
        $found = get_page_by_path('chinh-sach-bao-mat');
        if ($found) {
            $id = (int) $found->ID;
            if ($found->post_status !== 'publish') {
                wp_update_post(array('ID' => $id, 'post_status' => 'publish'));
            }
        } else {
            $created = wp_insert_post(array(
                'post_title' => 'Chính sách bảo mật',
                'post_name' => 'chinh-sach-bao-mat',
                'post_status' => 'publish',
                'post_type' => 'page',
                'post_content' => 'Chính sách bảo mật thông tin đơn hàng và địa chỉ giao hàng của Thanh Lan Spa.',
            ));
            $id = is_wp_error($created) ? 0 : (int) $created;
        }
        if ($id) {
            update_option('thanh_lan_privacy_page', $id, false);
        }
    }
    if ($id && (int) get_option('wp_page_for_privacy_policy') !== $id) {
        update_option('wp_page_for_privacy_policy', $id);
    }
}

add_action('init', 'thanh_lan_privacy_ensure', 20);

add_filter('the_content', function ($content) {
    if (!is_page('chinh-sach-bao-mat')) {
        return $content;
    }
    return thanh_lan_privacy_html();
});

add_filter('woocommerce_get_privacy_policy_text', function ($text, $type) {
    if ($type !== 'checkout') {
        return $text;
    }
    $url = thanh_lan_privacy_url();
    return 'Thông tin đơn hàng, số điện thoại và địa chỉ giao hàng được dùng để ship hàng cho bạn. Xem <a class="woocommerce-privacy-policy-link" target="_blank" href="' . esc_url($url) . '">chính sách bảo mật</a>.';
}, 20, 2);

$thanh_lan_report = get_template_directory() . '/report.php';
if (is_readable($thanh_lan_report)) {
    require_once $thanh_lan_report;
}
require_once get_template_directory() . '/shop-desk.php';

if (!defined('ABSPATH')) {
    exit;
}

add_action('init', 'thanh_lan_sync_service_copy', 40);

function thanh_lan_pack_list($items) {
    return '<ul class="clean"><li>' . implode('</li><li>', $items) . '</li></ul>';
}

function thanh_lan_mother_list($counts, $shape) {
    $body = 'Massage body kết hợp thiết bị trị liệu sóng ánh sáng, giảm cơn đau và khai thông kinh mạch';
    return thanh_lan_pack_list(array(
        'Gội đầu thảo dược: ' . $counts[0] . ' lần',
        'Chăm sóc da mặt: ' . $counts[1] . ' lần',
        'Giảm bọng mắt: ' . $counts[2] . ' lần',
        'Massage ngực, thông tuyến sữa (theo tình trạng)',
        $body . ': ' . $counts[3] . ' lần',
        'Làm sáng nách: ' . $counts[4] . ' lần',
        $shape . ': ' . $counts[5] . ' lần',
        'Tẩy tế bào chết body: ' . $counts[6] . ' lần',
        'Ủ trắng body: ' . $counts[7] . ' lần',
        'Thoa rượu gừng, nghệ: ' . $counts[8] . ' lần',
        'Xông thảo dược toàn thân: ' . $counts[9] . ' lần',
        'Xông vùng kín: ' . $counts[10] . ' lần',
        'Ngâm chân muối thảo dược: ' . $counts[11] . ' lần',
        'Ủ ấm cơ thể bằng chăn điện: ' . $counts[12] . ' lần',
        'Cốt nhàu: ' . $counts[13] . ' chai',
    ));
}

function thanh_lan_replace_pack($html, $heading, $list) {
    $pattern = '/(<h3>' . preg_quote($heading, '/') . '<\/h3>\s*<p class="price">[^<]*<\/p>\s*<p>[^<]*<\/p>\s*)<ul class="clean">.*?<\/ul>/s';
    $replaced = preg_replace($pattern, '$1' . $list, $html, 1, $count);
    return $count ? $replaced : $html;
}

function thanh_lan_shrink_upload($relative, &$log) {
    static $done = array();
    if (isset($done[$relative])) {
        return $done[$relative];
    }
    $path = WP_CONTENT_DIR . '/uploads/' . $relative;
    if (!is_readable($path) || !function_exists('imagecreatetruecolor')) {
        return $done[$relative] = $relative;
    }
    $bytes = filesize($path);
    $jpg_rel = preg_replace('/\.(png|jpe?g|webp)$/i', '.jpg', $relative);
    $jpg_path = WP_CONTENT_DIR . '/uploads/' . $jpg_rel;
    if ($jpg_rel !== $relative && is_file($jpg_path) && $bytes !== false && filesize($jpg_path) > 0 && filesize($jpg_path) < $bytes) {
        return $done[$relative] = $jpg_rel;
    }
    if ($bytes !== false && $bytes < 280000) {
        return $relative;
    }
    $info = @getimagesize($path);
    if (!$info) {
        return $relative;
    }
    switch ($info[2]) {
        case IMAGETYPE_JPEG:
            $src = @imagecreatefromjpeg($path);
            break;
        case IMAGETYPE_PNG:
            $src = @imagecreatefrompng($path);
            break;
        case IMAGETYPE_WEBP:
            $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null;
            break;
        default:
            $src = null;
    }
    if (!$src) {
        $log[] = 'skip ' . $relative;
        return $relative;
    }
    $w = (int) $info[0];
    $h = (int) $info[1];
    $max = 1400;
    $scale = min(1, $max / max($w, $h));
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    $white = imagecolorallocate($dst, 255, 255, 255);
    imagefilledrectangle($dst, 0, 0, $nw, $nh, $white);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($src);
    $jpg = preg_replace('/\.(png|jpe?g|webp)$/i', '.jpg', $path);
    $tmp = $jpg . '.tmp';
    imagejpeg($dst, $tmp, 76);
    imagedestroy($dst);
    if (!is_file($tmp)) {
        return $relative;
    }
    $saved = filesize($tmp);
    if ($saved === false || ($bytes !== false && $saved >= $bytes && $jpg === $path)) {
        unlink($tmp);
        return $relative;
    }
    if (!@rename($tmp, $jpg)) {
        unlink($tmp);
        return $relative;
    }
    $new = preg_replace('/\.(png|jpe?g|webp)$/i', '.jpg', $relative);
    $log[] = $relative . ' ' . (int) $bytes . ' -> ' . $new . ' ' . (int) $saved;
    return $done[$relative] = $new;
}

function thanh_lan_shrink_html($html, &$log) {
    if (!preg_match_all('#/wp-content/uploads/(2026/11/[^"\'?\s>]+\.(?:png|jpe?g|webp))#i', $html, $matches)) {
        return $html;
    }
    foreach (array_unique($matches[1]) as $relative) {
        $new = thanh_lan_shrink_upload($relative, $log);
        if ($new !== $relative) {
            $html = str_replace('uploads/' . $relative, 'uploads/' . $new, $html);
        }
    }
    return $html;
}

function thanh_lan_sync_service_copy() {
    if (get_option('thanh_lan_service_copy_v') === '7') {
        return;
    }
    if (get_transient('thanh_lan_service_copy_lock')) {
        return;
    }
    set_transient('thanh_lan_service_copy_lock', '1', 3 * MINUTE_IN_SECONDS);
    kses_remove_filters();
    $log = array();

    $basic = 'Định hình săn chắc bụng';
    $ems = 'Định hình vóc dáng bằng máy EMS';
    $lists = array(
        '30 ngày cơ bản' => thanh_lan_mother_list(array(5, 6, 15, 6, 15, 15, 5, 5, 20, 5, 20, 15, 20, 3), $basic),
        '20 ngày cơ bản' => thanh_lan_mother_list(array(4, 4, 10, 5, 10, 10, 4, 4, 10, 4, 15, 10, 10, 2), $basic),
        '10 ngày cơ bản' => thanh_lan_mother_list(array(2, 2, 5, 2, 5, 5, 2, 2, 7, 2, 4, 4, 7, 1), $basic),
        '10 ngày VIP' => thanh_lan_mother_list(array(2, 2, 5, 2, 5, 5, 2, 2, 7, 2, 4, 4, 7, 1), $basic),
        '20 ngày VIP' => thanh_lan_mother_list(array(4, 4, 10, 5, 10, 10, 4, 4, 10, 4, 15, 10, 10, 2), $ems),
        '30 ngày VIP' => thanh_lan_mother_list(array(5, 6, 15, 6, 15, 15, 5, 5, 20, 5, 20, 15, 20, 3), $ems),
    );

    $pages = get_posts(array(
        'post_type' => 'page',
        'post_status' => 'publish',
        'posts_per_page' => 20,
        'post_name__in' => array('cham-soc-me-be', 'giam-eo', 'dich-vu', 'tam-be', 'thong-tac-tia-sua'),
    ));
    $front_id = (int) get_option('page_on_front');
    if ($front_id) {
        $front = get_post($front_id);
        if ($front) {
            $pages[] = $front;
        }
    }
    $log[] = 'front ' . $front_id . ' ' . implode(',', array_map(function ($page) {
        return $page->post_name;
    }, $pages));
    foreach ($pages as $page) {
        $html = $page->post_content;
        $orig = $html;
        if ($page->post_name === 'cham-soc-me-be') {
            $html = str_replace('<h3>10 ngày VIP</h3>', '<h3>10 ngày cơ bản</h3>', $html);
            $html = str_replace('Gói mẹ 10 ngày VIP, 4.500.000đ', 'Gói mẹ 10 ngày cơ bản, 4.500.000đ', $html);
            foreach ($lists as $heading => $list) {
                $html = thanh_lan_replace_pack($html, $heading, $list);
            }
            if (preg_match('/<h2>Gói VIP<\/h2>\s*<div class="grid packs">\s*(<article class="panel">(?:(?!<\/article>).)*<h3>10 ngày cơ bản<\/h3>(?:(?!<\/article>).)*<\/article>)/s', $html, $found)) {
                $article = $found[1];
                $html = preg_replace('/<h2>Gói VIP<\/h2>\s*<div class="grid packs">\s*' . preg_quote($article, '/') . '/', '<h2>Gói VIP</h2><div class="grid packs">', $html, 1);
                $html = preg_replace('/(<h2>Gói cơ bản<\/h2>\s*<p class="intro">.*?<\/p>\s*<div class="grid packs">)/s', '$1' . $article, $html, 1);
            }
            $notes = array(
                'Nằm máy rung giảm eo, cam kết giảm từ 7 đến 15 cm 3 vòng bụng.',
                'Nằm máy rung giảm eo, cam kết giảm từ 15 đến 30 cm 3 vòng bụng.',
            );
            $gift = 'Nhàu là sản phẩm tặng kèm, không quy đổi dưới bất kỳ hình thức nào.';
            foreach ($notes as $note) {
                $from = '<p class="pack-note">' . $note . '</p>';
                $to = $from . '<p class="pack-note">' . $gift . '</p>';
                if (strpos($html, $to) === false) {
                    $html = str_replace($from, $to, $html);
                }
            }
        }
        if ($page->post_name === 'giam-eo' && strpos($html, '8.500.000đ') !== false) {
            $block = '<h2>Trong liệu trình mẹ</h2><p class="intro">Định hình eo nằm trong gói mẹ 20 ngày và 30 ngày. Gói cơ bản dùng bài săn chắc bụng. Gói VIP dùng máy EMS và nằm máy rung.</p><div class="grid packs">'
                . '<article class="panel"><h3>20 ngày cơ bản</h3><p class="price">7.900.000đ</p><p>Định hình săn chắc bụng 10 lần.</p></article>'
                . '<article class="panel"><h3>30 ngày cơ bản</h3><p class="price">9.000.000đ</p><p>Định hình săn chắc bụng 15 lần.</p></article>'
                . '<article class="panel"><h3>20 ngày VIP</h3><p class="price">8.700.000đ</p><p>Máy EMS 10 lần. Nằm máy rung giảm eo, cam kết giảm từ 7 đến 15 cm ở 3 vòng bụng.</p></article>'
                . '<article class="panel"><h3>30 ngày VIP</h3><p class="price">11.250.000đ</p><p>Máy EMS 15 lần. Nằm máy rung giảm eo, cam kết giảm từ 15 đến 30 cm ở 3 vòng bụng.</p></article>'
                . '</div><p style="margin-top:16px"><a class="btn" href="https://www.tolan.vn/cham-soc-me-be/">Xem đủ liệu trình mẹ</a></p>';
            $html = preg_replace('/<h2>Bảng giá<\/h2>\s*<div class="grid three">.*?<\/div>\s*<p style="margin-top:16px"><button class="btn" type="button" data-book="Liệu trình giảm eo">Đặt lịch gói này<\/button><\/p>/s', $block, $html, 1);
            $html = str_replace('Liệu trình giảm eo 10, 20 hoặc 30 ngày.', 'Định hình eo nằm trong liệu trình mẹ 20 ngày và 30 ngày.', $html);
        }
        if ($page->post_name === 'dich-vu') {
            $html = str_replace(
                'Cơ bản 20 ngày 7.900.000đ, 30 ngày 9.000.000đ. Gói 30 ngày được chọn nhiều nhất.',
                'Cơ bản 10 ngày 4.500.000đ, 20 ngày 7.900.000đ, 30 ngày 9.000.000đ. VIP 20 ngày 8.700.000đ, 30 ngày 11.250.000đ.',
                $html
            );
            $html = str_replace('800.000đ mỗi buổi.', 'Làm theo tình trạng trong liệu trình mẹ.', $html);
            $html = str_replace(
                '10 ngày 4.500.000đ. 20 ngày còn 8.500.000đ. 30 ngày còn 9.500.000đ.',
                'Nằm trong gói mẹ 20 ngày và 30 ngày. VIP có máy EMS và nằm máy rung.',
                $html
            );
            $html = str_replace(
                'Gói cơ bản 20 ngày 7.900.000đ và 30 ngày 9.000.000đ nằm ở trang Chăm sóc mẹ sau sinh.',
                'Cơ bản từ 4.500.000đ, VIP từ 8.700.000đ. Bé 15 ngày 2.600.000đ, 30 ngày 4.500.000đ.',
                $html
            );
        }
        if ($page->post_name === 'tam-be') {
            $html = str_replace(
                '<li>Massage vận động và kích thích hệ tiêu hóa</li><li>Tắm bé và vệ sinh chuyên sâu</li><li>Hơ lá trầu giữ ấm</li><li>Kích hoạt đa giác quan</li><li>Hỗ trợ khớp ngậm và hướng dẫn vỗ ợ hơi</li>',
                '<li>Massage vận động, kích thích tiêu hóa và tuần hoàn cùng thiết bị trị liệu sóng ánh sáng Terahertz</li><li>Tắm bé và vệ sinh chuyên sâu mắt, mũi, tai, rốn và vùng nhạy cảm</li><li>Hơ lá trầu giữ ấm, bảo vệ hô hấp</li><li>Kích hoạt đa giác quan và tương tác não bộ sớm</li><li>Hỗ trợ chỉnh khớp ngậm và hướng dẫn vỗ ợ hơi đúng cách</li>',
                $html
            );
            $html = str_replace(
                'Mỗi buổi 45 phút tại nhà. Bé được massage, tắm, vệ sinh và hơ lá trầu nếu mẹ muốn dùng.',
                'Mỗi buổi 45 phút tại nhà. 15 ngày là chăm sóc phục hồi, 30 ngày là chăm sóc chuyên sâu.',
                $html
            );
        }
        if ($page->post_name === 'thong-tac-tia-sua') {
            $html = str_replace(
                'Mỗi buổi 800.000đ. Kỹ thuật viên kiểm tra ngực, vệ sinh và massage điểm tắc.',
                'Massage ngực và thông tuyến sữa làm theo tình trạng, trong buổi chăm mẹ 90 phút.',
                $html
            );
            $html = str_replace('<p class="price">800.000đ / buổi</p>', '<p>Việc này nằm trong liệu trình mẹ 10, 20 và 30 ngày.</p><p><a class="btn" href="https://www.tolan.vn/cham-soc-me-be/">Xem bảng giá liệu trình mẹ</a></p>', $html);
            $html = str_replace('Thông tắc tia sữa, 800.000đ/buổi', 'Thông tắc tia sữa trong liệu trình mẹ', $html);
        }
        $html = preg_replace('/<h3>Tắm bé sơ sinh<\/h3>\s*(?:<p>\s*)?<a class="btn"/', '<h3>Tắm bé sơ sinh</h3><p>15 ngày 2.600.000đ. 30 ngày 4.500.000đ. Mỗi buổi 45 phút.</p><p><a class="btn"', $html, 1);
        $html = preg_replace('/<h3>Chăm sóc mẹ sau sinh<\/h3>\s*(?:<p>\s*)?<a class="btn"/', '<h3>Chăm sóc mẹ sau sinh</h3><p>Cơ bản từ 4.500.000đ. VIP từ 8.700.000đ. Mỗi buổi 90 phút.</p><p><a class="btn"', $html, 1);
        $html = preg_replace('/<h3>Thông tắc tia sữa<\/h3>\s*(?:<p>\s*)?<a class="btn"/', '<h3>Thông tắc tia sữa</h3><p>Làm theo tình trạng trong liệu trình mẹ.</p><p><a class="btn"', $html, 1);
        $html = preg_replace('/<h3>Liệu trình giảm eo<\/h3>\s*(?:<p>\s*)?<a class="btn"/', '<h3>Liệu trình giảm eo</h3><p>Nằm trong gói mẹ 20 ngày và 30 ngày.</p><p><a class="btn"', $html, 1);
        $html = str_replace('https://www.tolan.vn/wp-content/uploads/2026/11/bang-gia-me-be.jpg', 'https://www.tolan.vn/wp-content/uploads/2026/12/bang-gia-me-be.jpg', $html);
        $html = str_replace('7.900.000đ</p><p>Chăm sóc phục hồi.</p>', '7.900.000đ</p><p>Chăm sóc chuyên sâu.</p>', $html);
        $html = str_replace('9.000.000đ</p><p>Chăm sóc phục hồi.</p>', '9.000.000đ</p><p>Chăm sóc toàn diện.</p>', $html);
        $html = str_replace('8.700.000đ</p><p>Chăm sóc chuyên sâu, có máy EMS', '8.700.000đ</p><p>Chăm sóc cơ bản, có máy EMS', $html);
        $html = str_replace('11.250.000đ</p><p>Chăm sóc toàn diện, có máy EMS', '11.250.000đ</p><p>Chăm sóc cơ bản, có máy EMS', $html);
        $html = str_replace(
            'Cơ bản từ 4.500.000đ, VIP từ 8.700.000đ. Bé 15 ngày 2.600.000đ, 30 ngày 4.500.000đ.',
            'Bé 15 ngày chăm sóc phục hồi 2.600.000đ, 30 ngày chăm sóc chuyên sâu 4.500.000đ. Mẹ cơ bản: 10 ngày phục hồi 4.500.000đ, 20 ngày chuyên sâu 7.900.000đ, 30 ngày toàn diện 9.000.000đ. Mẹ VIP: 20 ngày cơ bản 8.700.000đ, 30 ngày cơ bản 11.250.000đ.',
            $html
        );
        $html = str_replace(
            'Cơ bản từ 4.500.000đ. VIP từ 8.700.000đ. Mỗi buổi 90 phút.',
            'Cơ bản: 10 ngày phục hồi 4.500.000đ, 20 ngày chuyên sâu 7.900.000đ, 30 ngày toàn diện 9.000.000đ. VIP: 20 ngày cơ bản 8.700.000đ, 30 ngày cơ bản 11.250.000đ. Mỗi buổi 90 phút.',
            $html
        );
        $html = str_replace(
            'Cơ bản 10 ngày 4.500.000đ, 20 ngày 7.900.000đ, 30 ngày 9.000.000đ. VIP 20 ngày 8.700.000đ, 30 ngày 11.250.000đ.',
            'Cơ bản: 10 ngày phục hồi 4.500.000đ, 20 ngày chuyên sâu 7.900.000đ, 30 ngày toàn diện 9.000.000đ. VIP: 20 ngày cơ bản 8.700.000đ, 30 ngày cơ bản 11.250.000đ.',
            $html
        );
        $html = thanh_lan_shrink_html($html, $log);
        if ($html !== $orig) {
            wp_update_post(array('ID' => $page->ID, 'post_content' => $html));
            $log[] = 'page ' . $page->post_name;
        } else {
            $log[] = 'same ' . $page->post_name;
        }
    }

    update_option('thanh_lan_service_copy_v', '7', false);
    update_option('thanh_lan_service_copy_log', implode("\n", $log), false);
    do_action('litespeed_purge_all');
    delete_transient('thanh_lan_service_copy_lock');
}
