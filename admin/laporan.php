<?php
require dirname(__DIR__) . '/includes/init.php';
need_izin('laporan');
require ROOT . '/includes/laporan.php';
require ROOT . '/includes/xlsx.php';
require ROOT . '/includes/pdf.php';
const PER_HAL = 10;
$adm = (int) user()['id'];

/* ---------- aksi ---------- */
if (posted()) {
    try {
        $aksi = post('aksi'); $id = (int) post('id');
        if ($aksi === 'simpan') {
            need_izin('laporan', 'tambah');
            [$a, $b] = [post('dari'), post('sampai')];
            if (!rentang_valid($a, $b)) salah('Periode laporan tidak valid.');
            $nid = simpan_laporan($a, $b, $adm, post('catatan'));
            catat('laporan_simpan', "$a s.d. $b (#$nid)"); flash('Laporan berhasil disimpan.'); go('admin/laporan.php?id=' . $nid);
        } elseif ($aksi === 'catatan') {
            need_izin('laporan', 'ubah');
            q('UPDATE laporan SET catatan = ? WHERE id_laporan = ?', [post('catatan') !== '' ? mb_substr(post('catatan'), 0, 250) : null, $id]);
            catat('laporan_ubah', "#$id"); flash('Catatan laporan diperbarui.');
        } elseif ($aksi === 'hapus') {
            need_izin('laporan', 'hapus');
            q('DELETE FROM laporan WHERE id_laporan = ?', [$id]);
            catat('laporan_hapus', "#$id"); flash('Laporan dihapus.'); go('admin/laporan.php?tab=tersimpan');
        }
    } catch (RuntimeException $x) { flash($x->getMessage(), 'err'); }
    back();
}

/* ---------- ambil data (pratinjau atau tersimpan) ---------- */
$id = (int) get('id'); $simpan = null;
if ($id) {
    $simpan = row('SELECT l.*, u.nama AS admin FROM laporan l LEFT JOIN pengguna u ON u.id_pengguna = l.id_admin WHERE l.id_laporan = ?', [$id]);
    if (!$simpan) { flash('Laporan tidak ditemukan.', 'err'); go('admin/laporan.php?tab=tersimpan'); }
    $d = $simpan['rincian'] ? json_decode($simpan['rincian'], true) : data_laporan($simpan['periode_awal'], $simpan['periode_akhir']);
    [$awal, $akhir] = [$simpan['periode_awal'], $simpan['periode_akhir']];
} else {
    [$awal, $akhir] = [get('dari', date('Y-m-01')), get('sampai', date('Y-m-d'))];
    if (!rentang_valid($awal, $akhir)) { if (get('dari') !== '') flash('Periode tidak valid. Pastikan tanggal awal tidak melewati tanggal akhir (maksimal 3 tahun).', 'err'); [$awal, $akhir] = [date('Y-m-01'), date('Y-m-d')]; }
    $d = get('tab') === 'tersimpan' && get('unduh') === '' ? null : data_laporan($awal, $akhir);
}

/* ---------- unduhan ---------- */
if (in_array(get('unduh'), ['pdf', 'xlsx'], true)) {
    $nama = 'laporan-USG-' . str_replace('-', '', $awal) . '-' . str_replace('-', '', $akhir);
    $toko = cfg('nama_toko', 'Unusa Souvenir Gallery');
    $dibuat = tgl($simpan['dibuat'] ?? now(), true); $oleh = $simpan['admin'] ?? user()['nama'];
    try {
        $isi = get('unduh') === 'pdf' ? pdf_laporan($d, $toko, $dibuat, (string) $oleh, (string) ($simpan['catatan'] ?? '')) : xlsx_laporan($d, $toko, $dibuat);
    } catch (RuntimeException $x) { flash($x->getMessage(), 'err'); back(); }
    catat('laporan_unduh', strtoupper(get('unduh')) . " $awal s.d. $akhir");
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: ' . (get('unduh') === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
    header('Content-Disposition: attachment; filename="' . $nama . '.' . get('unduh') . '"');
    header('Content-Length: ' . strlen($isi));
    exit($isi);
}

$tab = !$id && get('tab') === 'tersimpan' ? 'tersimpan' : 'buat';
$judul = 'Laporan Operasional'; $menu_aktif = 'laporan';
require __DIR__ . '/_header.php';
$qs = $id ? "id=$id" : 'dari=' . $awal . '&sampai=' . $akhir;
?>
<?php if (!$id): ?><div class="tabs"><a class="tab <?= $tab === 'buat' ? 'on' : '' ?>" href="<?= url('admin/laporan.php') ?>">Buat Laporan</a><a class="tab <?= $tab === 'tersimpan' ? 'on' : '' ?>" href="<?= url('admin/laporan.php?tab=tersimpan') ?>">Laporan Tersimpan</a></div><?php endif; ?>

