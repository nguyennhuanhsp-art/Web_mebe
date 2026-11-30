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

function thanh_lan_desk_topics() {
    return array(
        'me-bau-can-biet' => 'Mẹ bầu cần biết',
        'me-sau-sinh-can-biet' => 'Mẹ sau sinh cần biết',
        'huong-dan-cham-soc-be' => 'Hướng dẫn chăm sóc bé',
        'dau-an-thanh-lan' => 'Dấu ấn Thanh Lan',
    );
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
    if ($action === 'save_story') {
        thanh_lan_desk_save_story();
    }
    if ($action === 'trash_story') {
        thanh_lan_desk_trash_story();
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
        'story' => 'Đã lưu bài viết. Bài đang hiện trong mục Kiến thức.',
        'story-draft' => 'Đã lưu bản nháp. Bài chưa hiện trên web.',
        'story-image' => 'Bài đã lưu, nhưng ảnh không hợp lệ hoặc nặng hơn 8MB.',
        'story-trash' => 'Đã đưa bài vào thùng rác.',
        'story-name' => 'Cần nhập tiêu đề bài.',
        'topic' => 'Chọn một mục trong Kiến thức.',
    );
    if (!isset($map[$code])) {
        return;
    }
    $ok = in_array($code, array('saved', 'trashed', 'order', 'story', 'story-draft', 'story-trash', 'story-image'), true);
    echo '<p class="desk-note ' . ($ok ? 'ok' : 'bad') . '">' . esc_html($map[$code]) . '</p>';
}

function thanh_lan_desk_screen() {
    $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'overview';
    if (!in_array($tab, array('overview', 'products', 'product', 'stories', 'story', 'orders', 'report'), true)) {
        $tab = 'overview';
    }
    if (!thanh_lan_desk_can()) {
        $tab = 'login';
    }
    status_header($tab === 'login' ? 200 : 200);
    nocache_headers();
    header('X-Robots-Tag: noindex, nofollow', true);
    header('Content-Type: text/html; charset=' . get_bloginfo('charset'));
    $css = get_template_directory_uri() . '/assets/desk.css?v=2';
    $titles = array(
        'login' => 'Đăng nhập quản lý',
        'overview' => 'Tổng quan',
        'products' => 'Sản phẩm',
        'product' => 'Sửa sản phẩm',
        'stories' => 'Kiến thức',
        'story' => 'Đăng bài Kiến thức',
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
            'stories' => 'Kiến thức',
            'orders' => 'Đơn hàng',
            'report' => 'Doanh thu',
        );
        foreach ($tabs as $key => $label) {
            $on = $tab === $key || ($tab === 'product' && $key === 'products') || ($tab === 'story' && $key === 'stories');
            echo '<a' . ($on ? ' class="on"' : '') . ' href="' . esc_url(thanh_lan_desk_url(array('tab' => $key))) . '">' . esc_html($label) . '</a>';
        }
        echo '</nav>';
        thanh_lan_desk_notice();
        if ($tab === 'products' || $tab === 'product') {
            echo '<p class="desk-hint">Giá và kho lưu trong WooCommerce. Trang cửa hàng khách xem vẫn là báo giá cho đến khi bật đặt hàng.</p>';
        }
        if ($tab === 'overview') {
            thanh_lan_desk_overview();
        } elseif ($tab === 'orders') {
            thanh_lan_desk_orders_view();
        } elseif ($tab === 'report') {
            thanh_lan_desk_report_view();
        } elseif ($tab === 'product') {
            thanh_lan_desk_product_view();
        } elseif ($tab === 'stories') {
            thanh_lan_desk_stories_view();
        } elseif ($tab === 'story') {
            thanh_lan_desk_story_view();
        } else {
            thanh_lan_desk_products_view();
        }
    }
    echo '</main></body></html>';
}

