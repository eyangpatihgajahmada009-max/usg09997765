<?php
/** Penyaji bukti pembayaran: hanya pemilik pesanan atau admin yang berwenang yang boleh melihat (folder uploads/bukti/ tertutup untuk akses langsung). */
require __DIR__ . '/includes/init.php';
if (!user()) { http_response_code(403); exit; }
$id = (int) get('id');
$o = row('SELECT o.id_pengguna, b.bukti_transfer FROM pesanan o JOIN pembayaran b ON b.id_pesanan = o.id_pesanan WHERE o.id_pesanan = ?', [$id]);
$boleh = $o && (is_admin() ? (can('validasi') || can('pesanan')) : (int) $o['id_pengguna'] === (int) user()['id']);
$f = $boleh ? (string) $o['bukti_transfer'] : '';
$path = ROOT . '/uploads/' . $f;
if (!preg_match('#^bukti/[A-Za-z0-9._-]+$#', $f) || !is_file($path)) { http_response_code(404); exit; }
$mime = class_exists('finfo') ? (new finfo(FILEINFO_MIME_TYPE))->file($path) : 'image/jpeg';
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) { http_response_code(404); exit; }
while (ob_get_level()) ob_end_clean();
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=600');
header('Content-Disposition: inline');
readfile($path);
