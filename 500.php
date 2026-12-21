<?php
// Halaman galat server. Sengaja berdiri sendiri (tanpa database) agar tetap tampil walau koneksi database bermasalah.
if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=utf-8'); }
$b = defined('BASE') ? BASE : '/';
?><!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Terjadi Gangguan | Unusa Souvenir Gallery</title><link rel="stylesheet" href="<?= htmlspecialchars($b) ?>assets/css/style.css"></head>
<body class="err"><main class="wrap err-page"><div class="err-code">500</div><h1>Terjadi Gangguan pada Sistem</h1>
<p>Maaf, ada kendala di sisi kami. Tim sudah dicatat untuk memeriksanya. Silakan coba lagi beberapa saat lagi.</p>
<div class="err-act"><a class="btn btn-p btn-lg" href="<?= htmlspecialchars($b) ?>">Ke Beranda</a></div></main></body></html>