function thanh_lan_desk_login_view() {
    echo '<section class="desk-card desk-login"><h1>Đăng nhập</h1>';
    echo '<p>Nhân viên đăng nhập tại đây để đăng bài Kiến thức, đăng sản phẩm và xem đơn. Không cần vào màn hình WordPress. Khách mua hàng không vào được trang này.</p>';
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
    $rows = is_object($orders) && isset($orders->orders) ? $orders->orders : array();
    if (!$rows) {
        echo '<p>Chưa có đơn. Khi khách đặt và chọn trả tiền khi nhận hàng, đơn sẽ hiện ở đây.</p></section>';
        return;
    }
    echo '<div class="desk-table"><table><thead><tr><th>Mã</th><th>Ngày</th><th>Khách</th><th>Tổng</th><th>Thanh toán</th><th>Trạng thái</th></tr></thead><tbody>';
    foreach ($rows as $order) {
        $created = $order->get_date_created();
        echo '<tr><td>#' . esc_html($order->get_order_number()) . '</td>';
        echo '<td>' . esc_html($created ? $created->date_i18n('d/m/Y H:i') : '') . '</td>';
        echo '<td>' . esc_html($order->get_formatted_billing_full_name()) . '<small>' . esc_html($order->get_billing_phone()) . '</small></td>';
        echo '<td>' . esc_html(thanh_lan_desk_money($order->get_total())) . '</td>';
        echo '<td>' . esc_html($order->get_payment_method_title()) . '</td><td>';
        echo '<form method="post" action="' . esc_url(thanh_lan_desk_url()) . '">';
        wp_nonce_field('thanh_lan_desk', 'thanh_lan_desk_nonce');
        echo '<input type="hidden" name="desk_action" value="order_status" /><input type="hidden" name="order_id" value="' . esc_attr((string) $order->get_id()) . '" />';
        echo '<select name="order_status">';
        foreach (array('pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed') as $status) {
            echo '<option value="' . esc_attr($status) . '"' . selected($order->get_status() === $status, true, false) . '>' . esc_html(thanh_lan_desk_status_label($status)) . '</option>';
        }
        echo '</select> <button type="submit">Lưu</button></form></td></tr>';
    }
    echo '</tbody></table></div>';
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

function thanh_lan_desk_story_plain($html) {
    $html = (string) $html;
    if ($html === '') {
        return '';
    }
    if (preg_match('/<(?!\/?p\b|br\s*\/?>)/i', $html)) {
        return $html;
    }
    $html = preg_replace('/<br\s*\/?>/i', "\n", $html);
    $html = preg_replace('/<\/p>\s*<p[^>]*>/i', "\n\n", $html);
    return trim(wp_strip_all_tags($html));
}

function thanh_lan_desk_story_html($raw) {
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '';
    }
    if (strpos($raw, '<') !== false) {
        return wp_kses_post($raw);
    }
    $html = '';
    foreach (preg_split("/\n\s*\n/", $raw) as $part) {
        $part = trim($part);
        if ($part === '') {
            continue;
        }
        $html .= '<p>' . nl2br(esc_html($part)) . '</p>';
    }
    return $html;
}

function thanh_lan_desk_story_ok($post_id) {
    $post = get_post($post_id);
    if (!$post || $post->post_type !== 'post') {
        return false;
    }
    $terms = wp_get_post_terms($post_id, 'category', array('fields' => 'slugs'));
    if (is_wp_error($terms)) {
        return false;
    }
    return (bool) array_intersect(array_keys(thanh_lan_desk_topics()), $terms);
}

function thanh_lan_desk_take_image($field) {
    if (empty($_FILES[$field]['name'])) {
        return 0;
    }
    $size = isset($_FILES[$field]['size']) ? (int) $_FILES[$field]['size'] : 0;
    if ($size > 8 * MB_IN_BYTES) {
        return new WP_Error('image', 'large');
    }
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $check = wp_check_filetype_and_ext($_FILES[$field]['tmp_name'], $_FILES[$field]['name']);
    if (empty($check['type']) || strpos($check['type'], 'image/') !== 0) {
        return new WP_Error('image', 'type');
    }
    $attach = media_handle_upload($field, 0);
    if (is_wp_error($attach)) {
        return $attach;
    }
    return (int) $attach;
}

