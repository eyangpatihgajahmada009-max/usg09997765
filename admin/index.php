<?php
require dirname(__DIR__) . '/includes/init.php';
need_izin('dashboard');
$valid = marks(STATUS_PENDAPATAN);
$bln = date('Y-m-01 00:00:00'); $hari = date('Y-m-d 00:00:00');
$stat = [
    'pesanan' => (int) val('SELECT COUNT(*) FROM pesanan'),
    'hari_ini' => (int) val('SELECT COUNT(*) FROM pesanan WHERE tanggal_pesan >= ?', [$hari]),
    'pendapatan' => (int) val("SELECT COALESCE(SUM(total_harga), 0) FROM pesanan WHERE status_pesanan IN ($valid)", STATUS_PENDAPATAN),
    'bulan_ini' => (int) val("SELECT COALESCE(SUM(total_harga), 0) FROM pesanan WHERE status_pesanan IN ($valid) AND tanggal_pesan >= ?", [...STATUS_PENDAPATAN, $bln]),
    'validasi' => (int) val("SELECT COUNT(*) FROM pesanan WHERE status_pesanan = 'menunggu_validasi'"),
    'produk' => (int) val("SELECT COUNT(*) FROM produk WHERE status = 'aktif'"),
    'menipis' => (int) val("SELECT COUNT(*) FROM produk WHERE status = 'aktif' AND stok <= 5"),
    'kirim' => (int) val("SELECT COUNT(*) FROM pesanan WHERE status_pesanan = 'diproses'"),
    'belum_bayar' => (int) val("SELECT COUNT(*) FROM pesanan WHERE status_pesanan = 'belum_bayar'"),
];
$mulai = date('Y-m-d', strtotime('-6 days'));
$per_hari = array_column(rows('SELECT substr(tanggal_pesan, 1, 10) AS d, COUNT(*) AS n FROM pesanan WHERE tanggal_pesan >= ? AND status_pesanan <> \'dibatalkan\' GROUP BY substr(tanggal_pesan, 1, 10)', [$mulai . ' 00:00:00']), 'n', 'd');
$hari_id = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
$label = $nilai = [];
for ($i = 6; $i >= 0; $i--) { $t = strtotime("-$i days"); $label[] = $hari_id[(int) date('w', $t)] . ' ' . date('j', $t); $nilai[] = (int) ($per_hari[date('Y-m-d', $t)] ?? 0); }
$terbaru = can('pesanan') ? rows('SELECT o.id_pesanan, o.kode_pesanan, o.tanggal_pesan, o.total_harga, o.status_pesanan, u.nama FROM pesanan o JOIN pengguna u ON u.id_pengguna = o.id_pengguna ORDER BY o.tanggal_pesan DESC, o.id_pesanan DESC LIMIT 8') : [];
$menipis = can('produk') ? rows("SELECT id_produk, nama_produk, stok, foto FROM produk WHERE status = 'aktif' AND stok <= 5 ORDER BY stok, nama_produk LIMIT 5") : [];
$laris = can('produk') ? rows("SELECT id_produk, nama_produk, terjual, foto FROM produk ORDER BY terjual DESC LIMIT 5") : [];

$judul = 'Dashboard'; $menu_aktif = 'dashboard';
require __DIR__ . '/_header.php';
?>
<p class="welcome">Halo, <b><?= e(strtok($cu['nama'], ' ')) ?></b>! Berikut ringkasan operasional <?= e($nama_toko) ?> hari ini, <?= tgl(date('Y-m-d')) ?>.</p>
<div class="stats">
  <div class="stat s-blue"><span class="si"><?= icon('clipboard', 24) ?></span><div><small>Total Pesanan</small><b><?= number_format($stat['pesanan'], 0, ',', '.') ?></b><em><?= $stat['hari_ini'] ?> pesanan hari ini</em></div></div>
  <div class="stat s-green"><span class="si"><?= icon('wallet', 24) ?></span><div><small>Pendapatan</small><b><?= rp($stat['pendapatan']) ?></b><em><?= rp($stat['bulan_ini']) ?> bulan ini</em></div></div>
  <a class="stat s-yellow" href="<?= url('admin/validasi.php') ?>"><span class="si"><?= icon('circle-check', 24) ?></span><div><small>Menunggu Validasi</small><b><?= $stat['validasi'] ?></b><em>bukti pembayaran</em></div></a>
  <a class="stat s-teal" href="<?= url('admin/produk.php') ?>"><span class="si"><?= icon('box', 24) ?></span><div><small>Produk Aktif</small><b><?= $stat['produk'] ?></b><em><?= $stat['menipis'] ?> stok menipis</em></div></a>
