<?php
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/tl-font.php';

function thanh_lan_pdf_bytes($lines) {
    $map = thanh_lan_font_map();
    $metrics = thanh_lan_font_metrics();
    $font = thanh_lan_font_ttf();
    $size = 11;
    $title_size = 16;
    $wrapped = array();
    foreach ($lines as $index => $line) {
        $line = (string) $line;
        $use = ($index === 0) ? $title_size : $size;
        $limit = ($index === 0) ? 500 : 515;
        $parts = thanh_lan_pdf_wrap($line, $use, $limit, $map);
        if (!$parts) {
            $parts = array('');
        }
        foreach ($parts as $part_index => $part) {
            $wrapped[] = array($part, ($index === 0 && $part_index === 0) ? $title_size : $size);
        }
    }
    $per_page = 44;
    $pages = array_chunk($wrapped, $per_page);
    if (!$pages) {
        $pages = array(array(array('', $size)));
    }
    $contents = array();
    foreach ($pages as $page_lines) {
        $y = 800;
        $ops = "BT\n/F1 " . $title_size . " Tf\n40 " . $y . " Td\n";
        $current = 0;
        foreach ($page_lines as $item) {
            list($text, $use) = $item;
            if ($current !== $use) {
                $ops .= "/F1 " . $use . " Tf\n";
                $current = $use;
            }
            $ops .= '<' . thanh_lan_pdf_hex($text, $map) . "> Tj\n";
            $lead = $use + 5;
            $ops .= "0 -" . $lead . " Td\n";
        }
        $ops .= "ET";
        $contents[] = $ops;
    }
    return thanh_lan_pdf_assemble($contents, $font, $map, $metrics);
}

