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
    wp_enqueue_style('thanh-lan-site', get_template_directory_uri() . '/assets/site.css', array('thanh-lan-fonts'), '1.6.0');
    wp_enqueue_style('thanh-lan', get_stylesheet_uri(), array('thanh-lan-site'), '1.2.0');
    wp_enqueue_script('thanh-lan-site', get_template_directory_uri() . '/assets/site.js', array(), '1.6.2', true);
    wp_localize_script('thanh-lan-site', 'thanhLanLead', array(
        'ajax' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('thanh_lan_lead'),
    ));
});

add_filter('woocommerce_enqueue_styles', '__return_empty_array');

function thanh_lan_is_hoithao_host() {
    $host = isset($_SERVER['HTTP_HOST']) ? strtolower(wp_unslash($_SERVER['HTTP_HOST'])) : '';
    $host = preg_replace('/:\d+$/', '', $host);
    return $host === 'hoithao.tolan.vn';
}

add_filter('redirect_canonical', function ($redirect) {
    if (thanh_lan_is_hoithao_host()) {
        return false;
    }
    return $redirect;
});

add_filter('do_redirect_guess_404_permalink', function ($guess) {
    $path = isset($_SERVER['REQUEST_URI']) ? wp_parse_url(wp_unslash($_SERVER['REQUEST_URI']), PHP_URL_PATH) : '';
    if ($path === '/hoi-thao' || $path === '/hoi-thao/') {
        return false;
    }
    return $guess;
});

add_action('init', function () {
    if (!thanh_lan_is_hoithao_host()) {
        return;
    }
    // admin-ajax must reach the lead handler. Exiting here made the seminar form look like a network error.
    if ((defined('DOING_AJAX') && DOING_AJAX) || (defined('DOING_CRON') && DOING_CRON)) {
        return;
    }
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
    nocache_headers();
    status_header(200);
    $file = get_template_directory() . '/landing-hoi-thao.html';
    $body = is_readable($file) ? file_get_contents($file) : '';
    $body = str_replace('__LEAD_NONCE__', wp_create_nonce('thanh_lan_lead'), $body);
    echo '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8" /><meta name="viewport" content="width=device-width, initial-scale=1" />';
    echo '<title>Hội thảo chăm sóc Mẹ &amp; Bé – Thanh Lan Spa</title>';
    echo '<link rel="preconnect" href="https://fonts.googleapis.com" /><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />';
    echo '<link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet" />';
    echo '<style>body{margin:0;background:#fffaf7}</style></head><body>';
    echo $body;
    echo '</body></html>';
    exit;
}, 0);
