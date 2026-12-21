<?php
/** Kerangka panel Admin / Super Admin. Halaman memanggil need_izin() lebih dulu, lalu menyetel $judul dan $menu_aktif. */
require_once dirname(__DIR__) . '/includes/ui.php';
$cu = user();
$nama_toko = cfg('nama_toko', 'Unusa Souvenir Gallery');
$antri_validasi = can('validasi') ? (int) val("SELECT COUNT(*) FROM pesanan WHERE status_pesanan = 'menunggu_validasi'") : 0;
$antri_kirim = can('pesanan') ? (int) val("SELECT COUNT(*) FROM pesanan WHERE status_pesanan = 'diproses'") : 0;
$notif_baru = (int) val('SELECT COUNT(*) FROM notifikasi WHERE id_pengguna = ? AND status_baca = 0', [$cu['id']]);
$grup = ['Utama' => ['dashboard'], 'Transaksi' => ['produk', 'kategori', 'pesanan', 'validasi', 'laporan'], 'Sistem' => ['akun', 'hak_akses', 'pengaturan', 'log']];
$href = ['dashboard' => 'admin/index.php', 'produk' => 'admin/produk.php', 'kategori' => 'admin/kategori.php', 'pesanan' => 'admin/pesanan.php', 'validasi' => 'admin/validasi.php',
         'laporan' => 'admin/laporan.php', 'akun' => 'admin/akun.php', 'hak_akses' => 'admin/hak_akses.php', 'pengaturan' => 'admin/pengaturan.php', 'log' => 'admin/log.php'];
$badge = ['validasi' => $antri_validasi, 'pesanan' => $antri_kirim];
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($judul ?? 'Dashboard') ?> | Panel <?= e($nama_toko) ?></title>
<meta name="robots" content="noindex, nofollow">
<?php $tm = tema_aktif(); ?><meta name="theme-color" content="<?= e($tm['warna']) ?>">
<meta name="csrf" content="<?= token() ?>">
<link rel="icon" href="<?= url('assets/img/favicon.svg') ?>" type="image/svg+xml">
<link rel="preload" href="<?= url('assets/fonts/poppins-400.woff') ?>" as="font" type="font/woff" crossorigin>
<link rel="stylesheet" href="<?= asset('css/style.css') ?>">
<script src="<?= asset('js/app.js') ?>" defer></script>
</head>
<body class="admin" data-tema="<?= e($tm['tema']) ?>" data-anim="<?= e($tm['anim']) ?>" data-base="<?= e(BASE) ?>">
<a class="skip" href="#isi">Lewati ke konten utama</a>
<div class="adm-shell">
  <aside class="adm-side" id="admSide" aria-label="Navigasi admin">
    <a class="brand" href="<?= url('admin/') ?>"><?= logo('#fff', 40) ?><span><b>USG</b><small>Panel <?= $cu['role'] === 'superadmin' ? 'Super Admin' : 'Admin' ?></small></span></a>
    <nav>
      <?php foreach ($grup as $nama => $kodes): $ada = array_filter($kodes, fn($k) => can($k)); if (!$ada) continue; ?>
        <div class="grp"><?= e($nama) ?></div>
        <?php foreach ($ada as $k): ?>
          <a class="<?= ($menu_aktif ?? '') === $k ? 'on' : '' ?>" href="<?= url($href[$k]) ?>"><?= icon(MENU[$k][1], 18) ?><span><?= e(MENU[$k][0]) ?></span><?php if (!empty($badge[$k])): ?><b class="dot"><?= $badge[$k] ?></b><?php endif; ?></a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <a class="adm-store" href="<?= url() ?>" target="_blank" rel="noopener"><?= icon('store', 16) ?> Lihat Toko</a>
  </aside>
  <div class="adm-scrim" data-nav-close></div>
  <div class="adm-main">
    <header class="adm-top">
      <button type="button" class="icon-btn menu-btn" data-nav-toggle aria-label="Buka menu" aria-controls="admSide"><?= icon('menu', 22) ?></button>
      <h1 class="adm-title"><?= e($judul ?? 'Dashboard') ?></h1>
      <div class="adm-right">
        <a class="icon-btn rel" href="<?= url('admin/notifikasi.php') ?>" aria-label="Notifikasi"><?= icon('bell', 20) ?><?php if ($notif_baru): ?><b class="dot"><?= $notif_baru > 9 ? '9+' : $notif_baru ?></b><?php endif; ?></a>
        <div class="dd">
          <button type="button" class="dd-btn" aria-haspopup="true" aria-expanded="false"><img src="<?= e(avatar($cu['foto'])) ?>" alt="" class="av"><span class="nm"><?= e(strtok($cu['nama'], ' ')) ?><small><?= $cu['role'] === 'superadmin' ? 'Super Admin' : 'Admin' ?></small></span><?= icon('chevron-down', 14) ?></button>
          <div class="dd-menu">
            <a href="<?= url('admin/profil.php') ?>"><?= icon('user', 16) ?> Profil Saya</a>
            <a href="<?= url() ?>" target="_blank" rel="noopener"><?= icon('store', 16) ?> Lihat Toko</a>
            <form method="post" action="<?= url('logout.php') ?>" data-confirm="Yakin ingin keluar dari panel?"><?= csrf() ?><button type="submit"><?= icon('logout', 16) ?> Keluar</button></form>
          </div>
        </div>
      </div>
    </header>
    <main id="isi" class="adm-content">
