<?php
require __DIR__ . '/includes/init.php';
need_login();
$id = (int) get('id');
$o = is_admin() ? (can('pesanan') ? row('SELECT * FROM pesanan WHERE id_pesanan = ?', [$id]) : null) : pesanan_milik($id, (int) user()['id']);
if (!$o) tampil_error(404, 'Invoice Tidak Ditemukan', 'Pesanan tidak ada atau Anda tidak berhak melihatnya.');
$pel = row('SELECT nama, email, no_telp FROM pengguna WHERE id_pengguna = ?', [$o['id_pengguna']]);
$byr = row('SELECT * FROM pembayaran WHERE id_pesanan = ?', [$id]) ?? [];
$item = item_pesanan($id);
$lunas = ($byr['status_validasi'] ?? '') === 'diterima';
$sub = array_sum(array_column($item, 'subtotal'));
?><!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Invoice <?= e($o['kode_pesanan']) ?></title><link rel="icon" href="<?= url('assets/img/favicon.svg') ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= asset('css/style.css') ?>"><script src="<?= asset('js/app.js') ?>" defer></script></head>
<body class="invoice-page" data-base="<?= e(BASE) ?>">
<div class="inv-tools no-print"><a class="btn" href="<?= url("pesanan.php") ?>" data-back><?= icon('arrow-left', 16) ?> Kembali</a><button class="btn btn-p" data-print><?= icon('printer', 16) ?> Cetak / Simpan PDF</button></div>
<div class="inv">
  <header><div class="brand dark"><?= logo('#0E7A40', 46) ?><span><b>USG</b><small><?= e(cfg('nama_toko')) ?></small></span></div>
    <div class="r"><h1>INVOICE</h1><b><?= e($o['kode_pesanan']) ?></b><small>Tanggal: <?= tgl($o['tanggal_pesan'], true) ?></small><span class="stamp <?= $lunas ? 'ok' : '' ?>"><?= $lunas ? 'LUNAS' : ($o['status_pesanan'] === 'dibatalkan' ? 'DIBATALKAN' : (($byr['status_validasi'] ?? '') === 'cod' ? 'BAYAR DI TEMPAT' : 'BELUM LUNAS')) ?></span></div></header>
  <div class="inv-info">
    <div><small>Diterbitkan oleh</small><b><?= e(cfg('nama_toko')) ?></b><span><?= e(cfg('alamat_toko')) ?></span><span><?= e(cfg('jam_buka')) ?></span></div>
    <div><small>Ditagihkan kepada</small><b><?= e($pel['nama']) ?></b><span><?= e($pel['email']) ?></span><span><?= e($pel['no_telp']) ?></span></div>
    <div><small><?= $o['metode_pengambilan'] === 'ambil' ? 'Pengambilan' : 'Dikirim ke' ?></small><span><?= e($o['metode_pengambilan'] === 'ambil' ? 'Ambil di galeri USG' : $o['alamat_pengiriman'] . (!empty($o['wilayah_kirim']) ? ' (Kec. ' . $o['wilayah_kirim'] . ')' : '')) ?></span><small>Pembayaran</small><span><?= e(BAYAR[$o['metode_pembayaran']]) ?></span></div>
  </div>
  <table class="inv-t"><thead><tr><th>No</th><th>Produk</th><th class="r">Harga</th><th class="r">Jml</th><th class="r">Subtotal</th></tr></thead><tbody>
    <?php foreach ($item as $i => $d): ?><tr><td><?= $i + 1 ?></td><td><?= e($d['nama_produk']) ?><?= $d['nama_varian'] ? ' <em>(' . e($d['nama_varian']) . ')</em>' : '' ?></td><td class="r"><?= rp($d['harga']) ?></td><td class="r"><?= (int) $d['jumlah'] ?></td><td class="r"><?= rp($d['subtotal']) ?></td></tr><?php endforeach; ?>
  </tbody><tfoot><tr><td colspan="4" class="r">Subtotal</td><td class="r"><?= rp($sub) ?></td></tr><tr><td colspan="4" class="r">Ongkos kirim</td><td class="r"><?= $o['ongkir'] ? rp($o['ongkir']) : 'Gratis' ?></td></tr>
    <tr class="g"><td colspan="4" class="r">TOTAL</td><td class="r"><?= rp($o['total_harga']) ?></td></tr></tfoot></table>
  <p class="inv-note">Status pesanan: <b><?= e(STATUS[$o['status_pesanan']]) ?></b>. Terima kasih telah berbelanja di <?= e(cfg('nama_toko')) ?>.</p>
</div>
</body></html>
