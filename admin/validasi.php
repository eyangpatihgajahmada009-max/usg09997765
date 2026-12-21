<?php
require dirname(__DIR__) . '/includes/init.php';
need_izin('validasi');
const PER_HAL = 12;
$adm = (int) user()['id'];

if (posted()) {
    try {
        need_izin('validasi', 'ubah');
        $id = (int) post('id'); $aksi = post('aksi'); $cat = post('catatan');
        $o = row('SELECT kode_pesanan FROM pesanan WHERE id_pesanan = ?', [$id]) ?: salah('Pesanan tidak ditemukan.');
        if ($aksi === 'terima') {
            validasi_bayar($id, true, $adm, '') ? flash('Pembayaran diterima. Pesanan masuk ke tahap diproses.') : salah('Pesanan ini sudah divalidasi atau berubah status. Muat ulang halaman.');
            catat('validasi_terima', $o['kode_pesanan']);
        } elseif ($aksi === 'tolak') {
            if (mb_strlen($cat) < 5 || mb_strlen($cat) > 200) salah('Tulis alasan penolakan (5 - 200 karakter) agar pelanggan tahu apa yang perlu diperbaiki.');
            validasi_bayar($id, false, $adm, $cat) ? flash('Bukti pembayaran ditolak. Pelanggan diminta mengunggah ulang.', 'info') : salah('Pesanan ini sudah divalidasi atau berubah status. Muat ulang halaman.');
            catat('validasi_tolak', $o['kode_pesanan'] . ' - ' . $cat);
        }
    } catch (RuntimeException $x) { flash($x->getMessage(), 'err'); }
    go('admin/validasi.php');
}

