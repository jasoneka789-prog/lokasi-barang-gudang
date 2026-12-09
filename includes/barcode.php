<?php
// Pembuat gambar barcode (dipegang Lead). Tanpa library tambahan.
// - Code 128 (set B): untuk kode apa pun (huruf, angka, tanda -).
// - EAN-13: dipakai otomatis kalau kode berupa 13 digit dengan check digit yang benar.

const CODE128_PATTERNS = [
    '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
    '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
    '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
    '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
    '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
    '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
    '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
    '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
    '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
    '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
    '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
];

/** Lebar modul (1 = garis/celah tersempit) Code 128 set B, termasuk start, checksum, stop. */
function code128_modules(string $text): array
{
    $codes = [104]; // Start B
    $len = strlen($text);
    for ($i = 0; $i < $len; $i++) {
        $ord = ord($text[$i]);
        if ($ord < 32 || $ord > 126) {
            throw new InvalidArgumentException('Code 128 hanya untuk huruf, angka, dan tanda baca biasa.');
        }
        $codes[] = $ord - 32;
    }
    $sum = $codes[0];
    for ($i = 1, $n = count($codes); $i < $n; $i++) {
        $sum += $codes[$i] * $i;
    }
    $codes[] = $sum % 103;
    $codes[] = 106; // Stop

    $widths = [];
    foreach ($codes as $c) {
        foreach (str_split(CODE128_PATTERNS[$c]) as $w) {
            $widths[] = (int)$w;
        }
    }
    return $widths; // bergantian: garis, celah, garis, ...
}

/** Apakah 13 digit dengan check digit EAN-13 yang benar. */
function is_ean13(string $code): bool
{
    if (!preg_match('/^\d{13}$/', $code)) {
        return false;
    }
    return ean13_check_digit(substr($code, 0, 12)) === (int)$code[12];
}

function ean13_check_digit(string $twelve): int
{
    $sum = 0;
    for ($i = 0; $i < 12; $i++) {
        $sum += (int)$twelve[$i] * ($i % 2 === 0 ? 1 : 3);
    }
    return (10 - $sum % 10) % 10;
}

/** Pola EAN-13 sebagai deretan 0/1 (95 modul). */
function ean13_bits(string $code): string
{
    $L = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];
    $G = ['0100111', '0110011', '0011011', '0100001', '0011101', '0111001', '0000101', '0010001', '0001001', '0010111'];
    $R = ['1110010', '1100110', '1101100', '1000010', '1011100', '1001110', '1010000', '1000100', '1001000', '1110100'];
    $parity = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'];

    $p = $parity[(int)$code[0]];
    $bits = '101';
    for ($i = 1; $i <= 6; $i++) {
        $d = (int)$code[$i];
        $bits .= $p[$i - 1] === 'L' ? $L[$d] : $G[$d];
    }
    $bits .= '01010';
    for ($i = 7; $i <= 12; $i++) {
        $bits .= $R[(int)$code[$i]];
    }
    return $bits . '101';
}

/**
 * SVG barcode siap tempel di HTML. Teks kode dicetak di bawahnya.
 * $height = tinggi garis (px), $module = lebar modul tersempit (px).
 */
function barcode_svg(string $code, int $height = 60, float $module = 2.0): string
{
    $quiet = 10; // ruang kosong kiri-kanan (dalam modul), wajib supaya mudah dibaca scanner
    $bars = []; // [x modul, lebar modul]
    if (is_ean13($code)) {
        $bits = ean13_bits($code);
        $total = strlen($bits);
        for ($i = 0; $i < $total; $i++) {
            if ($bits[$i] === '1') {
                $bars[] = [$i, 1];
            }
        }
    } else {
        $x = 0;
        $bar = true;
        foreach (code128_modules($code) as $w) {
            if ($bar) {
                $bars[] = [$x, $w];
            }
            $x += $w;
            $bar = !$bar;
        }
        $total = $x;
    }
    $width = ($total + 2 * $quiet) * $module;
    $rects = '';
    foreach ($bars as [$bx, $bw]) {
        $rects .= '<rect x="' . (($quiet + $bx) * $module) . '" y="4" width="' . ($bw * $module) . '" height="' . $height . '"/>';
    }
    $h = $height + 24;
    return '<svg class="barcode-svg" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Barcode ' . e($code) . '"'
        . ' width="' . $width . '" height="' . $h . '" viewBox="0 0 ' . $width . ' ' . $h . '">'
        . '<rect width="100%" height="100%" fill="#fff"/>'
        . '<g fill="#000" shape-rendering="crispEdges">' . $rects . '</g>'
        . '<text x="' . ($width / 2) . '" y="' . ($height + 19) . '" text-anchor="middle" font-family="Consolas, monospace" font-size="13" fill="#000">' . e($code) . '</text>'
        . '</svg>';
}

/**
 * Kode barcode baru yang belum dipakai: EAN-13 dengan awalan 200-299
 * (rentang khusus pemakaian internal toko/gudang, tidak bentrok dengan barcode pabrik).
 */
function generate_kode_barang(PDO $pdo): string
{
    $cek = $pdo->prepare('SELECT 1 FROM barang WHERE kode_barcode = ?');
    for ($try = 0; $try < 20; $try++) {
        $twelve = '2' . str_pad((string)random_int(0, 99999999999), 11, '0', STR_PAD_LEFT);
        $kode = $twelve . ean13_check_digit($twelve);
        $cek->execute([$kode]);
        if (!$cek->fetchColumn()) {
            return $kode;
        }
    }
    throw new RuntimeException('Gagal membuat kode unik, coba lagi.');
}
