<?php
/** Kerangka halaman publik & pelanggan (pola marketplace). Variabel opsional dari halaman: $judul, $desk, $aktif, $og, $canonical. */
require_once __DIR__ . '/ui.php';
$cu = user();
$pelanggan = $cu && $cu['role'] === 'pelanggan';
$notif_baru = $cu ? (int) val('SELECT COUNT(*) FROM notifikasi WHERE id_pengguna = ? AND status_baca = 0', [$cu['id']]) : 0;
$mini = $pelanggan ? keranjang((int) $cu['id']) : [];
$wa = preg_replace('/\D/', '', cfg('whatsapp'));
if ($wa !== '' && $wa[0] === '0') $wa = '62' . substr($wa, 1);
$nama_toko = cfg('nama_toko', 'Unusa Souvenir Gallery');
$judul_html = ($judul ?? '') !== '' ? $judul . ' | ' . $nama_toko : $nama_toko . ' - Souvenir Resmi UNUSA';
$desk = $desk ?? 'Belanja souvenir resmi Universitas Nahdlatul Ulama Surabaya: kaos, mug, tumbler, tas, aksesoris, dan hampers wisuda. Bayar COD atau transfer, ambil di galeri atau dikirim.';
$aktif = $aktif ?? '';
$pengumuman = array_values(array_filter(array_map('trim', explode('|', cfg('pengumuman')))));
/* Menu kategori di bawah kotak pencarian: tautan FILTER kategori (?kat=id), bukan pencarian kata kunci (?q=nama).
   Sebelumnya ?q=Tas ikut menampilkan tumbler/gantungan kunci karena deskripsinya memuat "aktivitas"/"kualitas". */