function thanh_lan_desk_save_story() {
    if (!current_user_can('edit_posts') && !current_user_can('manage_woocommerce')) {
        thanh_lan_desk_redirect(array('tab' => 'stories', 'notice' => 'forbidden'));
    }
    $id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $title = isset($_POST['story_title']) ? sanitize_text_field(wp_unslash($_POST['story_title'])) : '';
    $topic = isset($_POST['topic']) ? sanitize_title(wp_unslash($_POST['topic'])) : '';
    if ($title === '') {
        thanh_lan_desk_redirect(array('tab' => 'story', 'id' => $id, 'notice' => 'story-name'));
    }
    if (!isset(thanh_lan_desk_topics()[$topic])) {
        thanh_lan_desk_redirect(array('tab' => 'story', 'id' => $id, 'notice' => 'topic'));
    }
    if ($id && !thanh_lan_desk_story_ok($id)) {
        thanh_lan_desk_redirect(array('tab' => 'stories', 'notice' => 'missing'));
    }
    $status = isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : 'publish';
    if (!in_array($status, array('publish', 'draft'), true)) {
        $status = 'draft';
    }
    $data = array(
        'post_type' => 'post',
        'post_status' => $status,
        'post_title' => $title,
        'post_excerpt' => isset($_POST['excerpt']) ? sanitize_textarea_field(wp_unslash($_POST['excerpt'])) : '',
        'post_content' => thanh_lan_desk_story_html(isset($_POST['content']) ? wp_unslash($_POST['content']) : ''),
    );
    if ($id) {
        $data['ID'] = $id;
    } else {
        $data['post_author'] = get_current_user_id();
    }
    $saved = wp_insert_post($data, true);
    if (is_wp_error($saved)) {
        thanh_lan_desk_redirect(array('tab' => 'story', 'id' => $id, 'notice' => 'missing'));
    }
    $term = get_term_by('slug', $topic, 'category');
    if ($term && !is_wp_error($term)) {
        wp_set_object_terms((int) $saved, array((int) $term->term_id), 'category', false);
    }
    $image = thanh_lan_desk_take_image('image');
    if (is_wp_error($image)) {
        thanh_lan_desk_redirect(array('tab' => 'story', 'id' => (int) $saved, 'notice' => 'story-image'));
    }
    if ($image) {
        set_post_thumbnail((int) $saved, $image);
    }
    thanh_lan_desk_redirect(array('tab' => 'story', 'id' => (int) $saved, 'notice' => $status === 'publish' ? 'story' : 'story-draft'));
}

function thanh_lan_desk_trash_story() {
    $id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    if (!$id || !thanh_lan_desk_story_ok($id)) {
        thanh_lan_desk_redirect(array('tab' => 'stories', 'notice' => 'missing'));
    }
    wp_trash_post($id);
    thanh_lan_desk_redirect(array('tab' => 'stories', 'notice' => 'story-trash'));
}

function thanh_lan_desk_overview() {
    $products = wp_count_posts('product');
    $published = isset($products->publish) ? (int) $products->publish : 0;
    $stories = new WP_Query(array(
        'post_type' => 'post',
        'post_status' => 'publish',
        'posts_per_page' => 5,
        'tax_query' => array(array(
            'taxonomy' => 'category',
            'field' => 'slug',
            'terms' => array_keys(thanh_lan_desk_topics()),
        )),
    ));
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
    echo '<p class="desk-actions"><a class="primary" href="' . esc_url(thanh_lan_desk_url(array('tab' => 'story'))) . '">Đăng bài Kiến thức</a> ';
    echo '<a class="primary" href="' . esc_url(thanh_lan_desk_url(array('tab' => 'product'))) . '">Thêm sản phẩm</a></p>';
    echo '<h2>Bài Kiến thức mới</h2>';
    if (!$stories->have_posts()) {
        echo '<p>Chưa có bài trong bốn mục Kiến thức.</p></section>';
        return;
    }
    echo '<ul class="desk-list">';
    while ($stories->have_posts()) {
        $stories->the_post();
        echo '<li><a href="' . esc_url(thanh_lan_desk_url(array('tab' => 'story', 'id' => get_the_ID()))) . '">' . esc_html(get_the_title()) . '</a>';
        echo ' <a href="' . esc_url(get_permalink()) . '" target="_blank" rel="noopener">Xem bài</a></li>';
    }
    echo '</ul></section>';
    wp_reset_postdata();
}

