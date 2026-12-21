<?php
require __DIR__ . '/includes/init.php';
require __DIR__ . '/includes/order_actions.php';
need_login('pelanggan');
$uid = (int) user()['id'];

const TAB = ['semua' => ['Semua', null], 'belum_bayar' => ['Menunggu Pembayaran', ['belum_bayar']], 'menunggu_validasi' => ['Menunggu Validasi', ['menunggu_validasi']],
             'diproses' => ['Diproses', ['diproses']], 'kirim' => ['Dikirim / Siap Diambil', ['dikirim', 'siap_diambil']], 'selesai' => ['Selesai', ['selesai']], 'dibatalkan' => ['Dibatalkan', ['dibatalkan']]];
$tab = array_key_exists(get('tab'), TAB) ? get('tab') : 'semua';
$cari = mb_substr(get('q'), 0, 60);

$hitung = array_column(rows('SELECT status_pesanan AS s, COUNT(*) AS n FROM pesanan WHERE id_pengguna = ? GROUP BY status_pesanan', [$uid]), 'n', 's');
$w = ['o.id_pengguna = ?']; $par = [$uid];
if (TAB[$tab][1]) { $w[] = 'o.status_pesanan IN (' . marks(TAB[$tab][1]) . ')'; array_push($par, ...TAB[$tab][1]); }
if ($cari !== '') { $w[] = "(o.kode_pesanan LIKE ? ESCAPE '!' OR EXISTS (SELECT 1 FROM detail_pesanan d WHERE d.id_pesanan = o.id_pesanan AND d.nama_produk LIKE ? ESCAPE '!'))"; array_push($par, like($cari), like($cari)); }
$where = implode(' AND ', $w); $per = 8;
$total = (int) val("SELECT COUNT(*) FROM pesanan o WHERE $where", $par);
$page = min(halaman(), max(1, (int) ceil($total / $per)));
$daftar = rows("SELECT o.* FROM pesanan o WHERE $where ORDER BY o.tanggal_pesan DESC, o.id_pesanan DESC LIMIT $per OFFSET " . (($page - 1) * $per), $par);

$item = $belum = $layanan = [];
if ($daftar) {
    $ids = array_column($daftar, 'id_pesanan');
    foreach (rows('SELECT d.*, p.foto FROM detail_pesanan d JOIN produk p ON p.id_produk = d.id_produk WHERE d.id_pesanan IN (' . marks($ids) . ') ORDER BY d.id_detail', $ids) as $d) $item[$d['id_pesanan']][] = $d;
    $belum = array_column(rows('SELECT d.id_pesanan AS i, COUNT(*) AS n FROM detail_pesanan d LEFT JOIN penilaian_produk r ON r.id_pesanan = d.id_pesanan AND r.id_produk = d.id_produk
                                WHERE d.id_pesanan IN (' . marks($ids) . ') AND r.id_penilaian IS NULL GROUP BY d.id_pesanan', $ids), 'n', 'i');
    $layanan = array_column(rows('SELECT id_pesanan FROM penilaian_layanan WHERE id_pesanan IN (' . marks($ids) . ')', $ids), 'id_pesanan');
}
$judul = 'Pesanan Saya'; $akun_aktif = 'pesanan'; $aktif = 'pesanan'; $noindex = true;
require __DIR__ . '/includes/header.php';
?>
<div class="wrap akun">
  <?php require __DIR__ . '/includes/side_akun.php'; ?>
  <div class="akun-main">
    <h1 class="sr">Pesanan Saya</h1>
    <div class="tabs box" role="tablist">
      <?php foreach (TAB as $k => [$nama, $st]): $n = $st === null ? array_sum($hitung) : array_sum(array_intersect_key($hitung, array_flip($st))); ?>
        <a class="tab <?= $tab === $k ? 'on' : '' ?>" href="<?= e(url('pesanan.php?tab=' . $k)) ?>" role="tab"><?= e($nama) ?><?php if ($n): ?><b><?= $n ?></b><?php endif; ?></a>
      <?php endforeach; ?>
    </div>
    <form class="box searchbar" method="get"><input type="hidden" name="tab" value="<?= e($tab) ?>"><?= icon('search', 18) ?><input class="input" name="q" value="<?= e($cari) ?>" placeholder="Cari berdasarkan kode pesanan atau nama produk" maxlength="60"><button class="btn btn-p btn-sm">Cari</button></form>

    <?php foreach ($daftar as $o): ?>
      <article class="box ord">
        <header class="ord-h"><span class="shop"><?= icon('store', 16) ?> <b><?= e(cfg('nama_toko')) ?></b></span><a class="code" href="<?= url('pesanan_detail.php?id=' . $o['id_pesanan']) ?>"><?= e($o['kode_pesanan']) ?></a><span class="sp"></span><?= badge($o['status_pesanan']) ?><?php if ($o['status_refund']): ?> <span class="badge <?= $o['status_refund'] === 'selesai' ? 's-refund-ok' : 's-refund' ?>"><?= $o['status_refund'] === 'selesai' ? 'Dana dikembalikan' : 'Refund diproses' ?></span><?php endif; ?></header>
        <?php foreach ($item[$o['id_pesanan']] ?? [] as $d): ?>
          <a class="ord-i" href="<?= url('pesanan_detail.php?id=' . $o['id_pesanan']) ?>"><img src="<?= e(img($d['foto'])) ?>" alt="" loading="lazy"><span><b><?= e($d['nama_produk']) ?></b><?php if ($d['nama_varian']): ?><em>Varian: <?= e($d['nama_varian']) ?></em><?php endif; ?><small>x<?= (int) $d['jumlah'] ?></small></span><span class="pr"><?= rp($d['harga']) ?></span></a>
        <?php endforeach; ?>
        <footer class="ord-f">
          <div class="meta"><span><?= icon('clock', 14) ?> <?= tgl($o['tanggal_pesan'], true) ?></span><span><?= e(BAYAR[$o['metode_pembayaran']]) ?> &bull; <?= e(AMBIL[$o['metode_pengambilan']]) ?></span>
            <?php if ($o['status_pesanan'] === 'belum_bayar' && $o['batas_bayar']): ?><span class="warn">Bayar sebelum <?= tgl($o['batas_bayar'], true) ?></span><?php endif; ?></div>
          <div class="tot">Total Pesanan: <strong><?= rp($o['total_harga']) ?></strong></div>
          <div class="acts"><?= aksi_pesanan($o, (int) ($belum[$o['id_pesanan']] ?? 0), in_array($o['id_pesanan'], $layanan)) ?></div>
        </footer>
      </article>
    <?php endforeach; ?>
    <?php if (!$daftar): ?><div class="box"><div class="empty"><?= icon('clipboard', 56) ?><h3>Belum ada pesanan</h3><p><?= $cari !== '' || $tab !== 'semua' ? 'Tidak ada pesanan yang cocok dengan filter ini.' : 'Pesanan Anda akan tampil di sini setelah checkout.' ?></p><a class="btn btn-p" href="<?= url() ?>">Mulai Belanja</a></div></div><?php endif; ?>
    <?= pager($total, $page, $per) ?>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
