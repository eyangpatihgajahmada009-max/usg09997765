<?php
require dirname(__DIR__) . '/includes/init.php';
need_izin('pesanan');
const PER_HAL = 15;
const STATUS_BAYAR = ['menunggu' => 'Menunggu validasi', 'diterima' => 'Diterima', 'ditolak' => 'Ditolak', 'cod' => 'Bayar di tempat (COD)'];
$adm = (int) user()['id'];

function tgl_valid(string $s): string { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && strtotime($s) ? $s : ''; }
function wa_link(?string $t): string
{
    $d = preg_replace('/\D/', '', (string) $t);
    if ($d === '') return '';
    return 'https://wa.me/' . (str_starts_with($d, '0') ? '62' . substr($d, 1) : $d);
}

/* ---------- aksi pada satu pesanan ---------- */
if (posted()) {
    $id = (int) post('id'); $aksi = post('aksi');
    try {
        need_izin('pesanan', 'ubah');
        $o = row('SELECT kode_pesanan FROM pesanan WHERE id_pesanan = ?', [$id]) ?: salah('Pesanan tidak ditemukan.');
        if ($aksi === 'kirim') {
            kirim_pesanan($id, $adm) ? flash('Status pesanan diperbarui.') : salah('Pesanan tidak dapat diproses pada status saat ini. Muat ulang halaman.');
            catat('pesanan_kirim', $o['kode_pesanan']);
        } elseif ($aksi === 'selesai') {
            selesaikan($id, $adm) ? flash('Pesanan ditandai selesai.') : salah('Pesanan belum dapat diselesaikan pada status saat ini.');
            catat('pesanan_selesai', $o['kode_pesanan']);
        } elseif ($aksi === 'batal') {
            $alasan = post('alasan');
            if (mb_strlen($alasan) < 5 || mb_strlen($alasan) > 200) salah('Tulis alasan pembatalan (5 - 200 karakter).');
            batalkan($id, "Dibatalkan oleh admin: $alasan", $adm) ? flash('Pesanan dibatalkan dan stok dikembalikan.', 'info') : salah('Pesanan tidak dapat dibatalkan pada status saat ini.');
            catat('pesanan_batal', $o['kode_pesanan'] . ' - ' . $alasan);
        }
    } catch (RuntimeException $x) { flash($x->getMessage(), 'err'); }
    back();
}