function thanh_lan_desk_stories_view() {
    $paged = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
    $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
    $query = new WP_Query(array(
        'post_type' => 'post',
        'post_status' => array('publish', 'draft'),
        'posts_per_page' => 20,
        'paged' => $paged,
        's' => $search,
        'tax_query' => array(array(
            'taxonomy' => 'category',
            'field' => 'slug',
            'terms' => array_keys(thanh_lan_desk_topics()),
        )),
    ));
    echo '<section class="desk-card"><div class="desk-row"><h1>Kiến thức</h1>';
    echo '<a class="primary" href="' . esc_url(thanh_lan_desk_url(array('tab' => 'story'))) . '">Đăng bài mới</a></div>';
    echo '<form class="desk-search" method="get" action="' . esc_url(thanh_lan_desk_url()) . '">';
    echo '<input type="hidden" name="tab" value="stories" /><input name="s" value="' . esc_attr($search) . '" placeholder="Tìm tiêu đề bài" />';
    echo '<button type="submit">Tìm</button></form>';
    if (!$query->have_posts()) {
        echo '<p>Chưa có bài khớp.</p></section>';
        return;
    }
    echo '<div class="desk-table"><table><thead><tr><th>Tiêu đề</th><th>Mục</th><th>Trạng thái</th><th></th></tr></thead><tbody>';
    while ($query->have_posts()) {
        $query->the_post();
        $terms = get_the_terms(get_the_ID(), 'category');
        $topic = ($terms && !is_wp_error($terms)) ? $terms[0]->name : '';
        echo '<tr><td><a href="' . esc_url(thanh_lan_desk_url(array('tab' => 'story', 'id' => get_the_ID()))) . '">' . esc_html(get_the_title()) . '</a></td>';
        echo '<td>' . esc_html($topic) . '</td><td>' . esc_html(get_post_status() === 'publish' ? 'Đang hiện' : 'Bản nháp') . '</td>';
        echo '<td><a href="' . esc_url(get_permalink()) . '" target="_blank" rel="noopener">Xem</a></td></tr>';
    }
    echo '</tbody></table></div></section>';
    wp_reset_postdata();
}

function thanh_lan_desk_story_view() {
    $id = isset($_GET['id']) ? absint($_GET['id']) : 0;
    $post = $id ? get_post($id) : null;
    if ($id && (!$post || !thanh_lan_desk_story_ok($id))) {
        echo '<p class="desk-note bad">Không thấy bài trong mục Kiến thức.</p>';
        return;
    }
    $current = '';
    if ($post) {
        $terms = get_the_terms($post->ID, 'category');
        if ($terms && !is_wp_error($terms)) {
            $current = $terms[0]->slug;
        }
    }
    echo '<section class="desk-card"><h1>' . esc_html($id ? 'Sửa bài Kiến thức' : 'Đăng bài Kiến thức') . '</h1>';
    echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(thanh_lan_desk_url()) . '">';
    wp_nonce_field('thanh_lan_desk', 'thanh_lan_desk_nonce');
    echo '<input type="hidden" name="desk_action" value="save_story" /><input type="hidden" name="story_id" value="' . esc_attr((string) $id) . '" />';
    echo '<div class="desk-form">';
    echo '<label class="wide">Tiêu đề<input name="story_title" required value="' . esc_attr($post ? $post->post_title : '') . '" /></label>';
    echo '<label>Mục<select name="topic" required><option value="">Chọn mục</option>';
    foreach (thanh_lan_desk_topics() as $slug => $label) {
        echo '<option value="' . esc_attr($slug) . '"' . selected($current === $slug, true, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select></label>';
    echo '<label>Trạng thái<select name="status"><option value="publish"' . selected(!$post || $post->post_status === 'publish', true, false) . '>Đăng lên web</option><option value="draft"' . selected($post && $post->post_status === 'draft', true, false) . '>Bản nháp</option></select></label>';
    echo '<label class="wide">Mô tả ngắn<textarea name="excerpt" rows="2">' . esc_textarea($post ? $post->post_excerpt : '') . '</textarea></label>';
    echo '<label class="wide">Nội dung bài<textarea name="content" rows="12" required>' . esc_textarea($post ? thanh_lan_desk_story_plain($post->post_content) : '') . '</textarea></label>';
    echo '<p class="desk-hint wide">Viết từng đoạn và cách một dòng trống. Ảnh đại diện hiện trên thẻ bài và cạnh bài.</p>';
    echo '<label>Ảnh đại diện<input type="file" name="image" accept="image/jpeg,image/png,image/webp" /></label>';
    if ($post && has_post_thumbnail($post)) {
        echo '<div class="desk-photo">' . get_the_post_thumbnail($post, 'medium') . '</div>';
    }
    echo '</div><p class="desk-actions"><button class="primary" type="submit">Lưu bài</button></p></form>';
    if ($id) {
        echo '<p><a href="' . esc_url(get_permalink($post)) . '" target="_blank" rel="noopener">Xem bài trên web</a></p>';
        echo '<form class="desk-trash" method="post" action="' . esc_url(thanh_lan_desk_url()) . '" onsubmit="return confirm(\'Đưa bài này vào thùng rác?\');">';
        wp_nonce_field('thanh_lan_desk', 'thanh_lan_desk_nonce');
        echo '<input type="hidden" name="desk_action" value="trash_story" /><input type="hidden" name="story_id" value="' . esc_attr((string) $id) . '" />';
        echo '<button type="submit">Đưa vào thùng rác</button></form>';
    }
    echo '</section>';
}
