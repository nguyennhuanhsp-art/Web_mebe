<?php
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/report-pdf.php';

function thanh_lan_report_zone() {
    return new DateTimeZone('Asia/Ho_Chi_Minh');
}

function thanh_lan_report_now() {
    return new DateTimeImmutable('now', thanh_lan_report_zone());
}

function thanh_lan_report_bounds($range, $from, $to) {
    $zone = thanh_lan_report_zone();
    $today = thanh_lan_report_now();
    $end = $today->setTime(23, 59, 59);
    $note = '';
    $range = in_array($range, array('7', '30', '90', 'custom'), true) ? $range : '30';
    if ($range === 'custom') {
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $from, $zone);
        $custom_end = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $to, $zone);
        if (!$start || !$custom_end) {
            $range = '30';
            $note = 'Ngày chưa đúng, bảng đang mở 30 ngày.';
        } else {
            if ($custom_end < $start) {
                $swap = $start;
                $start = $custom_end;
                $custom_end = $swap;
            }
            $start = $start->setTime(0, 0, 0);
            $end = $custom_end->setTime(23, 59, 59);
            if ($start->diff($end)->days > 366) {
                $start = $end->modify('-366 days')->setTime(0, 0, 0);
                $note = 'Khoảng dài nhất là một năm, bảng đã rút về một năm gần nhất.';
            }
        }
    }
    if ($range === '7') {
        $start = $end->modify('-6 days')->setTime(0, 0, 0);
    } elseif ($range === '30') {
        $start = $end->modify('-29 days')->setTime(0, 0, 0);
    } elseif ($range === '90') {
        $start = $end->modify('-3 months')->setTime(0, 0, 0);
    }
    $names = array('7' => '7 ngày', '30' => '30 ngày', '90' => '3 tháng', 'custom' => 'Tùy chọn');
    return array(
        'range' => $range,
        'start' => $start,
        'end' => $end,
        'from' => $start->format('Y-m-d'),
        'to' => $end->format('Y-m-d'),
        'label' => $names[$range] . ', ' . $start->format('d/m/Y') . ' - ' . $end->format('d/m/Y'),
        'note' => $note,
    );
}

function thanh_lan_report_request_bounds() {
    $range = isset($_GET['range']) ? sanitize_key(wp_unslash($_GET['range'])) : '30';
    $from = isset($_GET['from']) ? sanitize_text_field(wp_unslash($_GET['from'])) : '';
    $to = isset($_GET['to']) ? sanitize_text_field(wp_unslash($_GET['to'])) : '';
    return thanh_lan_report_bounds($range, $from, $to);
}

function thanh_lan_report_money($amount) {
    return number_format((float) $amount, 0, ',', '.') . 'đ';
}

function thanh_lan_report_collect($bounds) {
    $start = $bounds['start'];
    $end = $bounds['end'];
    $days = array();
    $cursor = $start->setTime(0, 0, 0);
    $last = $end->setTime(0, 0, 0);
    $guard = 0;
    while ($cursor <= $last && $guard < 400) {
        $days[$cursor->format('Y-m-d')] = 0;
        $cursor = $cursor->modify('+1 day');
        $guard++;
    }
    $orders = array();
    $truncated_orders = false;
    if (function_exists('wc_get_orders')) {
        $orders = wc_get_orders(array(
            'limit' => 500,
            'status' => array('processing', 'completed', 'on-hold'),
            'date_created' => $start->getTimestamp() . '...' . $end->getTimestamp(),
            'orderby' => 'date',
            'order' => 'DESC',
            'return' => 'objects',
        ));
        $truncated_orders = count($orders) >= 500;
    }
    $total = 0;
    $count = 0;
    $zone = thanh_lan_report_zone();
    foreach ($orders as $order) {
        $count++;
        $amount = (float) $order->get_total();
        $total += $amount;
        $created = $order->get_date_created();
        if ($created) {
            $local = $created->setTimezone($zone);
            $key = $local->format('Y-m-d');
            if (isset($days[$key])) {
                $days[$key] += $amount;
            }
        }
    }
    $lead_posts = thanh_lan_report_lead_posts($start, $end);
    $lead_rows = array();
    foreach ($lead_posts as $post) {
        $lead_rows[] = thanh_lan_report_lead_row($post);
    }
    return array(
        'bounds' => $bounds,
        'label' => $bounds['label'],
        'total' => $total,
        'count' => $count,
        'average' => $count ? $total / $count : 0,
        'days' => $days,
        'lead_rows' => $lead_rows,
        'lead_count' => count($lead_rows),
        'truncated_orders' => $truncated_orders,
        'truncated_leads' => count($lead_posts) >= 500,
    );
}