function thanh_lan_pdf_wrap($text, $size, $limit, $map) {
    $text = str_replace(array("\r", "\n"), ' ', $text);
    if ($text === '') {
        return array('');
    }
    $words = preg_split('/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    $lines = array();
    $current = '';
    foreach ($words as $word) {
        $next = $current . $word;
        if ($current !== '' && thanh_lan_pdf_width($next, $size, $map) > $limit) {
            $lines[] = rtrim($current);
            $current = ltrim($word);
            continue;
        }
        $current = $next;
    }
    if ($current !== '') {
        $lines[] = rtrim($current);
    }
    return $lines;
}

function thanh_lan_pdf_width($text, $size, $map) {
    $width = 0;
    $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
    $space = isset($map[32]) ? $map[32][1] : 300;
    foreach ($chars as $char) {
        $code = function_exists('mb_ord') ? mb_ord($char, 'UTF-8') : thanh_lan_pdf_ord($char);
        $width += isset($map[$code]) ? $map[$code][1] : $space;
    }
    return $width * $size / 1000;
}

function thanh_lan_pdf_ord($char) {
    $bytes = unpack('C*', $char);
    $bytes = array_values($bytes);
    $n = count($bytes);
    if ($n === 1) {
        return $bytes[0];
    }
    if ($n === 2) {
        return (($bytes[0] & 31) << 6) | ($bytes[1] & 63);
    }
    if ($n === 3) {
        return (($bytes[0] & 15) << 12) | (($bytes[1] & 63) << 6) | ($bytes[2] & 63);
    }
    return 32;
}

function thanh_lan_pdf_hex($text, $map) {
    $hex = '';
    $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
    $fallback = isset($map[63]) ? $map[63][0] : 1;
    foreach ($chars as $char) {
        $code = function_exists('mb_ord') ? mb_ord($char, 'UTF-8') : thanh_lan_pdf_ord($char);
        $gid = isset($map[$code]) ? $map[$code][0] : $fallback;
        $hex .= sprintf('%04X', $gid);
    }
    return $hex;
}

function thanh_lan_pdf_assemble($contents, $font, $map, $metrics) {
    $widths = array();
    foreach ($map as $item) {
        $widths[$item[0]] = $item[1];
    }
    ksort($widths);
    $w = array();
    foreach ($widths as $gid => $width) {
        $w[] = $gid . ' [' . $width . ']';
    }
    $bf = array();
    $chunks = array();
    $current = array();
    foreach ($map as $unicode => $item) {
        $current[] = sprintf('<%04X> <%04X>', $item[0], $unicode);
        if (count($current) === 100) {
            $chunks[] = $current;
            $current = array();
        }
    }
    if ($current) {
        $chunks[] = $current;
    }
    $cmap = "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n"
        . "/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n"
        . "/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n"
        . "1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n";
    foreach ($chunks as $chunk) {
        $cmap .= count($chunk) . " beginbfchar\n" . implode("\n", $chunk) . "\nendbfchar\n";
    }
    $cmap .= "endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend\n";
    $bbox = $metrics['bbox'];
    $objects = array();
    $page_ids = array();
    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[3] = '<< /Type /Font /Subtype /Type0 /BaseFont /ThanhLanSans /Encoding /Identity-H /DescendantFonts [4 0 R] /ToUnicode 7 0 R >>';
    $objects[4] = '<< /Type /Font /Subtype /CIDFontType2 /BaseFont /ThanhLanSans /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor 5 0 R /DW 600 /W [' . implode(' ', $w) . '] /CIDToGIDMap /Identity >>';
    $objects[5] = '<< /Type /FontDescriptor /FontName /ThanhLanSans /Flags 32 /FontBBox [' . implode(' ', $bbox) . '] /ItalicAngle 0 /Ascent ' . $metrics['ascent'] . ' /Descent ' . $metrics['descent'] . ' /CapHeight ' . $metrics['ascent'] . ' /StemV 80 /FontFile2 6 0 R >>';
    $objects[6] = '<< /Length ' . strlen($font) . ' /Length1 ' . strlen($font) . " >>\nstream\n" . $font . "\nendstream";
    $objects[7] = '<< /Length ' . strlen($cmap) . " >>\nstream\n" . $cmap . "\nendstream";
    $next = 8;
    foreach ($contents as $stream) {
        $content_id = $next;
        $page_id = $next + 1;
        $next += 2;
        $objects[$content_id] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream";
        $objects[$page_id] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents ' . $content_id . ' 0 R /Resources << /Font << /F1 3 0 R >> >> >>';
        $page_ids[] = $page_id;
    }
    $kids = array();
    foreach ($page_ids as $id) {
        $kids[] = $id . ' 0 R';
    }
    $objects[2] = '<< /Type /Pages /Count ' . count($page_ids) . ' /Kids [' . implode(' ', $kids) . '] >>';
    ksort($objects);
    $pdf = "%PDF-1.4\n";
    $offsets = array(0);
    $max = max(array_keys($objects));
    for ($id = 1; $id <= $max; $id++) {
        $offsets[$id] = strlen($pdf);
        $pdf .= $id . " 0 obj\n" . $objects[$id] . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . ($max + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($id = 1; $id <= $max; $id++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
    }
    $pdf .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
    return $pdf;
}

function thanh_lan_pdf_fill($r, $g, $b, $x, $y, $w, $h) {
    return sprintf("%.3f %.3f %.3f rg\n%.1f %.1f %.1f %.1f re\nf\n", $r, $g, $b, $x, $y, $w, $h);
}

function thanh_lan_pdf_t($text, $size, $x, $y, $map) {
    return "BT\n/F1 " . $size . " Tf\n1 0 0 1 " . round($x, 1) . ' ' . round($y, 1) . " Tm\n<" . thanh_lan_pdf_hex((string) $text, $map) . "> Tj\nET\n";
}

function thanh_lan_pdf_clip($text, $size, $limit, $map) {
    $text = (string) $text;
    if (thanh_lan_pdf_width($text, $size, $map) <= $limit) {
        return $text;
    }
    $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
    $out = '';
    foreach ($chars as $char) {
        if (thanh_lan_pdf_width($out . $char . '...', $size, $map) > $limit) {
            break;
        }
        $out .= $char;
    }
    return $out . '...';
}

function thanh_lan_pdf_report($data) {
    $map = thanh_lan_font_map();
    $pages = thanh_lan_pdf_report_pages($data, $map);
    return thanh_lan_pdf_assemble($pages, thanh_lan_font_ttf(), $map, thanh_lan_font_metrics());
}

function thanh_lan_pdf_report_pages($data, $map) {
    $focus = function_exists('thanh_lan_report_focus') ? thanh_lan_report_focus($data) : array('peak_key' => '', 'peak' => 0, 'active' => 0, 'quiet' => 0);
    $buckets = function_exists('thanh_lan_report_buckets') ? thanh_lan_report_buckets($data['days']) : array();
    $page = thanh_lan_pdf_fill(0.984, 0.969, 0.973, 0, 0, 595, 842);
    $page .= thanh_lan_pdf_fill(0.118, 0.533, 0.769, 0, 778, 595, 64);
    $page .= "1 1 1 rg\n";
    $page .= thanh_lan_pdf_t('Báo cáo Thanh Lan Spa', 18, 36, 810, $map);
    $page .= thanh_lan_pdf_t((string) $data['label'], 10, 36, 790, $map);
    $cards = array(
        array('Doanh thu', thanh_lan_report_money($data['total']), 'watch'),
        array('Số đơn', (string) $data['count'], 'plain'),
        array('Trung bình mỗi đơn', thanh_lan_report_money($data['average']), 'plain'),
        array('Lead tư vấn', (string) $data['lead_count'], $data['lead_count'] > 0 ? 'good' : 'alert'),
    );
    $tones = array(
        'watch' => array(1, 0.969, 0.980, 0.910, 0.298, 0.486),
        'plain' => array(1, 1, 1, 0.118, 0.533, 0.769),
        'good' => array(0.953, 0.984, 0.965, 0.114, 0.604, 0.227),
        'alert' => array(1, 0.973, 0.910, 0.816, 0.541, 0.102),
    );
    foreach ($cards as $index => $card) {
        $x = 28 + $index * 140;
        $tone = $tones[$card[2]];
        $page .= thanh_lan_pdf_fill($tone[0], $tone[1], $tone[2], $x, 694, 130, 70);
        $page .= thanh_lan_pdf_fill($tone[3], $tone[4], $tone[5], $x, 758, 130, 6);
        $page .= "0.45 0.52 0.60 rg\n";
        $page .= thanh_lan_pdf_t($card[0], 8, $x + 8, 736, $map);
        $page .= sprintf("%.3f %.3f %.3f rg\n", $tone[3], $tone[4], $tone[5]);
        $page .= thanh_lan_pdf_t(thanh_lan_pdf_clip($card[1], 12, 114, $map), 12, $x + 8, 712, $map);
    }
    $page .= "0.157 0.220 0.282 rg\n";
    $chart_title = count($data['days']) > 31 ? 'Doanh thu theo tuần' : 'Doanh thu theo ngày';
    $page .= thanh_lan_pdf_t($chart_title, 12, 28, 674, $map);
    $max_bar = 0.0;
    foreach ($buckets as $bucket) {
        if ($bucket['amount'] > $max_bar) {
            $max_bar = $bucket['amount'];
        }
    }
    $chart_x = 28;
    $chart_y = 520;
    $chart_w = 540;
    $chart_h = 130;
    $count = max(1, count($buckets));
    $gap = $count > 20 ? 2 : 4;
    $bar_w = max(2, ($chart_w - $gap * ($count - 1)) / $count);
    $page .= thanh_lan_pdf_fill(0.86, 0.90, 0.94, $chart_x, $chart_y, $chart_w, 1.2);
    foreach ($buckets as $index => $bucket) {
        $x = $chart_x + $index * ($bar_w + $gap);
        $height = ($max_bar > 0 && $bucket['amount'] > 0) ? max(4, $bucket['amount'] / $max_bar * $chart_h) : 3;
        $hot = $max_bar > 0 && $bucket['amount'] >= $max_bar;
        if ($bucket['amount'] <= 0) {
            $page .= thanh_lan_pdf_fill(0.835, 0.878, 0.918, $x, $chart_y, $bar_w, 3);
        } elseif ($hot) {
            $page .= thanh_lan_pdf_fill(0.910, 0.298, 0.486, $x, $chart_y, $bar_w, $height);
        } else {
            $page .= thanh_lan_pdf_fill(0.204, 0.659, 0.886, $x, $chart_y, $bar_w, $height);
        }
        if ($count <= 14 || $index === $count - 1 || $index % (int) ceil($count / 8) === 0) {
            $page .= "0.45 0.52 0.60 rg\n";
            $page .= thanh_lan_pdf_t($bucket['label'], 7, $x, $chart_y - 12, $map);
        }
    }
    $story = 'Có ' . $focus['active'] . ' ngày có đơn';
    if ($focus['quiet'] > 0) {
        $story .= ', ' . $focus['quiet'] . ' ngày chưa có đơn';
    }
    $story .= '.';
    if ($focus['peak_key'] !== '') {
        $stamp = DateTimeImmutable::createFromFormat('Y-m-d', $focus['peak_key'], thanh_lan_report_zone());
        $story .= ' Ngày cao nhất ' . ($stamp ? $stamp->format('d/m/Y') : $focus['peak_key']) . ': ' . thanh_lan_report_money($focus['peak']) . '.';
    }
    if ((int) $data['lead_count'] === 0) {
        $story .= ' Chưa có lead tư vấn.';
    }
    $page .= "0.157 0.220 0.282 rg\n";
    $page .= thanh_lan_pdf_t($story, 9, 28, 492, $map);
    $page .= thanh_lan_pdf_t('Bảng doanh thu', 12, 28, 470, $map);
    $page .= thanh_lan_pdf_fill(0.118, 0.533, 0.769, 28, 446, 540, 18);
    $page .= "1 1 1 rg\n";
    $page .= thanh_lan_pdf_t('Ngày', 9, 36, 451, $map);
    $page .= thanh_lan_pdf_t('Doanh thu', 9, 180, 451, $map);
    $page .= thanh_lan_pdf_t('Ghi chú', 9, 360, 451, $map);
    $y = 428;
    $shown = 0;
    foreach ($data['days'] as $day => $amount) {
        if ((float) $amount <= 0 || $shown >= 8) {
            continue;
        }
        $stamp = DateTimeImmutable::createFromFormat('Y-m-d', $day, thanh_lan_report_zone());
        $peak = $day === $focus['peak_key'];
        if ($peak) {
            $page .= thanh_lan_pdf_fill(1, 0.945, 0.961, 28, $y - 4, 540, 16);
            $page .= "0.780 0.180 0.384 rg\n";
        } else {
            $page .= "0.157 0.220 0.282 rg\n";
        }
        $page .= thanh_lan_pdf_t($stamp ? $stamp->format('d/m/Y') : $day, 9, 36, $y, $map);
        $page .= thanh_lan_pdf_t(thanh_lan_report_money($amount), 9, 180, $y, $map);
        $page .= thanh_lan_pdf_t($peak ? 'Cao nhất' : '', 9, 360, $y, $map);
        $y -= 18;
        $shown++;
    }
    if (!$shown) {
        $page .= "0.157 0.220 0.282 rg\n";
        $page .= thanh_lan_pdf_t('Chưa có đơn trong khoảng này.', 9, 36, $y, $map);
        $y -= 18;
    }
    $page .= "0.157 0.220 0.282 rg\n";
    $page .= thanh_lan_pdf_t('Lead trong khoảng này', 12, 28, $y - 8, $map);
    $y -= 28;
    $lead_rows = array_slice($data['lead_rows'], 0, 6);
    if (!$lead_rows) {
        $page .= "0.816 0.541 0.102 rg\n";
        $page .= thanh_lan_pdf_t('Chưa có lead. Đây là phần cần chú ý.', 9, 36, $y, $map);
    } else {
        $page .= thanh_lan_pdf_fill(0.118, 0.533, 0.769, 28, $y - 4, 540, 16);
        $page .= "1 1 1 rg\n";
        $page .= thanh_lan_pdf_t('Thời gian', 8, 36, $y, $map);
        $page .= thanh_lan_pdf_t('Tên', 8, 150, $y, $map);
        $page .= thanh_lan_pdf_t('Điện thoại', 8, 300, $y, $map);
        $page .= thanh_lan_pdf_t('Dịch vụ', 8, 410, $y, $map);
        $y -= 18;
        $page .= "0.157 0.220 0.282 rg\n";
        foreach ($lead_rows as $row) {
            $page .= thanh_lan_pdf_t(thanh_lan_pdf_clip($row[0], 8, 100, $map), 8, 36, $y, $map);
            $page .= thanh_lan_pdf_t(thanh_lan_pdf_clip($row[1], 8, 140, $map), 8, 150, $y, $map);
            $page .= thanh_lan_pdf_t(thanh_lan_pdf_clip($row[2], 8, 100, $map), 8, 300, $y, $map);
            $page .= thanh_lan_pdf_t(thanh_lan_pdf_clip($row[5], 8, 140, $map), 8, 410, $y, $map);
            $y -= 16;
        }
    }
    $page .= "0.45 0.52 0.60 rg\n";
    $page .= thanh_lan_pdf_t('Màu hồng là doanh thu và ngày cao nhất. Đơn hủy không cộng.', 8, 28, 36, $map);
    return array($page);
}
