<?php
if (!defined('ABSPATH')) {
    exit;
}

function thanh_lan_desk_url($args = array()) {
    return add_query_arg($args, home_url('/quan-tri-cua-hang/'));
}

function thanh_lan_desk_is_request() {
    $uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '';
    $path = trim((string) wp_parse_url($uri, PHP_URL_PATH), '/');
    return $path === 'quan-tri-cua-hang';
}

function thanh_lan_desk_can() {
    return is_user_logged_in() && (current_user_can('manage_woocommerce') || current_user_can('edit_products') || current_user_can('edit_posts'));
}

add_filter('show_admin_bar', function ($show) {
    if (current_user_can('manage_options')) {
        return $show;
    }
    if (current_user_can('manage_woocommerce') || current_user_can('edit_products')) {
        return false;
    }
    return $show;
});

add_action('init', function () {
    $role = get_role('shop_manager');
    if (!$role) {
        return;
    }
    foreach (array('edit_posts', 'edit_published_posts', 'publish_posts', 'delete_posts', 'delete_published_posts', 'upload_files') as $cap) {
        if (!$role->has_cap($cap)) {
            $role->add_cap($cap);
        }
    }
}, 20);

function thanh_lan_desk_nonce_ok() {
    $nonce = isset($_POST['thanh_lan_desk_nonce']) ? sanitize_text_field(wp_unslash($_POST['thanh_lan_desk_nonce'])) : '';
    return (bool) wp_verify_nonce($nonce, 'thanh_lan_desk');
}

function thanh_lan_desk_price($raw) {
    $raw = trim(str_replace(array(' ', 'đ', '₫'), '', (string) $raw));
    if (preg_match('/^\d{1,3}(\.\d{3})+$/', $raw)) {
        $raw = str_replace('.', '', $raw);
    }
    $raw = str_replace(',', '.', $raw);
    if ($raw === '') {
        return '';
    }
    return function_exists('wc_format_decimal') ? wc_format_decimal($raw) : $raw;
}

function thanh_lan_desk_money($amount) {
    if (function_exists('wc_price')) {
        return wp_strip_all_tags(wc_price($amount));
    }
    return number_format((float) $amount, 0, ',', '.') . 'đ';
}

add_action('init', function () {
    if (!thanh_lan_desk_is_request()) {
        return;
    }
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
    nocache_headers();
    do_action('litespeed_control_set_nocache', 'thanh lan shop desk');
}, 0);

add_action('template_redirect', function () {
    if (!thanh_lan_desk_is_request()) {
        return;
    }
    if (function_exists('thanh_lan_desk_handle')) {
        thanh_lan_desk_handle();
    }
    thanh_lan_desk_screen();
    exit;
}, 0);

function thanh_lan_desk_redirect($args) {
    wp_safe_redirect(thanh_lan_desk_url($args));
    exit;
}

function thanh_lan_desk_handle() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }
    $action = isset($_POST['desk_action']) ? sanitize_key(wp_unslash($_POST['desk_action'])) : '';
    if ($action === 'login') {
        thanh_lan_desk_login();
        return;
    }
    if (!thanh_lan_desk_nonce_ok()) {
        thanh_lan_desk_redirect(array('tab' => 'products', 'notice' => 'nonce'));
    }
    if ($action === 'logout') {
        wp_logout();
        thanh_lan_desk_redirect(array());
    }
    if (!thanh_lan_desk_can()) {
        thanh_lan_desk_redirect(array('notice' => 'forbidden'));
    }
    if (!function_exists('wc_get_product')) {
        thanh_lan_desk_redirect(array('notice' => 'forbidden'));
    }
    if ($action === 'save_product') {
        thanh_lan_desk_save_product();
    }
    if ($action === 'trash_product') {
        thanh_lan_desk_trash_product();
    }
    if ($action === 'order_status') {
        thanh_lan_desk_order_status();
    }
    if ($action === 'ship_order') {
        thanh_lan_desk_ship_order();
    }
}

function thanh_lan_desk_login() {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '0';
    $gate = 'tl_desk_login_' . md5($ip);
    $tries = (int) get_transient($gate);
    if ($tries >= 8) {
        thanh_lan_desk_redirect(array('notice' => 'slow'));
    }
    $login = isset($_POST['log']) ? sanitize_user(wp_unslash($_POST['log'])) : '';
    $password = isset($_POST['pwd']) ? (string) wp_unslash($_POST['pwd']) : '';
    $user = wp_signon(array(
        'user_login' => $login,
        'user_password' => $password,
        'remember' => true,
    ), is_ssl());
    if (is_wp_error($user)) {
        set_transient($gate, $tries + 1, 15 * MINUTE_IN_SECONDS);
        thanh_lan_desk_redirect(array('notice' => 'login'));
    }
    delete_transient($gate);
    if (!user_can($user, 'manage_woocommerce') && !user_can($user, 'edit_products') && !user_can($user, 'edit_posts')) {
        wp_logout();
        thanh_lan_desk_redirect(array('notice' => 'role'));
    }
    thanh_lan_desk_redirect(array('tab' => 'overview'));
}