function thanh_lan_report_lead_posts($start, $end) {
    if (!post_type_exists('tl_lead')) {
        return array();
    }
    $query = new WP_Query(array(
        'post_type' => 'tl_lead',
        'post_status' => 'publish',
        'posts_per_page' => 500,
        'orderby' => 'date',
        'order' => 'DESC',
        'date_query' => array(array(
            'column' => 'post_date_gmt',
            'after' => gmdate('Y-m-d H:i:s', $start->getTimestamp()),
            'before' => gmdate('Y-m-d H:i:s', $end->getTimestamp()),
            'inclusive' => true,
        )),
    ));
    return $query->posts;
}

function thanh_lan_report_lead_row($post) {
    $id = $post->ID;
    $when = get_post_time('d/m/Y H:i', false, $post);
    $listen = (string) get_post_meta($id, '_tl_date', true);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}:\d{2})/', $listen, $match)) {
        $listen = $match[3] . '/' . $match[2] . '/' . $match[1] . ' ' . $match[4];
    }
    return array(
        $when,
        get_the_title($post),
        (string) get_post_meta($id, '_tl_phone', true),
        (string) get_post_meta($id, '_tl_customer_email', true),
        (string) get_post_meta($id, '_tl_stage', true),
        (string) get_post_meta($id, '_tl_service', true),
        (string) get_post_meta($id, '_tl_district', true),
        $listen,
        (string) get_post_meta($id, '_tl_message', true),
        (string) get_post_meta($id, '_tl_source', true),
    );
}

function thanh_lan_report_excel_header() {
    return array('Thời gian', 'Tên', 'Điện thoại', 'Email', 'Giai đoạn', 'Dịch vụ', 'Quận', 'Giờ nghe máy', 'Lời nhắn', 'Nguồn');
}

function thanh_lan_report_excel($rows) {
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<?mso-application progid="Excel.Sheet"?>' . "\n";
    $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
    $xml .= '<Worksheet ss:Name="Lead"><Table>';
    foreach ($rows as $row) {
        $xml .= '<Row>';
        foreach ($row as $cell) {
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string) $cell, ENT_QUOTES, 'UTF-8') . '</Data></Cell>';
        }
        $xml .= '</Row>';
    }
    $xml .= '</Table></Worksheet></Workbook>';
    return $xml;
}