<?php if ($tab === 'tersimpan'):
    $total = (int) val('SELECT COUNT(*) FROM laporan');
    $page = min(halaman(), max(1, (int) ceil($total / PER_HAL)));
    $daftar = rows('SELECT l.*, u.nama AS admin FROM laporan l LEFT JOIN pengguna u ON u.id_pengguna = l.id_admin ORDER BY l.dibuat DESC, l.id_laporan DESC LIMIT ' . PER_HAL . ' OFFSET ' . (($page - 1) * PER_HAL)); ?>
  <section class="card"><?php if (!$daftar): ?><div class="empty"><?= icon('file-text', 48) ?><h3>Belum ada laporan tersimpan</h3><p>Buat laporan pada tab &ldquo;Buat Laporan&rdquo;, lalu tekan Simpan Laporan.</p></div><?php else: ?>
    <div class="table-wrap"><table class="tbl resp"><thead><tr><th>Periode</th><th class="r">Pesanan</th><th class="r">Pendapatan</th><th class="r">Rating Produk</th><th class="r">Rating Layanan</th><th>Dibuat</th><th class="r">Aksi</th></tr></thead><tbody>
    <?php foreach ($daftar as $l): ?><tr>
      <td data-l="Periode"><a class="lnk" href="<?= url('admin/laporan.php?id=' . $l['id_laporan']) ?>"><b><?= tgl($l['periode_awal']) ?> &ndash; <?= tgl($l['periode_akhir']) ?></b></a><?php if ($l['catatan']): ?><div class="muted"><?= e($l['catatan']) ?></div><?php endif; ?></td>
      <td class="r" data-l="Pesanan"><?= (int) $l['total_pesanan'] ?></td><td class="r" data-l="Pendapatan"><?= rp($l['total_pendapatan']) ?></td>
      <td class="r" data-l="Rating produk"><?= $l['rata_rata_penilaian'] !== null ? number_format((float) $l['rata_rata_penilaian'], 2) : '-' ?></td><td class="r" data-l="Rating layanan"><?= $l['rata_rata_layanan'] !== null ? number_format((float) $l['rata_rata_layanan'], 2) : '-' ?></td>
      <td data-l="Dibuat"><?= tgl($l['dibuat'], true) ?><div class="muted"><?= e($l['admin'] ?: '-') ?></div></td>
      <td class="r act" data-l="Aksi"><a class="icon-btn" href="<?= url('admin/laporan.php?id=' . $l['id_laporan']) ?>" aria-label="Lihat" title="Lihat"><?= icon('eye', 18) ?></a>
        <a class="icon-btn" href="<?= url('admin/laporan.php?unduh=pdf&id=' . $l['id_laporan']) ?>" aria-label="Unduh PDF" title="Unduh PDF"><?= icon('file-text', 18) ?></a>
        <a class="icon-btn" href="<?= url('admin/laporan.php?unduh=xlsx&id=' . $l['id_laporan']) ?>" aria-label="Unduh Excel" title="Unduh Excel"><?= icon('download', 18) ?></a>
        <?php if (can('laporan', 'hapus')): ?><form method="post" data-confirm="Hapus laporan periode <?= e(tgl($l['periode_awal'])) ?> &ndash; <?= e(tgl($l['periode_akhir'])) ?>?"><?= csrf() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $l['id_laporan'] ?>"><button class="icon-btn danger" type="submit" aria-label="Hapus" title="Hapus"><?= icon('trash', 18) ?></button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div>
    <?= pager($total, $page, PER_HAL) ?><?php endif; ?></section>

