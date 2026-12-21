<?php
/** robots.txt dinamis (dipetakan oleh .htaccess) agar alamat Sitemap otomatis sesuai domain. */
define('TANPA_SESI', true);
require __DIR__ . '/includes/init.php';
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: public, max-age=3600');
echo "User-agent: *\n";
foreach (['admin/', 'keranjang.php', 'checkout.php', 'pesanan', 'invoice.php', 'profil.php', 'notifikasi.php', 'masukan.php', 'login.php', 'register.php', 'bukti.php'] as $p) echo 'Disallow: ' . BASE . $p . "\n";
echo "\nSitemap: " . url_abs('sitemap.php') . "\n";