function thanh_lan_desk_save_product() {
    if (!current_user_can('manage_woocommerce') && !current_user_can('edit_products')) {
        thanh_lan_desk_redirect(array('tab' => 'products', 'notice' => 'forbidden'));
    }
    $id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
    $name = isset($_POST['product_name']) ? sanitize_text_field(wp_unslash($_POST['product_name'])) : '';
    if ($name === '') {
        thanh_lan_desk_redirect(array('tab' => 'product', 'id' => $id, 'notice' => 'name'));
    }
    if ($id) {
        $product = wc_get_product($id);
        if (!$product) {
            thanh_lan_desk_redirect(array('tab' => 'products', 'notice' => 'missing'));
        }
        if (!$product->is_type('simple')) {
            thanh_lan_desk_redirect(array('tab' => 'product', 'id' => $id, 'notice' => 'variable'));
        }
    } else {
        $product = new WC_Product_Simple();
    }
    $sku = isset($_POST['sku']) ? wc_clean(wp_unslash($_POST['sku'])) : '';
    if ($sku !== '') {
        $sku_id = wc_get_product_id_by_sku($sku);
        if ($sku_id && (int) $sku_id !== (int) $product->get_id()) {
            thanh_lan_desk_redirect(array('tab' => 'product', 'id' => $id, 'notice' => 'sku'));
        }
    }
    $status = isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : 'publish';
    if (!in_array($status, array('publish', 'draft'), true)) {
        $status = 'draft';
    }
    $regular = thanh_lan_desk_price(isset($_POST['regular_price']) ? wp_unslash($_POST['regular_price']) : '');
    $sale = thanh_lan_desk_price(isset($_POST['sale_price']) ? wp_unslash($_POST['sale_price']) : '');
    $product->set_name($name);
    $product->set_status($status);
    $product->set_sku($sku);
    $product->set_regular_price($regular);
    $product->set_sale_price($sale);
    $product->set_short_description(isset($_POST['short']) ? wp_kses_post(wp_unslash($_POST['short'])) : '');
    $product->set_description(isset($_POST['description']) ? wp_kses_post(wp_unslash($_POST['description'])) : '');
    $manage = !empty($_POST['manage_stock']);
    $product->set_manage_stock($manage);
    if ($manage) {
        $qty = isset($_POST['stock_qty']) ? wc_stock_amount(wp_unslash($_POST['stock_qty'])) : 0;
        $product->set_stock_quantity($qty);
        $product->set_stock_status($qty > 0 ? 'instock' : 'outofstock');
    } else {
        $stock = isset($_POST['stock_status']) ? sanitize_key(wp_unslash($_POST['stock_status'])) : 'instock';
        if (!in_array($stock, array('instock', 'outofstock'), true)) {
            $stock = 'instock';
        }
        $product->set_stock_status($stock);
    }
    $cats = isset($_POST['cats']) ? array_map('absint', (array) wp_unslash($_POST['cats'])) : array();
    $product->set_category_ids(array_filter($cats));
    $product->set_catalog_visibility('visible');
    if (!empty($_FILES['image']['name'])) {
        $size = isset($_FILES['image']['size']) ? (int) $_FILES['image']['size'] : 0;
        if ($size > 8 * MB_IN_BYTES) {
            thanh_lan_desk_redirect(array('tab' => 'product', 'id' => $id, 'notice' => 'image'));
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $check = wp_check_filetype_and_ext($_FILES['image']['tmp_name'], $_FILES['image']['name']);
        if (empty($check['type']) || strpos($check['type'], 'image/') !== 0) {
            thanh_lan_desk_redirect(array('tab' => 'product', 'id' => $id, 'notice' => 'image'));
        }
        $attach = media_handle_upload('image', 0);
        if (is_wp_error($attach)) {
            thanh_lan_desk_redirect(array('tab' => 'product', 'id' => $id, 'notice' => 'image'));
        }
        $product->set_image_id((int) $attach);
    }
    $saved = $product->save();
    thanh_lan_desk_redirect(array('tab' => 'product', 'id' => (int) $saved, 'notice' => 'saved'));
}

function thanh_lan_desk_trash_product() {
    $id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
    $product = $id ? wc_get_product($id) : false;
    if (!$product) {
        thanh_lan_desk_redirect(array('tab' => 'products', 'notice' => 'missing'));
    }
    wp_trash_post($id);
    thanh_lan_desk_redirect(array('tab' => 'products', 'notice' => 'trashed'));
}

function thanh_lan_desk_order_status() {
    if (!current_user_can('manage_woocommerce') && !current_user_can('edit_shop_orders')) {
        thanh_lan_desk_redirect(array('tab' => 'orders', 'notice' => 'forbidden'));
    }
    $id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
    $status = isset($_POST['order_status']) ? sanitize_key(wp_unslash($_POST['order_status'])) : '';
    $allowed = array('pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed');
    $order = $id ? wc_get_order($id) : false;
    if (!$order || !in_array($status, $allowed, true)) {
        thanh_lan_desk_redirect(array('tab' => 'orders', 'notice' => 'missing'));
    }
    $order->update_status($status, 'Cập nhật từ trang quản lý cửa hàng.', true);
    thanh_lan_desk_redirect(array('tab' => 'orders', 'notice' => 'order'));
}

function thanh_lan_desk_flash($message) {
    set_transient('tl_desk_flash_' . get_current_user_id(), $message, MINUTE_IN_SECONDS);
}

function thanh_lan_desk_phone($phone) {
    $phone = preg_replace('/[^0-9+]/', '', (string) $phone);
    if (strpos($phone, '+84') === 0) {
        $phone = '0' . substr($phone, 3);
    } elseif (strpos($phone, '84') === 0 && strlen($phone) >= 11) {
        $phone = '0' . substr($phone, 2);
    }
    return $phone;
}

function thanh_lan_desk_place_name($kind, $id) {
    if ($id === '' || $id === null || !class_exists('SVW_Ultility')) {
        return '';
    }
    if ($kind === 'province') {
        return (string) SVW_Ultility::get_detail_province($id);
    }
    if ($kind === 'district') {
        return (string) SVW_Ultility::get_detail_district($id);
    }
    return (string) SVW_Ultility::get_detail_ward($id);
}

function thanh_lan_desk_order_place($order, $kind) {
    return thanh_lan_desk_place_name($kind, thanh_lan_desk_order_place_id($order, $kind));
}

function thanh_lan_desk_order_place_id($order, $kind) {
    foreach (array('shipping_svw_' . $kind, '_shipping_svw_' . $kind, 'billing_svw_' . $kind, '_billing_svw_' . $kind) as $key) {
        $value = $order->get_meta($key);
        if ($value !== '' && $value !== null && $value !== '0') {
            return $value;
        }
    }
    return '';
}

function thanh_lan_ghtk_goods_value($order) {
    $value = (int) round((float) $order->get_subtotal());
    if ($value < 1) {
        $value = 1;
    }
    if ($value > 20000000) {
        $value = 20000000;
    }
    return $value;
}

function thanh_lan_desk_weight_gram($order) {
    $weight = 0.0;
    foreach ($order->get_items() as $item) {
        $product = $item->get_product();
        $item_weight = $product ? (float) $product->get_weight() : 0;
        if ($item_weight <= 0) {
            $item_weight = 0.3;
        }
        $weight += $item_weight * max(1, (int) $item->get_quantity());
    }
    if (get_option('woocommerce_weight_unit') !== 'g') {
        $weight *= 1000;
    }
    return max(200, (int) round($weight));
}

function thanh_lan_desk_carrier_settings($carrier) {
    $key = $carrier === 'ghn' ? 'woocommerce_svw_shipping_ghn_settings' : 'woocommerce_svw_shipping_ghtk_settings';
    $settings = get_option($key, array());
    if (!is_array($settings)) {
        $settings = array();
    }
    if ($carrier === 'ghn' && empty($settings['sender_token'])) {
        $instance = get_option('woocommerce_svw_shipping_ghn_4_settings', array());
        if (is_array($instance)) {
            foreach ($instance as $name => $value) {
                if (($settings[$name] === '' || !isset($settings[$name])) && $value !== '') {
                    $settings[$name] = $value;
                }
            }
        }
    }
    return $settings;
}

function thanh_lan_desk_remember_code($order, $meta_key, $code) {
    $order->update_meta_data($meta_key, $code);
    $order->update_meta_data('_thanh_lan_carrier', $meta_key === '_ghn_code' ? 'ghn' : 'ghtk');
    $order->save();
    update_post_meta($order->get_id(), $meta_key, $code);
    if (!in_array($order->get_status(), array('completed', 'cancelled', 'refunded'), true)) {
        $order->update_status('processing', 'Đã gửi đơn vị vận chuyển. Mã ' . $code, true);
    }
}

function thanh_lan_desk_push_ghtk($order) {
    if (!defined('SVW_API_GHTK_URL') || !class_exists('SVW_Ultility')) {
        return new WP_Error('svw', 'Plugin vận chuyển chưa chạy.');
    }
    $settings = thanh_lan_desk_carrier_settings('ghtk');
    if (empty($settings['sender_token'])) {
        return new WP_Error('token', 'Chưa có token GHTK.');
    }
    $province = thanh_lan_desk_order_place($order, 'province');
    $district = thanh_lan_desk_order_place($order, 'district');
    $ward = thanh_lan_desk_order_place($order, 'ward');
    $address = $order->get_shipping_address_1() ? $order->get_shipping_address_1() : $order->get_billing_address_1();
    $name = trim($order->get_formatted_shipping_full_name());
    if ($name === '') {
        $name = $order->get_formatted_billing_full_name();
    }
    $phone = thanh_lan_desk_phone($order->get_billing_phone());
    if ($province === '' || $district === '' || $address === '' || $phone === '' || $name === '') {
        return new WP_Error('address', 'Đơn thiếu tên, số điện thoại hoặc địa chỉ nên chưa gửi được cho GHTK.');
    }
    $products = array();
    foreach ($order->get_items() as $item) {
        $product = $item->get_product();
        $item_weight = $product ? (float) $product->get_weight() : 0.3;
        if ($item_weight <= 0) {
            $item_weight = 0.3;
        }
        if (get_option('woocommerce_weight_unit') === 'g') {
            $item_weight = $item_weight / 1000;
        }
        $products[] = array(
            'name' => $item->get_name(),
            'weight' => $item_weight,
            'quantity' => (int) $item->get_quantity(),
            'product_code' => $product ? (string) $product->get_sku() : '',
        );
    }
    $cod = $order->get_payment_method() === 'cod' ? (int) round((float) $order->get_total()) : 0;
    $body = array(
        'products' => $products,
        'order' => array(
            'id' => (string) $order->get_order_number(),
            'pick_name' => $settings['sender_name'],
            'pick_address' => $settings['sender_address'],
            'pick_province' => thanh_lan_desk_place_name('province', $settings['sender_province']),
            'pick_district' => thanh_lan_desk_place_name('district', $settings['sender_district']),
            'pick_ward' => thanh_lan_desk_place_name('ward', $settings['sender_ward']),
            'pick_tel' => thanh_lan_desk_phone($settings['sender_phone']),
            'tel' => $phone,
            'name' => $name,
            'address' => $address,
            'province' => $province,
            'district' => $district,
            'ward' => $ward,
            'hamlet' => 'Khác',
            'is_freeship' => 1,
            'pick_money' => $cod,
            'value' => thanh_lan_ghtk_goods_value($order),
            'note' => $order->get_customer_note(),
            'transport' => 'road',
            'weight_option' => 'kilogram',
            'total_weight' => round(thanh_lan_desk_weight_gram($order) / 1000, 2),
        ),
    );
    $response = wp_remote_post(SVW_API_GHTK_URL . '/services/shipment/order', array(
        'timeout' => 30,
        'headers' => array(
            'Content-Type' => 'application/json; charset=utf-8',
            'Token' => $settings['sender_token'],
        ),
        'body' => wp_json_encode($body),
    ));
    if (is_wp_error($response)) {
        return new WP_Error('http', 'Không kết nối được GHTK.');
    }
    $data = json_decode(wp_remote_retrieve_body($response));
    if (!empty($data->success) && !empty($data->order->label)) {
        $code = (string) $data->order->label;
        thanh_lan_desk_remember_code($order, '_ghtk_code', $code);
        return $code;
    }
    $message = isset($data->message) ? wp_strip_all_tags((string) $data->message) : 'GHTK không nhận đơn.';
    return new WP_Error('ghtk', $message);
}

function thanh_lan_desk_push_ghn($order) {
    if (!defined('SVW_API_GHN_URL') || !class_exists('SVW_GHN_API') || !class_exists('SVW_Ultility')) {
        return new WP_Error('svw', 'Plugin vận chuyển chưa chạy.');
    }
    $settings = thanh_lan_desk_carrier_settings('ghn');
    if (empty($settings['sender_token'])) {
        return new WP_Error('token', 'Chưa có token GHN. Chị chọn GHTK, hoặc dán token GHN trong phần vận chuyển.');
    }
    $shops = SVW_GHN_API::get_all_shop($settings['sender_token']);
    if (!is_array($shops) || !$shops) {
        return new WP_Error('shop', 'GHN không trả về cửa hàng của token này.');
    }
    $shop_id = (int) array_key_first($shops);
    $to_district = (int) thanh_lan_desk_order_place_id($order, 'district');
    $to_ward = (string) thanh_lan_desk_order_place_id($order, 'ward');
    $services = SVW_GHN_API::get_available_services($settings['sender_token'], $shop_id, (int) $settings['sender_district'], $to_district);
    if (!is_array($services) || !$services) {
        return new WP_Error('service', 'GHN không có gói cước cho địa chỉ này.');
    }
    $service_id = (int) array_key_first($services);
    $items = array();
    foreach ($order->get_items() as $item) {
        $items[] = array(
            'name' => $item->get_name(),
            'quantity' => (int) $item->get_quantity(),
        );
    }
    $address = $order->get_shipping_address_1() ? $order->get_shipping_address_1() : $order->get_billing_address_1();
    $name = trim($order->get_formatted_shipping_full_name());
    if ($name === '') {
        $name = $order->get_formatted_billing_full_name();
    }
    $cod = $order->get_payment_method() === 'cod' ? (int) round((float) $order->get_total()) : 0;
    $body = array(
        'to_name' => $name,
        'to_phone' => thanh_lan_desk_phone($order->get_billing_phone()),
        'to_address' => $address,
        'to_ward_code' => $to_ward,
        'to_district_id' => $to_district,
        'return_phone' => thanh_lan_desk_phone($settings['sender_phone']),
        'return_address' => $settings['sender_address'],
        'return_district_id' => (int) $settings['sender_district'],
        'return_ward_code' => (string) $settings['sender_ward'],
        'client_order_code' => (string) $order->get_order_number(),
        'cod_amount' => $cod,
        'content' => 'Đơn Thanh Lan #' . $order->get_order_number(),
        'weight' => thanh_lan_desk_weight_gram($order),
        'length' => 15,
        'width' => 15,
        'height' => 15,
        'service_id' => $service_id,
        'payment_type_id' => 1,
        'required_note' => 'KHONGCHOXEMHANG',
        'note' => $order->get_customer_note(),
        'items' => $items,
    );
    $response = wp_remote_post(SVW_API_GHN_URL . '/shiip/public-api/v2/shipping-order/create', array(
        'timeout' => 30,
        'headers' => array(
            'Content-Type' => 'application/json; charset=utf-8',
            'token' => $settings['sender_token'],
            'ShopId' => (string) $shop_id,
        ),
        'body' => wp_json_encode($body),
    ));
    if (is_wp_error($response)) {
        return new WP_Error('http', 'Không kết nối được GHN.');
    }
    $data = json_decode(wp_remote_retrieve_body($response));
    if (isset($data->code) && (int) $data->code === 200 && !empty($data->data->order_code)) {
        $code = (string) $data->data->order_code;
        thanh_lan_desk_remember_code($order, '_ghn_code', $code);
        return $code;
    }
    $message = isset($data->message) ? wp_strip_all_tags((string) $data->message) : 'GHN không nhận đơn.';
    return new WP_Error('ghn', $message);
}

function thanh_lan_desk_ship_order() {
    if (!current_user_can('manage_woocommerce') && !current_user_can('edit_shop_orders')) {
        thanh_lan_desk_redirect(array('tab' => 'orders', 'notice' => 'forbidden'));
    }
    $id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
    $carrier = isset($_POST['carrier']) ? sanitize_key(wp_unslash($_POST['carrier'])) : 'ghtk';
    if (!in_array($carrier, array('ghtk', 'ghn'), true)) {
        $carrier = 'ghtk';
    }
    $order = $id ? wc_get_order($id) : false;
    if (!$order) {
        thanh_lan_desk_redirect(array('tab' => 'orders', 'notice' => 'missing'));
    }
    $meta_key = $carrier === 'ghn' ? '_ghn_code' : '_ghtk_code';
    $existing = (string) $order->get_meta($meta_key);
    if ($existing === '') {
        $existing = (string) get_post_meta($id, $meta_key, true);
    }
    if ($existing !== '') {
        thanh_lan_desk_flash('Đơn này đã có mã ' . strtoupper($carrier) . ': ' . $existing);
        thanh_lan_desk_redirect(array('tab' => 'orders', 'notice' => 'shipped'));
    }
    $result = $carrier === 'ghn' ? thanh_lan_desk_push_ghn($order) : thanh_lan_desk_push_ghtk($order);
    if (is_wp_error($result)) {
        thanh_lan_desk_flash($result->get_error_message());
        thanh_lan_desk_redirect(array('tab' => 'orders', 'notice' => 'shipbad'));
    }
    thanh_lan_desk_flash('Đã gửi ' . strtoupper($carrier) . '. Mã vận đơn: ' . $result);
    thanh_lan_desk_redirect(array('tab' => 'orders', 'notice' => 'shipped'));
}

function thanh_lan_desk_notice() {
    $code = isset($_GET['notice']) ? sanitize_key(wp_unslash($_GET['notice'])) : '';
    $map = array(
        'login' => 'Sai tài khoản hoặc mật khẩu.',
        'slow' => 'Thử đăng nhập quá nhiều lần. Chị đợi khoảng 15 phút.',
        'role' => 'Tài khoản này không có quyền quản lý cửa hàng.',
        'forbidden' => 'Chị chưa có quyền thao tác phần này.',
        'nonce' => 'Phiên làm việc hết hạn. Chị thử lại.',
        'name' => 'Cần nhập tên sản phẩm.',
        'sku' => 'Mã SKU này đang thuộc sản phẩm khác.',
        'image' => 'Ảnh không hợp lệ hoặc nặng hơn 8MB.',
        'missing' => 'Không thấy mục cần sửa.',
        'variable' => 'Sản phẩm có nhiều biến thể. Trang này sửa sản phẩm đơn.',
        'saved' => 'Đã lưu sản phẩm.',
        'trashed' => 'Đã đưa sản phẩm vào thùng rác.',
        'order' => 'Đã cập nhật trạng thái đơn.',
        'shipped' => 'Đã gửi đơn cho đơn vị vận chuyển.',
        'shipbad' => 'Chưa gửi được đơn cho đơn vị vận chuyển.',
    );
    if (!isset($map[$code])) {
        return;
    }
    $text = $map[$code];
    if ($code === 'shipped' || $code === 'shipbad') {
        $flash = get_transient('tl_desk_flash_' . get_current_user_id());
        if (is_string($flash) && $flash !== '') {
            $text = $flash;
            delete_transient('tl_desk_flash_' . get_current_user_id());
        }
    }
    $ok = in_array($code, array('saved', 'trashed', 'order', 'shipped'), true);
    echo '<p class="desk-note ' . ($ok ? 'ok' : 'bad') . '">' . esc_html($text) . '</p>';
}

function thanh_lan_desk_screen() {
    $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'overview';
    if (!in_array($tab, array('overview', 'products', 'product', 'orders', 'report'), true)) {
        $tab = 'overview';
    }
    if (!thanh_lan_desk_can()) {
        $tab = 'login';
    }
    status_header($tab === 'login' ? 200 : 200);
    nocache_headers();
    header('X-Robots-Tag: noindex, nofollow', true);
    header('Content-Type: text/html; charset=' . get_bloginfo('charset'));
    $css = get_template_directory_uri() . '/assets/desk.css?v=7';
    $titles = array(
        'login' => 'Đăng nhập quản lý',
        'overview' => 'Tổng quan',
        'products' => 'Sản phẩm',
        'product' => 'Sửa sản phẩm',
        'orders' => 'Đơn hàng',
        'report' => 'Doanh thu',
    );
    echo '<!DOCTYPE html><html lang="vi"><head><meta charset="' . esc_attr(get_bloginfo('charset')) . '" />';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1" />';
    echo '<meta name="robots" content="noindex, nofollow" />';
    echo '<title>' . esc_html($titles[$tab] . ' – Thanh Lan Spa') . '</title>';
    echo '<link rel="preconnect" href="https://fonts.googleapis.com" />';
    echo '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;600;700&amp;display=swap" />';
    echo '<link rel="stylesheet" href="' . esc_url($css) . '" />';
    echo '<link rel="icon" href="' . esc_url(get_template_directory_uri() . '/assets/favicon.ico') . '" /></head><body class="desk">';
    echo '<header class="desk-bar"><a class="desk-brand" href="' . esc_url(home_url('/')) . '">Thanh Lan Spa</a>';
    echo '<strong>Quản lý website</strong>';
    if (thanh_lan_desk_can()) {
        echo '<span class="desk-user">' . esc_html(wp_get_current_user()->display_name) . '</span>';
        echo '<form method="post" action="' . esc_url(thanh_lan_desk_url()) . '">';
        wp_nonce_field('thanh_lan_desk', 'thanh_lan_desk_nonce');
        echo '<input type="hidden" name="desk_action" value="logout" /><button type="submit">Thoát</button></form>';
    }
    echo '</header><main class="desk-main">';
    if ($tab === 'login') {
        thanh_lan_desk_login_view();
    } else {
        echo '<nav class="desk-tabs">';
        $tabs = array(
            'overview' => 'Tổng quan',
            'products' => 'Sản phẩm',
            'orders' => 'Đơn hàng',
            'report' => 'Doanh thu',
        );
        foreach ($tabs as $key => $label) {
            $on = $tab === $key || ($tab === 'product' && $key === 'products');
            echo '<a' . ($on ? ' class="on"' : '') . ' href="' . esc_url(thanh_lan_desk_url(array('tab' => $key))) . '">' . esc_html($label) . '</a>';
        }
        echo '</nav>';
        thanh_lan_desk_notice();
        if ($tab === 'products' || $tab === 'product') {
            echo '<p class="desk-hint">Khách thêm sản phẩm có giá vào giỏ rồi đặt hàng. Đơn mới gửi về mail cửa hàng.</p>';
        }
        if ($tab === 'overview') {
            thanh_lan_desk_overview();
        } elseif ($tab === 'orders') {
            thanh_lan_desk_orders_view();
        } elseif ($tab === 'report') {
            thanh_lan_desk_report_view();
        } elseif ($tab === 'product') {
            thanh_lan_desk_product_view();
        } else {
            thanh_lan_desk_products_view();
        }
    }
    echo '</main></body></html>';
}

function thanh_lan_desk_login_view() {
    echo '<section class="desk-card desk-login"><h1>Đăng nhập</h1>';
    echo '<p>Nhân viên đăng nhập tại đây để đăng sản phẩm, xem đơn và doanh thu. Bài Kiến thức vẫn soạn trong WordPress. Khách mua hàng không vào được trang này.</p>';
    thanh_lan_desk_notice();
    echo '<form method="post" action="' . esc_url(thanh_lan_desk_url()) . '">';
    echo '<input type="hidden" name="desk_action" value="login" />';
    echo '<label>Tài khoản<input name="log" autocomplete="username" required /></label>';
    echo '<label>Mật khẩu<input name="pwd" type="password" autocomplete="current-password" required /></label>';
    echo '<button class="primary" type="submit">Vào quản lý</button></form></section>';
}

function thanh_lan_desk_products_view() {
    $paged = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
    $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
    $query = new WP_Query(array(
        'post_type' => 'product',
        'post_status' => array('publish', 'draft'),
        'posts_per_page' => 20,
        'paged' => $paged,
        's' => $search,
        'orderby' => 'date',
        'order' => 'DESC',
    ));
    echo '<section class="desk-card"><div class="desk-row">';
    echo '<h1>Sản phẩm</h1><a class="primary" href="' . esc_url(thanh_lan_desk_url(array('tab' => 'product'))) . '">Thêm sản phẩm</a></div>';
    echo '<form class="desk-search" method="get" action="' . esc_url(thanh_lan_desk_url()) . '">';
    echo '<input type="hidden" name="tab" value="products" /><input name="s" value="' . esc_attr($search) . '" placeholder="Tìm tên sản phẩm" />';
    echo '<button type="submit">Tìm</button></form>';
    if (!$query->have_posts()) {
        echo '<p>Chưa có sản phẩm khớp.</p></section>';
        return;
    }
    echo '<div class="desk-table"><table><thead><tr><th>Ảnh</th><th>Tên</th><th>Giá</th><th>Kho</th><th>Trạng thái</th></tr></thead><tbody>';
    while ($query->have_posts()) {
        $query->the_post();
        $product = wc_get_product(get_the_ID());
        if (!$product) {
            continue;
        }
        $img = $product->get_image_id() ? wp_get_attachment_image($product->get_image_id(), array(64, 64)) : '';
        $edit = thanh_lan_desk_url(array('tab' => 'product', 'id' => $product->get_id()));
        $stock = $product->managing_stock() ? (string) $product->get_stock_quantity() : ($product->is_in_stock() ? 'Còn' : 'Hết');
        echo '<tr><td>' . $img . '</td><td><a href="' . esc_url($edit) . '">' . esc_html($product->get_name()) . '</a>';
        if ($product->get_sku()) {
            echo '<small>SKU ' . esc_html($product->get_sku()) . '</small>';
        }
        echo '</td><td>' . esc_html(thanh_lan_desk_money($product->get_price())) . '</td><td>' . esc_html($stock) . '</td><td>' . esc_html($product->get_status() === 'publish' ? 'Đang hiện' : 'Bản nháp') . '</td></tr>';
    }
    echo '</tbody></table></div>';
    if ($query->max_num_pages > 1) {
        echo '<p class="desk-pages">';
        if ($paged > 1) {
            echo '<a href="' . esc_url(thanh_lan_desk_url(array('tab' => 'products', 'paged' => $paged - 1, 's' => $search))) . '">Trước</a> ';
        }
        echo esc_html($paged . ' / ' . $query->max_num_pages);
        if ($paged < $query->max_num_pages) {
            echo ' <a href="' . esc_url(thanh_lan_desk_url(array('tab' => 'products', 'paged' => $paged + 1, 's' => $search))) . '">Sau</a>';
        }
        echo '</p>';
    }
    wp_reset_postdata();
    echo '</section>';
}

function thanh_lan_desk_product_view() {
    $id = isset($_GET['id']) ? absint($_GET['id']) : 0;
    $product = $id ? wc_get_product($id) : null;
    if ($id && !$product) {
        echo '<p class="desk-note bad">Không thấy sản phẩm.</p>';
        return;
    }
    $name = $product ? $product->get_name() : '';
    $simple = !$product || $product->is_type('simple');
    echo '<section class="desk-card"><h1>' . esc_html($id ? 'Sửa sản phẩm' : 'Thêm sản phẩm') . '</h1>';
    if (!$simple) {
        echo '<p class="desk-note bad">Sản phẩm này có biến thể. Trang này dùng cho sản phẩm đơn.</p></section>';
        return;
    }
    echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(thanh_lan_desk_url()) . '">';
    wp_nonce_field('thanh_lan_desk', 'thanh_lan_desk_nonce');
    echo '<input type="hidden" name="desk_action" value="save_product" /><input type="hidden" name="product_id" value="' . esc_attr((string) $id) . '" />';
    echo '<div class="desk-form">';
    echo '<label>Tên sản phẩm<input name="product_name" required value="' . esc_attr($name) . '" /></label>';
    echo '<label>Giá bán<input name="regular_price" inputmode="decimal" value="' . esc_attr($product ? $product->get_regular_price() : '') . '" placeholder="150000" /></label>';
    echo '<label>Giá khuyến mãi<input name="sale_price" inputmode="decimal" value="' . esc_attr($product ? $product->get_sale_price() : '') . '" /></label>';
    echo '<label>SKU<input name="sku" value="' . esc_attr($product ? $product->get_sku() : '') . '" /></label>';
    echo '<label>Trạng thái<select name="status"><option value="publish"' . selected(!$product || $product->get_status() === 'publish', true, false) . '>Đang hiện trên cửa hàng</option><option value="draft"' . selected($product && $product->get_status() === 'draft', true, false) . '>Bản nháp</option></select></label>';
    $manage = $product && $product->managing_stock();
    echo '<label class="check"><input type="checkbox" name="manage_stock" value="1"' . checked($manage, true, false) . ' /> Theo dõi số lượng</label>';
    echo '<label>Số lượng<input name="stock_qty" inputmode="numeric" value="' . esc_attr($product && $manage ? (string) $product->get_stock_quantity() : '') . '" /></label>';
    $in = !$product || $product->is_in_stock();
    echo '<label>Tình trạng kho<select name="stock_status"><option value="instock"' . selected($in, true, false) . '>Còn hàng</option><option value="outofstock"' . selected($in, false, false) . '>Hết hàng</option></select></label>';
    echo '<label class="wide">Mô tả ngắn<textarea name="short" rows="3">' . esc_textarea($product ? $product->get_short_description() : '') . '</textarea></label>';
    echo '<label class="wide">Mô tả<textarea name="description" rows="6">' . esc_textarea($product ? $product->get_description() : '') . '</textarea></label>';
    echo '<fieldset class="wide"><legend>Nhóm sản phẩm</legend>';
    $terms = get_terms(array('taxonomy' => 'product_cat', 'hide_empty' => false));
    $chosen = $product ? $product->get_category_ids() : array();
    if (!is_wp_error($terms)) {
        foreach ($terms as $term) {
            echo '<label class="check"><input type="checkbox" name="cats[]" value="' . esc_attr((string) $term->term_id) . '"' . checked(in_array($term->term_id, $chosen, true), true, false) . ' /> ' . esc_html($term->name) . '</label>';
        }
    }
    echo '</fieldset>';
    echo '<label>Ảnh sản phẩm<input type="file" name="image" accept="image/jpeg,image/png,image/webp" /></label>';
    if ($product && $product->get_image_id()) {
        echo '<div class="desk-photo">' . wp_get_attachment_image($product->get_image_id(), 'medium') . '</div>';
    }
    echo '</div><p class="desk-actions"><button class="primary" type="submit">Lưu sản phẩm</button></p></form>';
    if ($id) {
        echo '<form class="desk-trash" method="post" action="' . esc_url(thanh_lan_desk_url()) . '" onsubmit="return confirm(\'Đưa sản phẩm này vào thùng rác?\');">';
        wp_nonce_field('thanh_lan_desk', 'thanh_lan_desk_nonce');
        echo '<input type="hidden" name="desk_action" value="trash_product" /><input type="hidden" name="product_id" value="' . esc_attr((string) $id) . '" />';
        echo '<button type="submit">Đưa vào thùng rác</button></form>';
    }
    echo '</section>';
}

function thanh_lan_desk_status_label($status) {
    $map = array(
        'pending' => 'Chờ thanh toán',
        'processing' => 'Đang xử lý',
        'on-hold' => 'Tạm giữ',
        'completed' => 'Hoàn thành',
        'cancelled' => 'Đã hủy',
        'refunded' => 'Hoàn tiền',
        'failed' => 'Thất bại',
    );
    return isset($map[$status]) ? $map[$status] : $status;
}

function thanh_lan_desk_orders_view() {
    if (!function_exists('wc_get_orders')) {
        echo '<p>Cửa hàng chưa sẵn sàng.</p>';
        return;
    }
    $paged = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
    $orders = wc_get_orders(array(
        'limit' => 20,
        'page' => $paged,
        'paginate' => true,
        'orderby' => 'date',
        'order' => 'DESC',
        'status' => array('pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed'),
    ));
    echo '<section class="desk-card"><h1>Đơn hàng</h1>';
    echo '<p class="desk-hint">Chị chọn GHTK hoặc GHN rồi bấm gửi. Khi đơn vị nhận, mã vận đơn hiện ngay trên đơn này. Shipper dùng mã đó để đến spa lấy hàng.</p>';
    $rows = is_object($orders) && isset($orders->orders) ? $orders->orders : array();
    if (!$rows) {
        echo '<p>Chưa có đơn. Khi khách đặt hàng, đơn sẽ hiện ở đây.</p></section>';
        return;
    }
    foreach ($rows as $order) {
        thanh_lan_desk_order_card($order);
    }
    $pages = is_object($orders) ? (int) $orders->max_num_pages : 1;
    if ($pages > 1) {
        echo '<p class="desk-pages">';
        if ($paged > 1) {
            echo '<a href="' . esc_url(thanh_lan_desk_url(array('tab' => 'orders', 'paged' => $paged - 1))) . '">Trước</a> ';
        }
        echo esc_html($paged . ' / ' . $pages);
        if ($paged < $pages) {
            echo ' <a href="' . esc_url(thanh_lan_desk_url(array('tab' => 'orders', 'paged' => $paged + 1))) . '">Sau</a>';
        }
        echo '</p>';
    }
    echo '</section>';
}

function thanh_lan_desk_order_card($order) {
    $created = $order->get_date_created();
    $province = thanh_lan_desk_order_place($order, 'province');
    $district = thanh_lan_desk_order_place($order, 'district');
    $ward = thanh_lan_desk_order_place($order, 'ward');
    $address = $order->get_shipping_address_1() ? $order->get_shipping_address_1() : $order->get_billing_address_1();
    $extra = $order->get_shipping_address_2() ? $order->get_shipping_address_2() : $order->get_billing_address_2();
    $ghtk = (string) $order->get_meta('_ghtk_code');
    $ghn = (string) $order->get_meta('_ghn_code');
    if ($ghtk === '') {
        $ghtk = (string) get_post_meta($order->get_id(), '_ghtk_code', true);
    }
    if ($ghn === '') {
        $ghn = (string) get_post_meta($order->get_id(), '_ghn_code', true);
    }
    $carrier = 'ghtk';
    foreach ($order->get_shipping_methods() as $method) {
        if (strpos($method->get_method_id(), 'ghn') !== false) {
            $carrier = 'ghn';
        }
    }
    echo '<article class="desk-order">';
    echo '<header><div><strong>Đơn #' . esc_html($order->get_order_number()) . '</strong>';
    echo '<span>' . esc_html($created ? $created->date_i18n('d/m/Y H:i') : '') . '</span></div>';
    echo '<form method="post" action="' . esc_url(thanh_lan_desk_url()) . '">';
    wp_nonce_field('thanh_lan_desk', 'thanh_lan_desk_nonce');
    echo '<input type="hidden" name="desk_action" value="order_status" /><input type="hidden" name="order_id" value="' . esc_attr((string) $order->get_id()) . '" />';
    echo '<select name="order_status">';
    foreach (array('pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed') as $status) {
        echo '<option value="' . esc_attr($status) . '"' . selected($order->get_status() === $status, true, false) . '>' . esc_html(thanh_lan_desk_status_label($status)) . '</option>';
    }
    echo '</select> <button type="submit">Lưu trạng thái</button></form></header>';
    echo '<div class="desk-order-grid">';
    echo '<section><h2>Khách hàng</h2><p><strong>' . esc_html($order->get_formatted_billing_full_name()) . '</strong><br />';
    echo esc_html($order->get_billing_phone());
    if ($order->get_billing_email()) {
        echo '<br />' . esc_html($order->get_billing_email());
    }
    echo '</p><p>' . esc_html($address);
    if ($extra) {
        echo '<br />' . esc_html($extra);
    }
    echo '<br />' . esc_html(trim($ward . ', ' . $district . ', ' . $province, ', ')) . '</p>';
    if ($order->get_customer_note()) {
        echo '<p>Ghi chú: ' . esc_html($order->get_customer_note()) . '</p>';
    }
    echo '</section><section><h2>Sản phẩm</h2><ul class="desk-list">';
    foreach ($order->get_items() as $item) {
        echo '<li>' . esc_html($item->get_name()) . ' × ' . esc_html((string) $item->get_quantity()) . ' <span>' . esc_html(thanh_lan_desk_money($item->get_total())) . '</span></li>';
    }
    echo '</ul>';
    $ship_total = (float) $order->get_shipping_total();
    echo '<p>Thanh toán: ' . esc_html($order->get_payment_method_title()) . '<br />Phí vận chuyển: ' . esc_html($ship_total > 0 ? thanh_lan_desk_money($ship_total) : 'Miễn phí') . '<br /><strong>Tổng: ' . esc_html(thanh_lan_desk_money($order->get_total())) . '</strong></p>';
    echo '</section></div>';
    echo '<section class="desk-ship"><h2>Giao hàng</h2>';
    if ($ghtk !== '') {
        echo '<p class="desk-code">Mã vận đơn GHTK: <strong>' . esc_html($ghtk) . '</strong></p>';
        echo '<p class="desk-hint">GHTK đã nhận đơn. Shipper đến spa lấy hàng theo mã này.</p>';
    }
    if ($ghn !== '') {
        echo '<p class="desk-code">Mã vận đơn GHN: <strong>' . esc_html($ghn) . '</strong></p>';
        echo '<p class="desk-hint">GHN đã nhận đơn. Shipper đến spa lấy hàng theo mã này.</p>';
    }
    if ($ghtk === '' || $ghn === '') {
        echo '<form method="post" action="' . esc_url(thanh_lan_desk_url()) . '">';
        wp_nonce_field('thanh_lan_desk', 'thanh_lan_desk_nonce');
        echo '<input type="hidden" name="desk_action" value="ship_order" /><input type="hidden" name="order_id" value="' . esc_attr((string) $order->get_id()) . '" />';
        echo '<p class="desk-hint">Chọn đơn vị đến lấy hàng.</p>';
        echo '<label class="check"><input type="radio" name="carrier" value="ghtk"' . checked($carrier, 'ghtk', false) . ' /> GHTK</label>';
        echo '<label class="check"><input type="radio" name="carrier" value="ghn"' . checked($carrier, 'ghn', false) . ' /> Giao Hàng Nhanh</label>';
        echo '<button class="primary" type="submit">Xác nhận và gửi đơn</button>';
        echo '</form>';
    }
    echo '</section></article>';
}

function thanh_lan_desk_report_view() {
    if (!function_exists('wc_get_orders')) {
        echo '<p>Cửa hàng chưa sẵn sàng.</p>';
        return;
    }
    $since = time() - (30 * DAY_IN_SECONDS);
    $orders = wc_get_orders(array(
        'limit' => 300,
        'status' => array('processing', 'completed', 'on-hold'),
        'date_created' => wp_date('Y-m-d', $since) . '...' . wp_date('Y-m-d'),
        'orderby' => 'date',
        'order' => 'DESC',
        'return' => 'objects',
    ));
    $total = 0;
    $count = 0;
    $days = array();
    for ($i = 6; $i >= 0; $i--) {
        $key = wp_date('Y-m-d', time() - ($i * DAY_IN_SECONDS));
        $days[$key] = 0;
    }
    foreach ($orders as $order) {
        $count++;
        $total += (float) $order->get_total();
        $created = $order->get_date_created();
        if ($created) {
            $key = $created->date_i18n('Y-m-d');
            if (isset($days[$key])) {
                $days[$key] += (float) $order->get_total();
            }
        }
    }
    $avg = $count ? $total / $count : 0;
    echo '<section class="desk-card"><h1>Doanh thu 30 ngày</h1>';
    echo '<div class="desk-stats">';
    echo '<article><span>Doanh thu</span><strong>' . esc_html(thanh_lan_desk_money($total)) . '</strong></article>';
    echo '<article><span>Số đơn</span><strong>' . esc_html((string) $count) . '</strong></article>';
    echo '<article><span>Trung bình mỗi đơn</span><strong>' . esc_html(thanh_lan_desk_money($avg)) . '</strong></article>';
    echo '</div>';
    echo '<p>Tính đơn đang xử lý, tạm giữ và hoàn thành. Đơn hủy không cộng vào.</p>';
    echo '<h2>7 ngày gần nhất</h2><div class="desk-table"><table><thead><tr><th>Ngày</th><th>Doanh thu</th></tr></thead><tbody>';
    foreach ($days as $day => $amount) {
        echo '<tr><td>' . esc_html(wp_date('d/m/Y', strtotime($day . ' 12:00:00'))) . '</td><td>' . esc_html(thanh_lan_desk_money($amount)) . '</td></tr>';
    }
    echo '</tbody></table></div>';
    if (count($orders) >= 300) {
        echo '<p>Bảng này lấy 300 đơn mới nhất trong 30 ngày.</p>';
    }
    echo '</section>';
}


function thanh_lan_desk_overview() {
    $products = wp_count_posts('product');
    $published = isset($products->publish) ? (int) $products->publish : 0;
    $revenue = '0đ';
    $orders = 0;
    if (function_exists('wc_get_orders')) {
        $found = wc_get_orders(array(
            'limit' => 300,
            'status' => array('processing', 'completed', 'on-hold'),
            'date_created' => wp_date('Y-m-d', time() - (30 * DAY_IN_SECONDS)) . '...' . wp_date('Y-m-d'),
            'return' => 'objects',
        ));
        $sum = 0;
        foreach ($found as $order) {
            $orders++;
            $sum += (float) $order->get_total();
        }
        $revenue = thanh_lan_desk_money($sum);
    }
    echo '<section class="desk-card"><h1>Tổng quan</h1>';
    echo '<div class="desk-stats">';
    echo '<article><span>Doanh thu 30 ngày</span><strong>' . esc_html($revenue) . '</strong></article>';
    echo '<article><span>Đơn 30 ngày</span><strong>' . esc_html((string) $orders) . '</strong></article>';
    echo '<article><span>Sản phẩm đang hiện</span><strong>' . esc_html((string) $published) . '</strong></article>';
    echo '</div>';
    echo '<p class="desk-actions"><a class="primary" href="' . esc_url(thanh_lan_desk_url(array('tab' => 'product'))) . '">Thêm sản phẩm</a></p>';
    echo '<p class="desk-hint">Bài Kiến thức soạn trong WordPress để dùng đủ ảnh, bảng và định dạng.</p>';
    echo '</section>';
}

add_action('wp_ajax_create_order_ghtk', 'thanh_lan_ajax_create_ghtk', 0);

function thanh_lan_ajax_create_ghtk() {
    if (!current_user_can('edit_shop_orders') && !current_user_can('manage_woocommerce')) {
        wp_die();
    }
    $order = wc_get_order(isset($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0);
    if (!$order) {
        echo '<div class="repsonse-error"><span class="code-message">Không thấy đơn.</span></div>';
        wp_die();
    }
    $result = thanh_lan_desk_push_ghtk($order);
    if (is_wp_error($result)) {
        echo '<div class="repsonse-error"><span class="code-message">' . esc_html($result->get_error_message()) . '</span></div>';
        wp_die();
    }
    echo '<div class="repsonse-success">Thành Công !<br>Mã đơn hàng của bạn là: ' . esc_html($result) . '</div>';
    wp_die();
}