<?php else:
    $k = $d['ringkas']; $n = $d['nilai']; $hari = fn(string $s, int $dm) => date('Y-m-d', strtotime("$dm days", strtotime($s)));
    $pre = ['7 hari' => [$hari(date('Y-m-d'), -6), date('Y-m-d')], '30 hari' => [$hari(date('Y-m-d'), -29), date('Y-m-d')], 'Bulan ini' => [date('Y-m-01'), date('Y-m-d')],
            'Bulan lalu' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))], 'Tahun ini' => [date('Y-01-01'), date('Y-m-d')]]; ?>
  <?php if ($simpan): ?><a class="back-link" href="<?= url('admin/laporan.php?tab=tersimpan') ?>"><?= icon('arrow-left', 16) ?> Kembali ke laporan tersimpan</a>
    <div class="alert info"><?= icon('info', 18) ?><span>Laporan tersimpan &mdash; dibuat <?= tgl($simpan['dibuat'], true) ?> oleh <?= e($simpan['admin'] ?: '-') ?>. Angka di bawah adalah rekap saat disimpan<?= $simpan['rincian'] ? '' : ' (dihitung ulang dari data saat ini karena rekap lama tidak menyimpan rincian)' ?>.</span></div>
  <?php else: ?>
  <form class="toolbar card" method="get"><label class="tb-date"><span>Dari</span><input class="input" type="date" name="dari" value="<?= e($awal) ?>" required></label><label class="tb-date"><span>Sampai</span><input class="input" type="date" name="sampai" value="<?= e($akhir) ?>" required></label>
    <button class="btn btn-p" type="submit">Tampilkan</button>
    <div class="presets"><?php foreach ($pre as $t => [$a, $b]): ?><a class="chip sm <?= $a === $awal && $b === $akhir ? 'on' : '' ?>" href="<?= url('admin/laporan.php?dari=' . $a . '&sampai=' . $b) ?>"><?= e($t) ?></a><?php endforeach; ?></div></form>
  <?php endif; ?>
  <div class="page-h"><div class="ttl"><h2>Periode <?= tgl($awal) ?> &ndash; <?= tgl($akhir) ?></h2><?php if ($simpan && $simpan['catatan']): ?><p class="muted"><?= e($simpan['catatan']) ?></p><?php endif; ?></div>
    <div class="acts no-print"><a class="btn" href="<?= url('admin/laporan.php?unduh=pdf&' . $qs) ?>"><?= icon('file-text', 16) ?> PDF</a><a class="btn" href="<?= url('admin/laporan.php?unduh=xlsx&' . $qs) ?>"><?= icon('download', 16) ?> Excel</a><button class="btn" type="button" data-print><?= icon('printer', 16) ?> Cetak</button>
      <?php if (!$simpan && can('laporan', 'tambah')): ?><button class="btn btn-p" type="button" data-modal="simpanModal"><?= icon('check', 16) ?> Simpan Laporan</button><?php endif; ?>
      <?php if ($simpan && can('laporan', 'ubah')): ?><button class="btn" type="button" data-modal="catatanModal" data-fill='<?= e(json_encode(['catatan' => (string) $simpan['catatan']], JSON_UNESCAPED_UNICODE)) ?>'><?= icon('edit', 16) ?> Ubah Catatan</button><?php endif; ?></div></div>
  <div class="stats s4">
    <div class="stat s-blue"><span class="si"><?= icon('clipboard', 22) ?></span><div><small>Pesanan Dihitung</small><b><?= number_format($k['pesanan'], 0, ',', '.') ?></b><em>dari <?= $k['semua'] ?> pesanan masuk</em></div></div>
    <div class="stat s-green"><span class="si"><?= icon('wallet', 22) ?></span><div><small>Total Pendapatan</small><b><?= rp($k['pendapatan']) ?></b><em>rata-rata <?= rp($k['rata']) ?> / pesanan</em></div></div>
    <div class="stat s-teal"><span class="si"><?= icon('box', 22) ?></span><div><small>Produk Terjual</small><b><?= number_format($k['terjual'], 0, ',', '.') ?></b><em><?= $k['pelanggan'] ?> pelanggan</em></div></div>
    <div class="stat s-yellow"><span class="si"><?= icon('star', 22) ?></span><div><small>Penilaian</small><b><?= $n['produk']['rata'] ?? '-' ?> <small>/ 5</small></b><em>layanan <?= $n['layanan']['rata'] ?? '-' ?> &middot; <?= $k['batal'] ?> dibatalkan</em></div></div>
  </div>
  <section class="card"><div class="card-h"><h2>Tren Pendapatan per <?= $d['seri']['mode'] === 'bulan' ? 'Bulan' : 'Hari' ?></h2></div>
    <?= chart_bar($d['seri']['label'], $d['seri']['pendapatan'], fn($v) => rp($v), 'Grafik pendapatan pada periode laporan', 940) ?></section>
  <div class="grid2">
    <section class="card"><div class="card-h"><h2>Produk Terlaris</h2></div>
      <?php if (!$d['produk']): ?><p class="muted pad">Belum ada penjualan pada periode ini.</p><?php else: ?><div class="table-wrap"><table class="tbl"><thead><tr><th>Produk</th><th class="r">Terjual</th><th class="r">Omzet</th></tr></thead><tbody>
      <?php foreach ($d['produk'] as $p): ?><tr><td><?= e($p['nama']) ?></td><td class="r"><?= number_format($p['qty'], 0, ',', '.') ?></td><td class="r"><?= rp($p['omzet']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
    <section class="card"><div class="card-h"><h2>Status &amp; Pembayaran</h2></div>
      <div class="table-wrap"><table class="tbl"><thead><tr><th>Status Pesanan</th><th class="r">Jumlah</th></tr></thead><tbody>
      <?php foreach (STATUS as $c => $t): ?><tr><td><?= badge($c) ?></td><td class="r"><?= (int) ($d['status'][$c] ?? 0) ?></td></tr><?php endforeach; ?></tbody></table></div>
      <div class="table-wrap"><table class="tbl"><thead><tr><th>Metode Bayar</th><th class="r">Pesanan</th><th class="r">Pendapatan</th></tr></thead><tbody>
      <?php foreach (BAYAR as $c => $t): ?><tr><td><?= e($t) ?></td><td class="r"><?= (int) ($d['bayar'][$c]['n'] ?? 0) ?></td><td class="r"><?= rp($d['bayar'][$c]['total'] ?? 0) ?></td></tr><?php endforeach; ?></tbody></table></div></section>
  </div>
  <div class="grid2">
    <section class="card"><div class="card-h"><h2>Rekap Penilaian Layanan</h2></div>
      <?php $l = $n['layanan']; if (!$l['n']): ?><p class="muted pad">Belum ada masukan layanan pada periode ini.</p><?php else: ?>
      <ul class="aspek"><?php foreach ([['Kepuasan keseluruhan', $l['rata']], ['Kecepatan proses', $l['kecepatan']], ['Keramahan pelayanan', $l['keramahan']], ['Kemasan', $l['kemasan']]] as [$t, $v]): ?>
        <li><span><?= e($t) ?></span><div class="bar-s"><i style="width:<?= (float) $v * 20 ?>%"></i></div><b><?= $v ?? '-' ?></b></li><?php endforeach; ?></ul><p class="muted pad"><?= $l['n'] ?> masukan layanan</p><?php endif; ?></section>
    <section class="card"><div class="card-h"><h2>Penilaian Produk Tertinggi</h2></div>
      <?php if (!$d['nilai_produk']): ?><p class="muted pad">Belum ada ulasan produk pada periode ini.</p><?php else: ?><div class="table-wrap"><table class="tbl"><thead><tr><th>Produk</th><th class="r">Rating</th><th class="r">Ulasan</th></tr></thead><tbody>
      <?php foreach ($d['nilai_produk'] as $p): ?><tr><td><?= e($p['nama']) ?></td><td class="r"><?= stars((float) $p['rata'], 12) ?> <b><?= number_format((float) $p['rata'], 2) ?></b></td><td class="r"><?= (int) $p['n'] ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
  </div>
  <?php if (!$simpan && can('laporan', 'tambah')): ?>
  <div class="modal" id="simpanModal" hidden role="dialog" aria-modal="true" aria-labelledby="simpanJudul"><form class="modal-box" method="post" data-once><?= csrf() ?><input type="hidden" name="aksi" value="simpan"><input type="hidden" name="dari" value="<?= e($awal) ?>"><input type="hidden" name="sampai" value="<?= e($akhir) ?>">
    <button type="button" class="x" data-close aria-label="Tutup"><?= icon('x', 20) ?></button><h3 id="simpanJudul">Simpan Laporan</h3><p class="muted">Rekap periode <?= tgl($awal) ?> &ndash; <?= tgl($akhir) ?> disimpan apa adanya dan tidak berubah meski data pesanan berubah di kemudian hari.</p>
    <div class="fld"><label for="cat">Catatan <small>(opsional)</small></label><input class="input" id="cat" name="catatan" maxlength="250" placeholder="Mis. Rekap bulanan untuk rapat pimpinan"></div>
    <div class="modal-act"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-p" type="submit">Simpan</button></div></form></div>
  <?php endif; if ($simpan && can('laporan', 'ubah')): ?>
  <div class="modal" id="catatanModal" hidden role="dialog" aria-modal="true" aria-labelledby="catJudul"><form class="modal-box" method="post" data-once><?= csrf() ?><input type="hidden" name="aksi" value="catatan"><input type="hidden" name="id" value="<?= $id ?>">
    <button type="button" class="x" data-close aria-label="Tutup"><?= icon('x', 20) ?></button><h3 id="catJudul">Ubah Catatan Laporan</h3>
    <div class="fld"><label for="cat2">Catatan</label><input class="input" id="cat2" name="catatan" data-f="catatan" maxlength="250"></div>
    <div class="modal-act"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-p" type="submit">Simpan</button></div></form></div>
  <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