/* ---------- detail ---------- */
if (get('id') !== '') {
    $id = (int) get('id');
    $o = row('SELECT o.*, u.nama, u.email, u.no_telp, u.jenis_pelanggan FROM pesanan o JOIN pengguna u ON u.id_pengguna = o.id_pengguna WHERE o.id_pesanan = ?', [$id]);
    if (!$o) { flash('Pesanan tidak ditemukan.', 'err'); go('admin/pesanan.php'); }
    $byr = row('SELECT b.*, a.nama AS admin FROM pembayaran b LEFT JOIN pengguna a ON a.id_pengguna = b.id_admin WHERE b.id_pesanan = ?', [$id]) ?? [];
    $item = item_pesanan($id); $log = riwayat($id); $st = $o['status_pesanan'];
    $bisa = can('pesanan', 'ubah'); $aktif = in_array($st, ['belum_bayar', 'menunggu_validasi', 'diproses', 'dikirim', 'siap_diambil'], true);
    $wa = wa_link($o['no_telp']);
    $judul = 'Detail Pesanan'; $menu_aktif = 'pesanan';
    require __DIR__ . '/_header.php';
?>
<a class="back-link" href="<?= url('admin/pesanan.php') ?>"><?= icon('arrow-left', 16) ?> Kembali ke daftar pesanan</a>
<div class="page-h"><div class="ttl"><h2><?= e($o['kode_pesanan']) ?></h2><?= badge($st) ?></div>
  <div class="acts">
    <a class="btn" href="<?= url('invoice.php?id=' . $id) ?>" target="_blank" rel="noopener"><?= icon('printer', 16) ?> Invoice</a>
    <?php if ($st === 'menunggu_validasi' && can('validasi')): ?><a class="btn btn-gold" href="<?= url('admin/validasi.php?id=' . $id) ?>"><?= icon('circle-check', 16) ?> Validasi Pembayaran</a><?php endif; ?>
    <?php if ($bisa && $st === 'diproses'): ?><form method="post" data-confirm="<?= $o['metode_pengambilan'] === 'ambil' ? 'Tandai pesanan siap diambil pelanggan?' : 'Tandai pesanan sudah dikirim ke pelanggan?' ?>"><?= csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="kirim"><button class="btn btn-p" type="submit"><?= icon('truck', 16) ?> <?= $o['metode_pengambilan'] === 'ambil' ? 'Tandai Siap Diambil' : 'Kirim Pesanan' ?></button></form><?php endif; ?>
    <?php if ($bisa && in_array($st, ['dikirim', 'siap_diambil'], true)): ?><form method="post" data-confirm="Tandai pesanan selesai? Biasanya pelanggan yang menekan &quot;Pesanan Diterima&quot;, gunakan ini bila barang sudah pasti diterima."><?= csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="selesai"><button class="btn btn-p" type="submit"><?= icon('check', 16) ?> Tandai Selesai</button></form><?php endif; ?>
    <?php if ($bisa && $aktif): ?><button class="btn btn-d" type="button" data-modal="batalModal"><?= icon('ban', 16) ?> Batalkan</button><?php endif; ?>
  </div></div>
<?php if ($st === 'dibatalkan' && $o['alasan_batal']): ?><div class="alert err"><?= icon('ban', 18) ?><span><b>Dibatalkan:</b> <?= e($o['alasan_batal']) ?></span></div><?php endif; ?>
<div class="dash-grid cols-top">
  <section class="card"><div class="card-h"><h2>Pelanggan</h2></div>
    <dl class="kv"><dt>Nama</dt><dd><?= e($o['nama']) ?> <small class="muted">(<?= e($o['jenis_pelanggan'] ?: 'Umum') ?>)</small></dd>
      <dt>Email</dt><dd><a class="lnk" href="mailto:<?= e($o['email']) ?>"><?= e($o['email']) ?></a></dd>
      <dt>No. HP</dt><dd><?= e($o['no_telp'] ?: '-') ?><?php if ($wa): ?> <a class="lnk" href="<?= e($wa) ?>" target="_blank" rel="noopener">Hubungi via WhatsApp</a><?php endif; ?></dd>
      <dt>Pengambilan</dt><dd><?= e(AMBIL[$o['metode_pengambilan']] ?? $o['metode_pengambilan']) ?></dd>
      <dt>Alamat</dt><dd><?= $o['alamat_pengiriman'] ? nl2br(e($o['alamat_pengiriman'])) : '<span class="muted">Diambil di galeri USG</span>' ?></dd>
      <dt>Catatan</dt><dd><?= e($o['catatan'] ?: '-') ?></dd></dl></section>
  <section class="card"><div class="card-h"><h2>Pembayaran</h2></div>
    <dl class="kv"><dt>Metode</dt><dd><?= e(BAYAR[$o['metode_pembayaran']] ?? $o['metode_pembayaran']) ?></dd>
      <dt>Status</dt><dd><b><?= e(STATUS_BAYAR[$byr['status_validasi'] ?? ''] ?? '-') ?></b></dd>
      <dt>Tanggal Pesan</dt><dd><?= tgl($o['tanggal_pesan'], true) ?></dd>
      <?php if ($o['batas_bayar'] && $st === 'belum_bayar'): ?><dt>Batas Bayar</dt><dd><?= tgl($o['batas_bayar'], true) ?></dd><?php endif; ?>
      <?php if (!empty($byr['tanggal_bayar'])): ?><dt>Tanggal Bayar</dt><dd><?= tgl($byr['tanggal_bayar'], true) ?></dd><?php endif; ?>
      <?php if (!empty($byr['admin'])): ?><dt>Divalidasi oleh</dt><dd><?= e($byr['admin']) ?></dd><?php endif; ?>
      <?php if (!empty($byr['catatan_admin'])): ?><dt>Catatan Admin</dt><dd><?= e($byr['catatan_admin']) ?></dd><?php endif; ?></dl>
    <?php if (!empty($byr['bukti_transfer'])): ?><a class="bukti" href="<?= url('bukti.php?id=' . $id) ?>" target="_blank" rel="noopener"><img src="<?= url('bukti.php?id=' . $id) ?>" alt="Bukti pembayaran <?= e($o['kode_pesanan']) ?>" loading="lazy"><span><?= icon('zoom', 16) ?> Lihat bukti pembayaran</span></a><?php endif; ?></section>
</div>
<section class="card"><div class="card-h"><h2>Produk Dipesan</h2></div>
  <div class="table-wrap"><table class="tbl resp"><thead><tr><th>Produk</th><th class="r">Harga</th><th class="r">Jumlah</th><th class="r">Subtotal</th></tr></thead><tbody>
  <?php foreach ($item as $d): ?><tr><td data-l="Produk"><div class="prod-cell"><img class="thumb" src="<?= e(img($d['foto'])) ?>" alt="" loading="lazy"><div><b><?= e($d['nama_produk']) ?></b><?php if ($d['nama_varian']): ?><div class="muted">Varian: <?= e($d['nama_varian']) ?></div><?php endif; ?></div></div></td>
    <td class="r" data-l="Harga"><?= rp($d['harga']) ?></td><td class="r" data-l="Jumlah"><?= (int) $d['jumlah'] ?></td><td class="r" data-l="Subtotal"><?= rp($d['subtotal']) ?></td></tr><?php endforeach; ?></tbody>
  <tfoot><tr><td colspan="3" class="r">Subtotal produk</td><td class="r"><?= rp(array_sum(array_column($item, 'subtotal'))) ?></td></tr>
    <tr><td colspan="3" class="r">Ongkos kirim</td><td class="r"><?= $o['ongkir'] ? rp($o['ongkir']) : 'Gratis' ?></td></tr>
    <tr class="tot"><td colspan="3" class="r">Total</td><td class="r"><?= rp($o['total_harga']) ?></td></tr></tfoot></table></div></section>
<section class="card"><div class="card-h"><h2>Riwayat Status</h2></div>
  <ol class="timeline"><?php foreach (array_reverse($log) as $i => $r): ?><li class="<?= $i === 0 ? 'now' : '' ?>"><span class="dotc"></span><div><b><?= e(STATUS[$r['status']] ?? $r['status']) ?></b><p><?= e($r['keterangan']) ?></p><small><?= tgl($r['waktu'], true) ?><?= $r['nama'] ? ' &middot; ' . e($r['nama']) : ' &middot; Sistem' ?></small></div></li><?php endforeach; ?></ol></section>
<?php if ($bisa && $aktif): ?>
<div class="modal" id="batalModal" hidden role="dialog" aria-modal="true" aria-labelledby="batalJudul">
  <form class="modal-box" method="post" data-once><?= csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="batal">
    <button type="button" class="x" data-close aria-label="Tutup"><?= icon('x', 20) ?></button><h3 id="batalJudul">Batalkan Pesanan</h3>
    <p class="muted">Stok produk akan dikembalikan dan pelanggan menerima notifikasi beserta alasannya.<?= $o['metode_pembayaran'] !== 'cod' && $st !== 'belum_bayar' ? ' Pembayaran sudah masuk, atur pengembalian dana secara manual.' : '' ?></p>
    <div class="fld"><label for="alasan">Alasan pembatalan</label><textarea class="input" id="alasan" name="alasan" rows="3" required minlength="5" maxlength="200" placeholder="Mis. stok barang rusak / pelanggan meminta pembatalan"></textarea></div>
    <div class="modal-act"><button type="button" class="btn" data-close>Kembali</button><button class="btn btn-d" type="submit">Ya, Batalkan Pesanan</button></div>
  </form></div>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; exit; }

