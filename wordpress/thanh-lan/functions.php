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
        'https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;600;700;800&family=Great+Vibes&family=Playfair+Display:wght@600;700&display=swap',
        array(),
        null
    );
    wp_enqueue_style('thanh-lan-site', get_template_directory_uri() . '/assets/site.css', array('thanh-lan-fonts'), '1.9.5');
    wp_enqueue_style('thanh-lan', get_stylesheet_uri(), array('thanh-lan-site'), '1.4.9');
    wp_enqueue_script('thanh-lan-site', get_template_directory_uri() . '/assets/site.js', array(), '1.8.2', true);
    wp_localize_script('thanh-lan-site', 'thanhLanLead', array(
        'ajax' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('thanh_lan_lead'),
    ));
});

function thanh_lan_header_cart() {
    $count = 0;
    if (function_exists('WC') && WC()->cart) {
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
}, 20);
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
        if ($prepaid) {
            if ($method !== 'free_shipping') {
                unset($rates[$rate_id]);
            }
            continue;
        }
        if (!$is_carrier) {
            unset($rates[$rate_id]);
            continue;
        }
        $carriers[$rate_id] = (float) $rate->get_cost();
    }
    if (!$prepaid && $carriers) {
        asort($carriers);
        $keep = array_key_first($carriers);
        foreach ($rates as $rate_id => $rate) {
            if ($rate_id !== $keep) {
                unset($rates[$rate_id]);
            }
        }
    }
    if (!$prepaid && !$rates) {
        $fee = thanh_lan_ghtk_fee($package);
        if ($fee > 0) {
            $rates['thanh_lan_ghtk'] = new WC_Shipping_Rate('thanh_lan_ghtk', 'GHTK — cước theo địa chỉ', $fee, array(), 'svw_shipping_ghtk');
        }
    }
    return $rates;
}, 100, 2);
add_filter('woocommerce_shipping_chosen_method', function ($chosen, $rates) {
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
        'Place order' => 'Đặt hàng',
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

require_once get_template_directory() . '/shop-desk.php';