</div>
<div class="dash-grid">
  <section class="card"><div class="card-h"><h2>Pesanan 7 Hari Terakhir</h2></div><?= chart_bar($label, $nilai, fn($v) => $v . ' pesanan', 'Grafik pesanan tujuh hari terakhir') ?></section>
  <section class="card"><div class="card-h"><h2>Perlu Tindakan</h2></div>
    <ul class="todo">
      <li><span class="t-y"><?= icon('circle-check', 18) ?></span><a href="<?= url('admin/validasi.php') ?>">Bukti pembayaran menunggu validasi</a><b><?= $stat['validasi'] ?></b></li>
      <li><span class="t-b"><?= icon('truck', 18) ?></span><a href="<?= url('admin/pesanan.php?status=diproses') ?>">Pesanan siap dikirim / disiapkan</a><b><?= $stat['kirim'] ?></b></li>
      <li><span class="t-g"><?= icon('clock', 18) ?></span><a href="<?= url('admin/pesanan.php?status=belum_bayar') ?>">Menunggu pembayaran pelanggan</a><b><?= $stat['belum_bayar'] ?></b></li>
      <li><span class="t-r"><?= icon('alert', 18) ?></span><a href="<?= url('admin/produk.php?stok=rendah') ?>">Produk stok menipis (&le; 5)</a><b><?= $stat['menipis'] ?></b></li>
    </ul>
  </section>
</div>
<?php if ($terbaru): ?>
<section class="card"><div class="card-h"><h2>Pesanan Terbaru</h2><a class="lnk" href="<?= url('admin/pesanan.php') ?>">Lihat semua <?= icon('chevron', 14) ?></a></div>
  <div class="table-wrap"><table class="tbl"><thead><tr><th>Kode</th><th>Pelanggan</th><th>Tanggal</th><th class="r">Total</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($terbaru as $o): ?><tr><td><a class="lnk" href="<?= url('admin/pesanan.php?id=' . $o['id_pesanan']) ?>"><?= e($o['kode_pesanan']) ?></a></td><td><?= e($o['nama']) ?></td><td><?= tgl($o['tanggal_pesan'], true) ?></td><td class="r"><?= rp($o['total_harga']) ?></td><td><?= badge($o['status_pesanan']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif; ?>
<?php if ($menipis || $laris): ?>
<div class="grid2">
  <section class="card"><div class="card-h"><h2>Stok Menipis</h2></div>
    <?php foreach ($menipis as $p): ?><a class="mini-prod" href="<?= url('admin/produk.php?q=' . urlencode($p['nama_produk'])) ?>"><img src="<?= e(img($p['foto'])) ?>" alt=""><span><?= e($p['nama_produk']) ?></span><b class="<?= $p['stok'] < 1 ? 'neg' : 'warn' ?>"><?= $p['stok'] < 1 ? 'Habis' : 'Sisa ' . $p['stok'] ?></b></a><?php endforeach; ?>
    <?php if (!$menipis): ?><p class="muted pad">Semua produk aktif memiliki stok yang cukup.</p><?php endif; ?></section>
  <section class="card"><div class="card-h"><h2>Produk Terlaris</h2></div>
    <?php foreach ($laris as $p): ?><a class="mini-prod" href="<?= url('admin/produk.php?q=' . urlencode($p['nama_produk'])) ?>"><img src="<?= e(img($p['foto'])) ?>" alt=""><span><?= e($p['nama_produk']) ?></span><b><?= number_format($p['terjual'], 0, ',', '.') ?> terjual</b></a><?php endforeach; ?></section>
</div>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
