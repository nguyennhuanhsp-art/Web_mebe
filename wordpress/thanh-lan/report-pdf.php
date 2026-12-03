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
