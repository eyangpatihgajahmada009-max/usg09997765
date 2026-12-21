<?php
/** Kerangka halaman Masuk/Daftar: panel hijau di kiri, formulir di kanan. Variabel: $judul, $sub, $lebar (opsional) */
require_once __DIR__ . '/ui.php';
$nama_toko = cfg('nama_toko', 'Unusa Souvenir Gallery');
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($judul) ?> | <?= e($nama_toko) ?></title>
<meta name="robots" content="noindex, nofollow">
<?php $tm = tema_aktif(); ?><meta name="theme-color" content="<?= e($tm['warna']) ?>">
<meta name="csrf" content="<?= token() ?>">
<link rel="icon" href="<?= url('assets/img/favicon.svg') ?>" type="image/svg+xml">
<link rel="preload" href="<?= url('assets/fonts/poppins-400.woff') ?>" as="font" type="font/woff" crossorigin>
<link rel="stylesheet" href="<?= asset('css/style.css') ?>">
<script src="<?= asset('js/app.js') ?>" defer></script>
</head>
<body class="auth" data-tema="<?= e($tm['tema']) ?>" data-anim="<?= e($tm['anim']) ?>" data-base="<?= e(BASE) ?>">
<div class="auth-wrap">
  <aside class="auth-side">
    <a class="brand" href="<?= url() ?>"><?= logo('#fff', 46) ?><span><b>USG</b><small><?= e($nama_toko) ?></small></span></a>
    <div class="auth-copy">
      <h2>Souvenir resmi UNUSA, belanja semudah di marketplace.</h2>
      <ul>
        <li><?= icon('circle-check', 18) ?> Lihat semua produk tanpa perlu login</li>
        <li><?= icon('circle-check', 18) ?> Bayar COD, transfer bank, atau e-wallet</li>
        <li><?= icon('circle-check', 18) ?> Dikirim ke alamat atau ambil di galeri</li>
        <li><?= icon('circle-check', 18) ?> Pantau status pesanan secara real-time</li>
      </ul>
    </div>
    <a class="auth-back" href="<?= url() ?>"><?= icon('arrow-left', 16) ?> Kembali ke beranda</a>
  </aside>
  <main class="auth-main" id="isi">
    <div class="auth-card" <?= isset($lebar) ? 'style="max-width:' . (int) $lebar . 'px"' : '' ?>>
      <h1><?= e($judul) ?></h1>
      <?php if (!empty($sub)): ?><p class="sub"><?= e($sub) ?></p><?php endif; ?>
