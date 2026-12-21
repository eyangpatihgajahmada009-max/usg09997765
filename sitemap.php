<?php
/** Sitemap XML: beranda, kategori, dan produk aktif. */
define('TANPA_SESI', true);
require __DIR__ . '/includes/init.php';
header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');
$u = fn(string $p, ?string $tgl = null) => '<url><loc>' . e(url_abs($p)) . '</loc>' . ($tgl ? '<lastmod>' . date('Y-m-d', strtotime($tgl)) . '</lastmod>' : '') . '</url>';
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n" . $u('') . "\n";
foreach (rows('SELECT id_kategori FROM kategori ORDER BY id_kategori') as $k) echo $u('index.php?kat=' . $k['id_kategori']) . "\n";
foreach (rows("SELECT id_produk, created_at FROM produk WHERE status = 'aktif' ORDER BY id_produk") as $p) echo $u('produk.php?id=' . $p['id_produk'], $p['created_at']) . "\n";
echo '</urlset>';