$kategori_nav = rows('SELECT id_kategori, nama_kategori, ikon FROM kategori ORDER BY id_kategori');
$kat_nav = (int) ($kat_nav ?? (HALAMAN_INI === 'index.php' ? (int) get('kat') : 0));
$kanonik = $canonical ?? url_abs(ltrim(substr($_SERVER['REQUEST_URI'] ?? '', strlen(BASE)), '/'));
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($judul_html) ?></title>
<meta name="description" content="<?= e($desk) ?>">
<?php $tm = tema_aktif(); ?><meta name="theme-color" content="<?= e($tm['warna']) ?>">
<meta name="csrf" content="<?= token() ?>">
<?php if (!empty($noindex)): ?><meta name="robots" content="noindex, nofollow">
<?php else: ?><link rel="canonical" href="<?= e($kanonik) ?>">
<?php endif; ?>
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= e($nama_toko) ?>">
<meta property="og:title" content="<?= e($judul_html) ?>">
<meta property="og:description" content="<?= e($desk) ?>">
<meta property="og:image" content="<?= e(url_abs($og ?? 'assets/img/og.png')) ?>">
<link rel="icon" href="<?= url('assets/img/favicon.svg') ?>" type="image/svg+xml">
<link rel="preload" href="<?= url('assets/fonts/poppins-400.woff') ?>" as="font" type="font/woff" crossorigin>
<link rel="preload" href="<?= url('assets/fonts/poppins-700.woff') ?>" as="font" type="font/woff" crossorigin>
<link rel="stylesheet" href="<?= asset('css/style.css') ?>">
<script src="<?= asset('js/app.js') ?>" defer></script>
<?= $head_extra ?? '' ?>
</head>
<body class="publik <?= e($body ?? '') ?>" data-tema="<?= e($tm['tema']) ?>" data-anim="<?= e($tm['anim']) ?>" data-base="<?= e(BASE) ?>" data-login="<?= $cu ? '1' : '0' ?>">
<a class="skip" href="#isi">Lewati ke konten utama</a>
<header class="top">
  <div class="topbar"><div class="wrap">
    <div class="tb-left"><?= icon('bolt', 14) ?><span><?= e(implode('  •  ', $pengumuman)) ?></span></div>
    <nav class="tb-right" aria-label="Menu atas">
      <?php if ($cu): ?>
        <a href="<?= url('notifikasi.php') ?>" class="tb-link"><?= icon('bell', 15) ?> Notifikasi<?php if ($notif_baru): ?><b class="dot"><?= $notif_baru > 9 ? '9+' : $notif_baru ?></b><?php endif; ?></a>
      <?php endif; ?>
      <?php if ($wa): ?><a href="https://wa.me/<?= e($wa) ?>" class="tb-link" target="_blank" rel="noopener"><?= icon('help', 15) ?> Bantuan</a><?php endif; ?>
      <?php if ($cu): ?>
        <div class="dd">
          <button type="button" class="dd-btn" aria-haspopup="true" aria-expanded="false"><img src="<?= e(avatar($cu['foto'])) ?>" alt="" class="av"><span class="nm"><?= e(strtok($cu['nama'], ' ')) ?></span><?= icon('chevron-down', 14) ?></button>
          <div class="dd-menu">
            <?php if ($pelanggan): ?>
              <a href="<?= url('profil.php') ?>"><?= icon('user', 16) ?> Profil Akun</a>
              <a href="<?= url('pesanan.php') ?>"><?= icon('clipboard', 16) ?> Pesanan Saya</a>
              <a href="<?= url('notifikasi.php') ?>"><?= icon('bell', 16) ?> Notifikasi</a>
              <a href="<?= url('masukan.php') ?>"><?= icon('smile', 16) ?> Penilaian Layanan</a>
            <?php else: ?>
              <a href="<?= url('admin/') ?>"><?= icon('home', 16) ?> Ke Dashboard</a>
              <a href="<?= url('admin/profil.php') ?>"><?= icon('user', 16) ?> Profil Saya</a>
            <?php endif; ?>
            <form method="post" action="<?= url('logout.php') ?>" data-confirm="Yakin ingin keluar dari akun Anda?"><?= csrf() ?><button type="submit"><?= icon('logout', 16) ?> Keluar</button></form>
          </div>
        </div>
      <?php else: ?>
        <a href="<?= url('register.php') ?>" class="tb-link b">Daftar</a><span class="sep"></span><a href="<?= url('login.php') ?>" class="tb-link b">Masuk</a>
      <?php endif; ?>
    </nav>
  </div></div>
  <div class="mainbar"><div class="wrap">
    <a class="brand" href="<?= url() ?>" aria-label="<?= e($nama_toko) ?> - Beranda"><?= logo('currentColor', 40) ?><span><b>USG</b><small><?= e($nama_toko) ?></small></span></a>
    <div class="search-box">
      <form class="search" action="<?= url('index.php') ?>#produk" method="get" role="search">
        <span class="search-ic" aria-hidden="true"><?= icon('search', 18) ?></span>
        <input type="search" name="q" value="<?= e(get('q')) ?>" placeholder="Cari kaos, mug, tumbler, hampers wisuda..." maxlength="80" aria-label="Cari produk" autocomplete="off" enterkeyhint="search">
        <button type="submit" aria-label="Cari"><span>Cari</span><?= icon('search', 18) ?></button>
      </form>
    </div>
    <div class="mini">
      <a class="cart-btn" href="<?= url('keranjang.php') ?>" aria-label="Keranjang belanja" <?= $cu ? '' : 'data-need-login' ?>><?= icon('cart', 28) ?><?php if ($mini): ?><b class="dot" id="cartCount"><?= count($mini) ?></b><?php else: ?><b class="dot" id="cartCount" hidden>0</b><?php endif; ?></a>
      <div class="mini-pop">
        <?php if (!$cu): ?>
          <div class="mini-empty"><?= icon('cart', 44) ?><p>Masuk untuk melihat keranjang dan mulai berbelanja.</p><a class="btn btn-p btn-sm" href="<?= url('login.php') ?>">Masuk</a></div>
        <?php elseif (!$pelanggan): ?>
          <div class="mini-empty"><p>Keranjang hanya untuk akun pelanggan.</p></div>
        <?php elseif (!$mini): ?>
          <div class="mini-empty"><?= icon('cart', 44) ?><p>Keranjang masih kosong.</p></div>
        <?php else: ?>
          <h4>Baru Ditambahkan</h4>
          <?php foreach (array_slice($mini, 0, 5) as $m): ?>
            <a class="mini-row" href="<?= url('produk.php?id=' . $m['id_produk']) ?>"><img src="<?= e(img($m['foto'])) ?>" alt="" loading="lazy"><span><?= e($m['nama_produk']) ?><?php if ($m['varian']): ?> <em>(<?= e($m['varian']) ?>)</em><?php endif; ?></span><b><?= rp($m['harga']) ?></b></a>
          <?php endforeach; ?>
          <div class="mini-foot"><small><?= count($mini) ?> produk di keranjang</small><a class="btn btn-p btn-sm" href="<?= url('keranjang.php') ?>">Lihat Keranjang</a></div>
        <?php endif; ?>
      </div>
    </div>
  </div></div>
  <nav class="catbar" aria-label="Kategori produk"><div class="wrap"><div class="catbar-in">
    <a href="<?= url('index.php') ?>#produk" class="<?= $kat_nav === 0 && HALAMAN_INI === 'index.php' && get('q') === '' ? 'on' : '' ?>"><?= icon('grid', 15) ?><span>Semua</span></a>
    <?php foreach ($kategori_nav as $k): ?>
      <a href="<?= e(url('index.php?kat=' . $k['id_kategori'])) ?>#produk" class="<?= $kat_nav === (int) $k['id_kategori'] ? 'on' : '' ?>"<?= $kat_nav === (int) $k['id_kategori'] ? ' aria-current="page"' : '' ?>><?= icon($k['ikon'], 15) ?><span><?= e($k['nama_kategori']) ?></span></a>
    <?php endforeach; ?>
  </div></div></nav>
</header>
<main id="isi">