$tab = get('tab') === 'riwayat' ? 'riwayat' : 'antrian';
$antri = (int) val("SELECT COUNT(*) FROM pesanan WHERE status_pesanan = 'menunggu_validasi'");
$judul = 'Validasi Transaksi'; $menu_aktif = 'validasi';
require __DIR__ . '/_header.php';
?>
<div class="tabs"><a class="tab <?= $tab === 'antrian' ? 'on' : '' ?>" href="<?= url('admin/validasi.php') ?>">Perlu Divalidasi <b><?= $antri ?></b></a><a class="tab <?= $tab === 'riwayat' ? 'on' : '' ?>" href="<?= url('admin/validasi.php?tab=riwayat') ?>">Riwayat Validasi</a></div>
<?php if ($tab === 'antrian'):
    $id = (int) get('id');
    $daftar = rows("SELECT o.id_pesanan, o.kode_pesanan, o.total_harga, o.metode_pembayaran, o.tanggal_pesan, u.nama, u.no_telp, b.bukti_transfer, b.tanggal_bayar
        FROM pesanan o JOIN pengguna u ON u.id_pengguna = o.id_pengguna JOIN pembayaran b ON b.id_pesanan = o.id_pesanan
        WHERE o.status_pesanan = 'menunggu_validasi'" . ($id ? ' AND o.id_pesanan = ?' : '') . ' ORDER BY b.tanggal_bayar, o.id_pesanan', $id ? [$id] : []);
    if ($id && !$daftar) { flash('Pesanan tersebut tidak sedang menunggu validasi.', 'info'); go('admin/pesanan.php?id=' . $id); }
?>
  <?php if (!$daftar): ?><section class="card"><div class="empty"><?= icon('circle-check', 48) ?><h3>Semua pembayaran sudah divalidasi</h3><p>Tidak ada bukti pembayaran yang menunggu. Kerja bagus!</p></div></section>
  <?php else: ?><div class="val-grid">
  <?php foreach ($daftar as $o): ?>
    <article class="card val-card" id="o<?= $o['id_pesanan'] ?>">
      <a class="val-img" href="<?= url('bukti.php?id=' . $o['id_pesanan']) ?>" target="_blank" rel="noopener" title="Buka ukuran penuh"><img src="<?= url('bukti.php?id=' . $o['id_pesanan']) ?>" alt="Bukti pembayaran <?= e($o['kode_pesanan']) ?>" loading="lazy"><span><?= icon('zoom', 16) ?> Perbesar</span></a>
      <div class="val-body">
        <a class="lnk" href="<?= url('admin/pesanan.php?id=' . $o['id_pesanan']) ?>"><b><?= e($o['kode_pesanan']) ?></b></a>
        <div class="val-total"><?= rp($o['total_harga']) ?></div>
        <dl class="kv sm"><dt>Pelanggan</dt><dd><?= e($o['nama']) ?></dd><dt>Metode</dt><dd><?= e(BAYAR[$o['metode_pembayaran']] ?? '') ?></dd><dt>Diunggah</dt><dd><?= tgl($o['tanggal_bayar'] ?: $o['tanggal_pesan'], true) ?></dd></dl>
        <?php if (can('validasi', 'ubah')): ?><div class="val-act">
          <form method="post" data-confirm="Terima pembayaran <?= e($o['kode_pesanan']) ?> sebesar <?= e(rp($o['total_harga'])) ?>? Pastikan dana sudah masuk."><?= csrf() ?><input type="hidden" name="id" value="<?= $o['id_pesanan'] ?>"><input type="hidden" name="aksi" value="terima"><button class="btn btn-p btn-block" type="submit"><?= icon('check', 16) ?> Terima</button></form>
          <button class="btn btn-d btn-block" type="button" data-modal="tolakModal" data-fill='<?= e(json_encode(['id' => (int) $o['id_pesanan'], 'kode' => $o['kode_pesanan']])) ?>'><?= icon('x', 16) ?> Tolak</button></div><?php endif; ?>
      </div></article>
  <?php endforeach; ?></div>
  <?php if (can('validasi', 'ubah')): ?>
  <div class="modal" id="tolakModal" hidden role="dialog" aria-modal="true" aria-labelledby="tolakJudul">
    <form class="modal-box" method="post" data-once><?= csrf() ?><input type="hidden" name="aksi" value="tolak"><input type="hidden" name="id" data-f="id">
      <button type="button" class="x" data-close aria-label="Tutup"><?= icon('x', 20) ?></button><h3 id="tolakJudul">Tolak Bukti Pembayaran</h3>
      <p class="muted">Pesanan <b data-f="kode" data-t></b> akan kembali ke &ldquo;Menunggu Pembayaran&rdquo; dan pelanggan diminta mengunggah ulang bukti.</p>
      <div class="fld"><label for="catatan">Alasan penolakan</label><textarea class="input" id="catatan" name="catatan" rows="3" required minlength="5" maxlength="200" placeholder="Mis. nominal tidak sesuai / foto buram / bukan bukti transfer"></textarea></div>
      <div class="modal-act"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-d" type="submit">Tolak Bukti</button></div>
    </form></div>
  <?php endif; endif; ?>
<?php else:
    $total = (int) val("SELECT COUNT(*) FROM pembayaran WHERE status_validasi IN ('diterima','ditolak') AND metode <> 'cod'");
    $page = min(halaman(), max(1, (int) ceil($total / PER_HAL)));
    $riw = rows("SELECT b.status_validasi, b.catatan_admin, b.tanggal_bayar, o.id_pesanan, o.kode_pesanan, o.total_harga, u.nama, a.nama AS admin
        FROM pembayaran b JOIN pesanan o ON o.id_pesanan = b.id_pesanan JOIN pengguna u ON u.id_pengguna = o.id_pengguna LEFT JOIN pengguna a ON a.id_pengguna = b.id_admin
        WHERE b.status_validasi IN ('diterima','ditolak') AND b.metode <> 'cod' ORDER BY b.tanggal_bayar DESC, b.id_pembayaran DESC LIMIT " . PER_HAL . ' OFFSET ' . (($page - 1) * PER_HAL)); ?>
  <section class="card"><?php if (!$riw): ?><div class="empty"><?= icon('history', 48) ?><h3>Belum ada riwayat validasi</h3></div><?php else: ?>
    <div class="table-wrap"><table class="tbl resp"><thead><tr><th>Kode</th><th>Pelanggan</th><th>Tanggal Bayar</th><th class="r">Total</th><th>Hasil</th><th>Divalidasi oleh</th></tr></thead><tbody>
    <?php foreach ($riw as $r): ?><tr><td data-l="Kode"><a class="lnk" href="<?= url('admin/pesanan.php?id=' . $r['id_pesanan']) ?>"><?= e($r['kode_pesanan']) ?></a></td><td data-l="Pelanggan"><?= e($r['nama']) ?></td><td data-l="Tanggal"><?= tgl($r['tanggal_bayar'], true) ?></td><td class="r" data-l="Total"><?= rp($r['total_harga']) ?></td>
      <td data-l="Hasil"><span class="badge <?= $r['status_validasi'] === 'diterima' ? 's-selesai' : 's-dibatalkan' ?>"><?= $r['status_validasi'] === 'diterima' ? 'Diterima' : 'Ditolak' ?></span><?php if ($r['catatan_admin']): ?><div class="muted"><?= e($r['catatan_admin']) ?></div><?php endif; ?></td><td data-l="Oleh"><?= e($r['admin'] ?: '-') ?></td></tr><?php endforeach; ?></tbody></table></div>
    <?= pager($total, $page, PER_HAL) ?><?php endif; ?></section>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
