<?php
/** Komponen UI bersama: kerangka modal konfirmasi + notifikasi (toast). Dipakai layout publik & admin. */
function ui_dasar(): void
{
    $f = flash();
    echo '<div class="toasts" aria-live="polite">';
    foreach ($f as [$t, $m]) echo '<div class="toast ' . e($t) . '" role="status">' . icon($t === 'ok' ? 'circle-check' : ($t === 'err' ? 'alert' : 'info'), 18) . '<span>' . e($m) . '</span></div>';
    echo '</div>
<div class="modal" id="confirmModal" hidden role="dialog" aria-modal="true" aria-labelledby="cfTitle"><div class="modal-box sm">
  <div class="cf-ic">' . icon('help', 30) . '</div><h3 id="cfTitle">Konfirmasi</h3><p id="cfMsg"></p>
  <div class="modal-act"><button type="button" class="btn" data-close>Batal</button><button type="button" class="btn btn-p" id="cfOk">Ya, lanjutkan</button></div>
</div></div>';
}
function field_error(?string $m): string { return $m ? '<div class="alert err">' . icon('alert', 18) . '<span>' . e($m) . '</span></div>' : ''; }

/** Kartu produk (grid katalog): foto, nama, harga, rating, terjual. $p wajib berisi id_produk, nama_produk, harga, stok, foto, terjual, r, n */
function kartu_produk(array $p): string
{
    $habis = (int) $p['stok'] <= 0;
    $tag = $habis ? '<span class="tag tag-habis">Stok Habis</span>' : ((int) $p['stok'] <= 5 ? '<span class="tag tag-sisa">Sisa ' . (int) $p['stok'] . '</span>' : '');
    return '<a class="pcard' . ($habis ? ' habis' : '') . '" href="' . e(url('produk.php?id=' . $p['id_produk'])) . '">'
        . '<div class="pimg"><img src="' . e(img($p['foto'])) . '" alt="' . e($p['nama_produk']) . '" loading="lazy" width="300" height="300">' . $tag
        . ($p['terjual'] >= 300 && !$habis ? '<span class="tag tag-laris">' . icon('bolt', 11, 'on') . ' Terlaris</span>' : '') . '</div>'
        . '<div class="pbody">' . (!empty($p['nama_kategori']) ? '<span class="pcat">' . e($p['nama_kategori']) . '</span>' : '') . '<h3>' . e($p['nama_produk']) . '</h3><div class="pprice">' . rp($p['harga']) . '</div>'
        . '<div class="pmeta">' . ($p['n'] ? '<span class="rt">' . icon('star', 12, 'star on') . number_format((float) $p['r'], 1) . '</span>' : '<span class="rt none">Baru</span>')
        . '<span>' . short_num((int) $p['terjual']) . ' terjual</span></div></div></a>';
}
const SQL_PRODUK = "SELECT p.*, k.nama_kategori, COALESCE(r.r, 0) AS r, COALESCE(r.n, 0) AS n FROM produk p JOIN kategori k ON k.id_kategori = p.id_kategori
    LEFT JOIN (SELECT id_produk, AVG(rating) AS r, COUNT(*) AS n FROM penilaian_produk GROUP BY id_produk) r ON r.id_produk = p.id_produk";

function samar_nama(string $n): string      // "Ahmad Fauzi" -> "A*****i" (privasi pengulas)
{
    $n = preg_replace('/\s+/', '', $n);
    return mb_strlen($n) <= 2 ? $n : mb_substr($n, 0, 1) . str_repeat('*', min(6, mb_strlen($n) - 2)) . mb_substr($n, -1);
}
/** Tampilkan halaman galat bergaya situs, lalu berhenti. */
function tampil_error(int $kode, string $judul, string $pesan): never
{
    while (ob_get_level()) ob_end_clean();
    ob_start();
    http_response_code($kode);
    $noindex = true; $body = 'err'; $GLOBALS['judul'] = $judul;
    require __DIR__ . '/header.php';
    echo '<section class="wrap err-page"><div class="err-code">' . $kode . '</div><h1>' . e($judul) . '</h1><p>' . e($pesan) . '</p>'
        . '<div class="err-act"><a class="btn btn-p btn-lg" href="' . url() . '">Ke Beranda</a><a class="btn btn-lg" href="' . url() . '" data-back>Kembali</a></div></section>';
    require __DIR__ . '/footer.php';
    exit;
}

/** Diagram batang SVG sebaris. $label[] teks sumbu-x, $val[] nilai, $fmt(nilai) -> teks tooltip. Dua ukuran: lebar (c-lg) dan ponsel (c-sm), dipilih lewat CSS agar teks sumbu tetap terbaca. */
function chart_bar(array $label, array $val, callable $fmt, string $ringkas = 'Grafik', int $lebar = 640): string
{
    return chart_svg($label, $val, $fmt, $ringkas, $lebar, 230, 'c-lg') . chart_svg($label, $val, $fmt, $ringkas, 330, 220, 'c-sm');
}
function chart_svg(array $label, array $val, callable $fmt, string $ringkas, int $w, int $h, string $kelas): string
{
    [$l, $r, $t, $b] = [46, 10, 14, 32];
    $max = max(1, ...array_map('floatval', $val ?: [1]));
    $step = 1; foreach ([1, 2, 5] as $m) for ($k = 0; $k < 12; $k++) { $s = $m * 10 ** $k; if ($s * 4 >= $max) { $step = $s; break 2; } }
    $top = $step * 4; $ph = $h - $t - $b; $n = max(1, count($val)); $bw = ($w - $l - $r) / $n;
    $o = '<svg class="chart ' . $kelas . '" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . e($ringkas) . '">';
    for ($i = 0; $i <= 4; $i++) {
        $y = $t + $ph - $ph * $i / 4;
        $o .= '<line class="grid" x1="' . $l . '" x2="' . ($w - $r) . '" y1="' . $y . '" y2="' . $y . '"/><text class="ax" x="' . ($l - 6) . '" y="' . ($y + 4) . '" text-anchor="end">' . ($step * $i >= 1000000 ? round($step * $i / 1000000, 1) . 'jt' : ($step * $i >= 1000 ? round($step * $i / 1000) . 'rb' : $step * $i)) . '</text>';
    }
    $tiap = (int) max(1, ceil($n / max(1, floor(($w - $l - $r) / 44))));          // jarangkan label sumbu-x bila banyak batang
    foreach ($val as $i => $v) {
        $bh = $ph * min(1, $v / $top); $lb = min($bw * .6, 56); $x = $l + $i * $bw + ($bw - $lb) / 2;     // lebar batang dibatasi agar tetap proporsional saat datanya sedikit
        $o .= '<g><title>' . e($label[$i] . ': ' . $fmt($v)) . '</title><rect class="bar" x="' . round($x, 1) . '" y="' . round($t + $ph - $bh, 1) . '" width="' . round($lb, 1) . '" height="' . round($bh, 1) . '" rx="' . ($bh > 8 ? 6 : 2) . '"/>'
            . ($i % $tiap === 0 ? '<text class="ax" x="' . round($x + $lb / 2, 1) . '" y="' . ($h - 10) . '" text-anchor="middle">' . e($label[$i]) . '</text>' : '') . '</g>';
    }
    return $o . '</svg>';
}