/* ---------- daftar ---------- */
$fs = get('status'); $dari = tgl_valid(get('dari')); $sampai = tgl_valid(get('sampai')); $fb = get('bayar'); $cari = get('q');
$w = ['1=1']; $par = [];
if (isset(STATUS[$fs])) { $w[] = 'o.status_pesanan = ?'; $par[] = $fs; }
if (isset(BAYAR[$fb])) { $w[] = 'o.metode_pembayaran = ?'; $par[] = $fb; }
if ($dari) { $w[] = 'o.tanggal_pesan >= ?'; $par[] = "$dari 00:00:00"; }
if ($sampai) { $w[] = 'o.tanggal_pesan < ?'; $par[] = date('Y-m-d', strtotime("$sampai +1 day")) . ' 00:00:00'; }
if ($cari !== '') { $w[] = "(o.kode_pesanan LIKE ? ESCAPE '!' OR u.nama LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!')"; array_push($par, like($cari), like($cari), like($cari)); }
$where = implode(' AND ', $w);
$total = (int) val("SELECT COUNT(*) FROM pesanan o JOIN pengguna u ON u.id_pengguna = o.id_pengguna WHERE $where", $par);
$page = min(halaman(), max(1, (int) ceil($total / PER_HAL)));
$daftar = rows("SELECT o.*, u.nama FROM pesanan o JOIN pengguna u ON u.id_pengguna = o.id_pengguna WHERE $where ORDER BY o.tanggal_pesan DESC, o.id_pesanan DESC LIMIT " . PER_HAL . ' OFFSET ' . (($page - 1) * PER_HAL), $par);
$hitung = array_column(rows('SELECT status_pesanan AS s, COUNT(*) AS n FROM pesanan GROUP BY status_pesanan'), 'n', 's');
$tab = fn($k, $t) => '<a class="tab ' . ($fs === $k ? 'on' : '') . '" href="' . e('?' . http_build_query(array_filter(['status' => $k, 'dari' => $dari, 'sampai' => $sampai, 'bayar' => $fb, 'q' => $cari]))) . '">' . e($t) . ' <b>' . ($k === '' ? array_sum($hitung) : (int) ($hitung[$k] ?? 0)) . '</b></a>';
$judul = 'Kelola Pesanan'; $menu_aktif = 'pesanan';
require __DIR__ . '/_header.php';
?>
<div class="tabs scroll"><?= $tab('', 'Semua') ?><?php foreach (STATUS as $k => $t) echo $tab($k, $t); ?></div>
<form class="toolbar card" method="get"><input type="hidden" name="status" value="<?= e($fs) ?>">
  <div class="tb-search"><?= icon('search', 18) ?><input class="input" type="search" name="q" value="<?= e($cari) ?>" placeholder="Cari kode pesanan / nama / email..." aria-label="Cari pesanan"></div>
  <label class="tb-date"><span>Dari</span><input class="input" type="date" name="dari" value="<?= e($dari) ?>"></label>
  <label class="tb-date"><span>Sampai</span><input class="input" type="date" name="sampai" value="<?= e($sampai) ?>"></label>
  <select class="input" name="bayar" aria-label="Metode pembayaran"><option value="">Semua pembayaran</option><?php foreach (BAYAR as $k => $t): ?><option value="<?= $k ?>" <?= $fb === $k ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select>
  <button class="btn btn-p" type="submit">Terapkan</button><?php if ($cari !== '' || $dari || $sampai || $fb || $fs): ?><a class="btn" href="<?= url('admin/pesanan.php') ?>">Reset</a><?php endif; ?>