function thanh_lan_report_dir() {
    $upload = wp_upload_dir();
    if (!empty($upload['error'])) {
        return '';
    }
    $dir = trailingslashit($upload['basedir']) . 'thanh-lan';
    if (!wp_mkdir_p($dir)) {
        return '';
    }
    $guard = $dir . '/.htaccess';
    if (!file_exists($guard)) {
        file_put_contents($guard, "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }
    return $dir;
}

function thanh_lan_report_write_workbook() {
    if (!post_type_exists('tl_lead')) {
        return false;
    }
    $dir = thanh_lan_report_dir();
    if ($dir === '') {
        return false;
    }
    $query = new WP_Query(array(
        'post_type' => 'tl_lead',
        'post_status' => 'publish',
        'posts_per_page' => 2000,
        'orderby' => 'date',
        'order' => 'DESC',
    ));
    $rows = array(thanh_lan_report_excel_header());
    foreach ($query->posts as $post) {
        $rows[] = thanh_lan_report_lead_row($post);
    }
    return file_put_contents($dir . '/lead-tu-van.xls', thanh_lan_report_excel($rows)) !== false;
}

function thanh_lan_report_watch_lead_meta($meta_id, $post_id, $meta_key) {
    if ($meta_key !== '_tl_source' || get_post_type($post_id) !== 'tl_lead') {
        return;
    }
    thanh_lan_report_write_workbook();
}

add_action('added_post_meta', 'thanh_lan_report_watch_lead_meta', 10, 3);
add_action('updated_post_meta', 'thanh_lan_report_watch_lead_meta', 10, 3);

function thanh_lan_report_lines($data) {
    $lines = array(
        'Bao cao Thanh Lan Spa',
        $data['label'],
        'Doanh thu: ' . thanh_lan_report_money($data['total']),
        'So don: ' . $data['count'],
        'Trung binh moi don: ' . thanh_lan_report_money($data['average']),
        'Lead tu van: ' . $data['lead_count'],
        '',
        'Doanh thu theo ngay',
    );
    foreach ($data['days'] as $day => $amount) {
        $stamp = DateTimeImmutable::createFromFormat('Y-m-d', $day, thanh_lan_report_zone());
        $lines[] = ($stamp ? $stamp->format('d/m/Y') : $day) . '    ' . thanh_lan_report_money($amount);
    }
    $lines[] = '';
    $lines[] = 'Lead trong khoang nay';
    if (!$data['lead_rows']) {
        $lines[] = 'Chua co lead.';
    }
    foreach ($data['lead_rows'] as $row) {
        $lines[] = $row[0] . '  ' . $row[1] . '  ' . $row[2] . '  ' . $row[5];
    }
    if ($data['truncated_orders']) {
        $lines[] = 'Doanh thu lay 500 don moi nhat trong khoang nay.';
    }
    if ($data['truncated_leads']) {
        $lines[] = 'Excel va PDF lay 500 lead moi nhat trong khoang nay.';
    }
    $lines[] = 'Don dang xu ly, tam giu va hoan thanh. Don huy khong cong.';
    return thanh_lan_report_vietnamese($lines);
}

function thanh_lan_report_vietnamese($lines) {
    $map = array(
        'Bao cao Thanh Lan Spa' => 'Báo cáo Thanh Lan Spa',
        'So don: ' => 'Số đơn: ',
        'Trung binh moi don: ' => 'Trung bình mỗi đơn: ',
        'Lead tu van: ' => 'Lead tư vấn: ',
        'Doanh thu theo ngay' => 'Doanh thu theo ngày',
        'Lead trong khoang nay' => 'Lead trong khoảng này',
        'Chua co lead.' => 'Chưa có lead.',
        'Doanh thu lay 500 don moi nhat trong khoang nay.' => 'Doanh thu lấy 500 đơn mới nhất trong khoảng này.',
        'Excel va PDF lay 500 lead moi nhat trong khoang nay.' => 'Excel và PDF lấy 500 lead mới nhất trong khoảng này.',
        'Don dang xu ly, tam giu va hoan thanh. Don huy khong cong.' => 'Đơn đang xử lý, tạm giữ và hoàn thành. Đơn hủy không cộng.',
    );
    $out = array();
    foreach ($lines as $line) {
        $out[] = strtr($line, $map);
    }
    return $out;
}

function thanh_lan_report_download() {
    if (!thanh_lan_desk_can()) {
        return;
    }
    $export = isset($_GET['export']) ? sanitize_key(wp_unslash($_GET['export'])) : '';
    if (!in_array($export, array('excel', 'pdf', 'workbook'), true)) {
        return;
    }
    $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
    if (!wp_verify_nonce($nonce, 'thanh_lan_report')) {
        wp_die('Liên kết tải đã hết hạn. Mở lại trang doanh thu rồi tải lại.');
    }
    $bounds = thanh_lan_report_request_bounds();
    $slug = $bounds['from'] . '-' . $bounds['to'];
    if ($export === 'workbook') {
        thanh_lan_report_write_workbook();
        $rows = array(thanh_lan_report_excel_header());
        if (post_type_exists('tl_lead')) {
            $query = new WP_Query(array(
                'post_type' => 'tl_lead',
                'post_status' => 'publish',
                'posts_per_page' => 2000,
                'orderby' => 'date',
                'order' => 'DESC',
            ));
            foreach ($query->posts as $post) {
                $rows[] = thanh_lan_report_lead_row($post);
            }
        }
        thanh_lan_report_send_file('lead-tu-van.xls', thanh_lan_report_excel($rows), 'application/vnd.ms-excel');
    }
    $data = thanh_lan_report_collect($bounds);
    if ($export === 'excel') {
        $rows = array(thanh_lan_report_excel_header());
        foreach ($data['lead_rows'] as $row) {
            $rows[] = $row;
        }
        thanh_lan_report_send_file('lead-' . $slug . '.xls', thanh_lan_report_excel($rows), 'application/vnd.ms-excel');
    }
    thanh_lan_report_send_file('bao-cao-' . $slug . '.pdf', thanh_lan_pdf_report($data), 'application/pdf');
}

function thanh_lan_report_send_file($name, $body, $type) {
    status_header(200);
    nocache_headers();
    header('Content-Type: ' . $type);
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . strlen($body));
    echo $body;
    exit;
}

function thanh_lan_report_buckets($days) {
    $zone = thanh_lan_report_zone();
    $items = array();
    foreach ($days as $day => $amount) {
        $stamp = DateTimeImmutable::createFromFormat('Y-m-d', $day, $zone);
        $items[] = array(
            'key' => $day,
            'label' => $stamp ? $stamp->format('d/m') : $day,
            'amount' => (float) $amount,
        );
    }
    if (count($items) <= 31) {
        return $items;
    }
    $weeks = array();
    foreach ($items as $item) {
        $stamp = DateTimeImmutable::createFromFormat('Y-m-d', $item['key'], $zone);
        if (!$stamp) {
            continue;
        }
        $start = $stamp->modify('monday this week');
        $key = $start->format('Y-m-d');
        if (!isset($weeks[$key])) {
            $weeks[$key] = array('key' => $key, 'label' => $start->format('d/m'), 'amount' => 0);
        }
        $weeks[$key]['amount'] += $item['amount'];
    }
    return array_values($weeks);
}

function thanh_lan_report_focus($data) {
    $peak_key = '';
    $peak = 0.0;
    $active = 0;
    foreach ($data['days'] as $day => $amount) {
        $amount = (float) $amount;
        if ($amount > 0) {
            $active++;
        }
        if ($amount > $peak) {
            $peak = $amount;
            $peak_key = $day;
        }
    }
    return array(
        'peak_key' => $peak_key,
        'peak' => $peak,
        'active' => $active,
        'quiet' => count($data['days']) - $active,
    );
}

function thanh_lan_report_services($rows) {
    $counts = array();
    foreach ($rows as $row) {
        $name = trim((string) $row[5]);
        if ($name === '') {
            $name = 'Chưa chọn dịch vụ';
        }
        if (!isset($counts[$name])) {
            $counts[$name] = 0;
        }
        $counts[$name]++;
    }
    arsort($counts);
    return $counts;
}

function thanh_lan_report_render() {
    $bounds = thanh_lan_report_request_bounds();
    $data = thanh_lan_report_collect($bounds);
    $dir = thanh_lan_report_dir();
    if ($dir !== '' && !file_exists($dir . '/lead-tu-van.xls')) {
        thanh_lan_report_write_workbook();
    }
    $base = array('tab' => 'report');
    echo '<section class="desk-card"><h1>Doanh thu và lead</h1>';
    echo '<div class="desk-range">';
    foreach (array('7' => '7 ngày', '30' => '30 ngày', '90' => '3 tháng') as $key => $label) {
        $url = thanh_lan_desk_url(array_merge($base, array('range' => $key)));
        echo '<a' . ((string) $bounds['range'] === (string) $key ? ' class="on"' : '') . ' href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
    }
    echo '<form method="get" action="' . esc_url(thanh_lan_desk_url()) . '">';
    echo '<input type="hidden" name="tab" value="report" />';
    echo '<label>Từ <input type="date" name="from" value="' . esc_attr($bounds['from']) . '" required /></label>';
    echo '<label>Đến <input type="date" name="to" value="' . esc_attr($bounds['to']) . '" required /></label>';
    echo '<button class="' . ($bounds['range'] === 'custom' ? 'on' : '') . '" type="submit" name="range" value="custom">Xem khoảng này</button>';
    echo '</form></div>';
    if ($bounds['note'] !== '') {
        echo '<p class="desk-note">' . esc_html($bounds['note']) . '</p>';
    }
    $focus = thanh_lan_report_focus($data);
    $lead_class = $data['lead_count'] > 0 ? 'good' : 'alert';
    echo '<div class="desk-kpis">';
    echo '<article class="watch"><span>Doanh thu</span><strong>' . esc_html(thanh_lan_report_money($data['total'])) . '</strong></article>';
    echo '<article><span>Số đơn</span><strong>' . esc_html((string) $data['count']) . '</strong></article>';
    echo '<article><span>Trung bình mỗi đơn</span><strong>' . esc_html(thanh_lan_report_money($data['average'])) . '</strong></article>';
    echo '<article class="' . esc_attr($lead_class) . '"><span>Lead tư vấn</span><strong>' . esc_html((string) $data['lead_count']) . '</strong></article>';
    echo '</div>';
    $story = $bounds['label'] . '. ';
    if ($focus['peak_key'] !== '') {
        $peak_stamp = DateTimeImmutable::createFromFormat('Y-m-d', $focus['peak_key'], thanh_lan_report_zone());
        $story .= 'Ngày cao nhất là ' . ($peak_stamp ? $peak_stamp->format('d/m/Y') : $focus['peak_key']) . ', đạt ' . thanh_lan_report_money($focus['peak']) . '. ';
    }
    $story .= 'Có ' . $focus['active'] . ' ngày phát sinh đơn';
    if ($focus['quiet'] > 0) {
        $story .= ' và ' . $focus['quiet'] . ' ngày chưa có đơn';
    }
    $story .= '.';
    if ($data['lead_count'] === 0) {
        $story .= ' Chưa có lead tư vấn trong khoảng này.';
    }
    echo '<p class="desk-story">' . esc_html($story) . '</p>';
    $buckets = thanh_lan_report_buckets($data['days']);
    $max_bar = 0.0;
    foreach ($buckets as $bucket) {
        if ($bucket['amount'] > $max_bar) {
            $max_bar = $bucket['amount'];
        }
    }
    $chart_title = count($data['days']) > 31 ? 'Doanh thu theo tuần' : 'Doanh thu theo ngày';
    echo '<h2>' . esc_html($chart_title) . '</h2>';
    echo '<div class="desk-chart" role="img" aria-label="' . esc_attr($chart_title) . '">';
    $bucket_count = count($buckets);
    foreach ($buckets as $index => $bucket) {
        $height = $max_bar > 0 ? max(4, (int) round($bucket['amount'] / $max_bar * 140)) : 4;
        $class = 'desk-col';
        if ($bucket['amount'] <= 0) {
            $class .= ' empty';
            $height = 4;
        } elseif ($bucket['amount'] >= $max_bar) {
            $class .= ' hot';
        }
        $show_label = $bucket_count <= 16 || $index === $bucket_count - 1 || $index % (int) ceil($bucket_count / 8) === 0;
        echo '<div class="' . esc_attr($class) . '" title="' . esc_attr($bucket['label'] . ' ' . thanh_lan_report_money($bucket['amount'])) . '">';
        echo '<i style="height:' . esc_attr((string) $height) . 'px"></i>';
        echo '<b' . ($show_label ? '' : ' class="off"') . '>' . esc_html($show_label ? $bucket['label'] : '') . '</b></div>';
    }
    echo '</div>';
    $services = thanh_lan_report_services($data['lead_rows']);
    if ($services) {
        $max_service = max($services);
        echo '<h2>Lead theo dịch vụ</h2><div class="desk-hbars">';
        foreach ($services as $name => $count) {
            $width = max(8, (int) round($count / $max_service * 100));
            echo '<div><span>' . esc_html($name) . '</span><span class="track"><i style="width:' . esc_attr((string) $width) . '%"></i></span><strong>' . esc_html((string) $count) . '</strong></div>';
        }
        echo '</div>';
    }
    echo '<p class="desk-hint">Màu hồng là phần cần xem trước: doanh thu và cột cao nhất. Ô lead chuyển cam khi khoảng này chưa có khách để lại tư vấn. Đơn đang xử lý, tạm giữ và hoàn thành được tính. Đơn hủy không cộng.</p>';
    $excel = wp_nonce_url(thanh_lan_desk_url(array('tab' => 'report', 'range' => $bounds['range'], 'from' => $bounds['from'], 'to' => $bounds['to'], 'export' => 'excel')), 'thanh_lan_report');
    $pdf = wp_nonce_url(thanh_lan_desk_url(array('tab' => 'report', 'range' => $bounds['range'], 'from' => $bounds['from'], 'to' => $bounds['to'], 'export' => 'pdf')), 'thanh_lan_report');
    $book = wp_nonce_url(thanh_lan_desk_url(array('tab' => 'report', 'export' => 'workbook')), 'thanh_lan_report');
    echo '<p class="desk-actions"><a class="primary" href="' . esc_url($pdf) . '">Tải PDF</a>';
    echo '<a class="primary" href="' . esc_url($excel) . '">Tải Excel lead</a>';
    echo '<a class="primary" href="' . esc_url($book) . '">Excel toàn bộ lead</a></p>';
    echo '<p class="desk-hint">File Excel nằm trên website, chỉ tải khi chị đã đăng nhập trang này. File chưa được đưa lên Google Drive của ' . esc_html(thanh_lan_report_email()) . '. Sáng thứ Hai lúc 7:00, hộp thư đó nhận báo cáo tuần vừa rồi, kèm PDF và Excel.</p>';
    echo '<h2>Bảng doanh thu</h2><div class="desk-table"><table><thead><tr><th>Ngày</th><th>Doanh thu</th><th>Ghi chú</th></tr></thead><tbody>';
    $shown_days = 0;
    foreach ($data['days'] as $day => $amount) {
        if ((float) $amount <= 0) {
            continue;
        }
        $shown_days++;
        $stamp = DateTimeImmutable::createFromFormat('Y-m-d', $day, thanh_lan_report_zone());
        $is_peak = $day === $focus['peak_key'];
        echo '<tr' . ($is_peak ? ' class="desk-peak"' : '') . '><td>' . esc_html($stamp ? $stamp->format('d/m/Y') : $day) . '</td><td>' . esc_html(thanh_lan_report_money($amount)) . '</td><td>' . ($is_peak ? 'Cao nhất' : '') . '</td></tr>';
    }
    if (!$shown_days) {
        echo '<tr><td colspan="3">Chưa có đơn trong khoảng này.</td></tr>';
    }
    echo '</tbody></table></div>';
    if ($focus['quiet'] > 0) {
        echo '<p class="desk-hint">' . esc_html((string) $focus['quiet']) . ' ngày trong khoảng này chưa phát sinh đơn.</p>';
    }
    echo '<h2>Lead trong khoảng này</h2>';
    if (!$data['lead_rows']) {
        echo '<p>Chưa có lead.</p>';
    } else {
        echo '<div class="desk-table"><table><thead><tr><th>Thời gian</th><th>Tên</th><th>Điện thoại</th><th>Dịch vụ</th><th>Quận</th></tr></thead><tbody>';
        foreach ($data['lead_rows'] as $row) {
            echo '<tr><td>' . esc_html($row[0]) . '</td><td>' . esc_html($row[1]) . '</td><td>' . esc_html($row[2]) . '</td><td>' . esc_html($row[5]) . '</td><td>' . esc_html($row[6]) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    if ($data['truncated_orders']) {
        echo '<p>Bảng doanh thu lấy 500 đơn mới nhất trong khoảng này.</p>';
    }
    if ($data['truncated_leads']) {
        echo '<p>Bảng lead lấy 500 lead mới nhất trong khoảng này.</p>';
    }
    echo '</section>';
}

function thanh_lan_report_email() {
    $email = '';
    if (function_exists('get_option')) {
        $email = (string) get_option('thanh_lan_lead_email', '');
    }
    if ($email === '' && defined('THANH_LAN_LEAD_EMAIL')) {
        $email = (string) THANH_LAN_LEAD_EMAIL;
    }
    if ($email === '') {
        $email = 'thanhlanspa238@gmail.com';
    }
    return sanitize_email($email);
}

function thanh_lan_report_due_key($now = null) {
    $now = $now ? $now : thanh_lan_report_now();
    $monday = $now->modify('monday this week')->setTime(7, 0, 0);
    if ($now < $monday) {
        return '';
    }
    return $monday->format('Y-m-d');
}

function thanh_lan_report_previous_week($key) {
    $zone = thanh_lan_report_zone();
    $monday = new DateTimeImmutable($key . ' 07:00:00', $zone);
    $start = $monday->modify('-7 days')->setTime(0, 0, 0);
    $end = $monday->modify('-1 day')->setTime(23, 59, 59);
    $bounds = array(
        'range' => 'custom',
        'start' => $start,
        'end' => $end,
        'from' => $start->format('Y-m-d'),
        'to' => $end->format('Y-m-d'),
        'label' => 'Tuần ' . $start->format('d/m/Y') . ' - ' . $end->format('d/m/Y'),
        'note' => '',
    );
    return $bounds;
}

function thanh_lan_report_mail_html() {
    return 'text/html; charset=UTF-8';
}

function thanh_lan_mail_weekly_pack($key = '') {
    if ($key === '' || get_option('thanh_lan_report_week', '') === $key) {
        return;
    }
    if (!add_option('thanh_lan_report_lock', (string) time(), '', false)) {
        $locked = (int) get_option('thanh_lan_report_lock', 0);
        if ($locked && (time() - $locked) < 900) {
            return;
        }
        update_option('thanh_lan_report_lock', (string) time(), false);
    }
    $bounds = thanh_lan_report_previous_week($key);
    $data = thanh_lan_report_collect($bounds);
    $dir = thanh_lan_report_dir();
    if ($dir === '') {
        delete_option('thanh_lan_report_lock');
        return;
    }
    $pdf = $dir . '/bao-cao-tuan.pdf';
    $xls = $dir . '/lead-tuan.xls';
    $rows = array(thanh_lan_report_excel_header());
    foreach ($data['lead_rows'] as $row) {
        $rows[] = $row;
    }
    file_put_contents($pdf, thanh_lan_pdf_report($data));
    file_put_contents($xls, thanh_lan_report_excel($rows));
    thanh_lan_report_write_workbook();
    $email = thanh_lan_report_email();
    $subject = 'Báo cáo Thanh Lan Spa tuần ' . $bounds['start']->format('d/m') . ' - ' . $bounds['end']->format('d/m/Y');
    $focus = thanh_lan_report_focus($data);
    $body = '<p>Chào chị,</p>';
    $body .= '<p>Báo cáo tuần <strong>' . esc_html($bounds['start']->format('d/m/Y')) . ' - ' . esc_html($bounds['end']->format('d/m/Y')) . '</strong>.</p>';
    $body .= '<table cellpadding="8" cellspacing="0" style="border-collapse:collapse;width:100%;max-width:560px">';
    $body .= '<tr style="background:#1e88c4;color:#fff"><td colspan="2"><strong>Tổng quan</strong></td></tr>';
    $body .= '<tr style="background:#fff7fa"><td>Doanh thu</td><td><strong style="color:#e84c7c">' . esc_html(thanh_lan_report_money($data['total'])) . '</strong></td></tr>';
    $body .= '<tr><td>Số đơn</td><td>' . esc_html((string) $data['count']) . '</td></tr>';
    $body .= '<tr><td>Trung bình mỗi đơn</td><td>' . esc_html(thanh_lan_report_money($data['average'])) . '</td></tr>';
    $lead_color = $data['lead_count'] > 0 ? '#1d6b3a' : '#9a6208';
    $body .= '<tr><td>Lead tư vấn</td><td><strong style="color:' . $lead_color . '">' . esc_html((string) $data['lead_count']) . '</strong></td></tr>';
    $body .= '</table>';
    if ($focus['peak_key'] !== '') {
        $peak_stamp = DateTimeImmutable::createFromFormat('Y-m-d', $focus['peak_key'], thanh_lan_report_zone());
        $body .= '<p>Ngày cao nhất: <strong>' . esc_html($peak_stamp ? $peak_stamp->format('d/m/Y') : $focus['peak_key']) . '</strong>, ' . esc_html(thanh_lan_report_money($focus['peak'])) . '.</p>';
    }
    $body .= '<p>File PDF có biểu đồ và bảng cùng số liệu này. File Excel là lead trong tuần. Đơn đang xử lý, tạm giữ và hoàn thành được tính. Đơn hủy không cộng.</p>';
    add_filter('wp_mail_content_type', 'thanh_lan_report_mail_html');
    $sent = wp_mail($email, $subject, $body, array(), array($pdf, $xls));
    remove_filter('wp_mail_content_type', 'thanh_lan_report_mail_html');
    if ($sent) {
        update_option('thanh_lan_report_week', $key, false);
    }
    delete_option('thanh_lan_report_lock');
}

function thanh_lan_report_maybe_send() {
    $key = thanh_lan_report_due_key();
    if ($key === '') {
        return;
    }
    if ((string) get_option('thanh_lan_report_week', '') === '') {
        update_option('thanh_lan_report_week', $key, false);
        return;
    }
    if ((string) get_option('thanh_lan_report_week', '') === $key) {
        return;
    }
    thanh_lan_mail_weekly_pack($key);
}

function thanh_lan_report_next_monday() {
    $now = thanh_lan_report_now();
    $monday = $now->modify('monday this week')->setTime(7, 0, 0);
    if ($now >= $monday) {
        $monday = $monday->modify('+7 days');
    }
    return $monday->getTimestamp();
}

add_action('init', function () {
    remove_action('thanh_lan_weekly_report', 'thanh_lan_send_weekly_report');
    if (!has_action('thanh_lan_weekly_report', 'thanh_lan_report_maybe_send')) {
        add_action('thanh_lan_weekly_report', 'thanh_lan_report_maybe_send');
    }
    $want = thanh_lan_report_next_monday();
    $next = wp_next_scheduled('thanh_lan_weekly_report');
    if ($next !== $want) {
        wp_clear_scheduled_hook('thanh_lan_weekly_report');
        wp_schedule_event($want, 'weekly', 'thanh_lan_weekly_report');
    }
    if (wp_doing_ajax()) {
        return;
    }
    thanh_lan_report_maybe_send();
}, 30);