</form>
<section class="card">
  <?php if (!$daftar): ?><div class="empty"><?= icon('clipboard', 48) ?><h3>Belum ada pesanan</h3><p>Tidak ada pesanan yang cocok dengan filter ini.</p></div><?php else: ?>
  <div class="table-wrap"><table class="tbl resp"><thead><tr><th>Kode</th><th>Pelanggan</th><th>Tanggal</th><th>Pembayaran</th><th class="r">Total</th><th>Status</th><th class="r">Aksi</th></tr></thead><tbody>
  <?php foreach ($daftar as $o): ?><tr>
    <td data-l="Kode"><a class="lnk" href="<?= url('admin/pesanan.php?id=' . $o['id_pesanan']) ?>"><b><?= e($o['kode_pesanan']) ?></b></a></td>
    <td data-l="Pelanggan"><?= e($o['nama']) ?></td><td data-l="Tanggal"><?= tgl($o['tanggal_pesan'], true) ?></td>
    <td data-l="Pembayaran"><?= e(BAYAR[$o['metode_pembayaran']] ?? '') ?></td><td class="r" data-l="Total"><?= rp($o['total_harga']) ?></td><td data-l="Status"><?= badge($o['status_pesanan']) ?></td>
    <td class="r act" data-l="Aksi"><a class="btn btn-sm btn-o" href="<?= url('admin/pesanan.php?id=' . $o['id_pesanan']) ?>">Detail</a></td></tr><?php endforeach; ?></tbody></table></div>
  <?= pager($total, $page, PER_HAL) ?>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
