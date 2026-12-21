<?php
require __DIR__ . '/includes/init.php';
need_login('pelanggan');
$uid = (int) user()['id'];
$oid = (int) (get('pesanan') ?: post('pesanan'));
$o = $oid ? pesanan_milik($oid, $uid) : null;
if ($oid && (!$o || $o['status_pesanan'] !== 'selesai')) { flash('Penilaian layanan hanya untuk pesanan yang sudah selesai.', 'err'); go('pesanan.php'); }
$sudah = $o ? (bool) val('SELECT COUNT(*) FROM penilaian_layanan WHERE id_pesanan = ?', [$oid]) : false;

const ASPEK = ['r_kecepatan' => 'Kecepatan layanan', 'r_keramahan' => 'Keramahan admin', 'r_kemasan' => 'Kemasan produk'];
const KEPUASAN = [1 => 'Sangat Tidak Puas', 2 => 'Tidak Puas', 3 => 'Cukup', 4 => 'Puas', 5 => 'Sangat Puas'];
$err = null;
if (posted() && !$sudah) {
    try {
        $r = (int) post('rating');
        if ($r < 1 || $r > 5) salah('Pilih tingkat kepuasan Anda (1-5 bintang).');
        if (!$o && kena_batas("layanan:$uid", 3, 1440)) salah('Anda sudah mengirim beberapa masukan hari ini. Terima kasih, silakan coba lagi besok.');
        $a = [];
        foreach (ASPEK as $k => $_) { $v = (int) post($k); $a[$k] = $v >= 1 && $v <= 5 ? $v : null; }
        $masukan = mb_substr(post('masukan'), 0, 1000);
        try {
            q('INSERT INTO penilaian_layanan (id_pengguna, id_pesanan, rating, r_kecepatan, r_keramahan, r_kemasan, masukan, tanggal) VALUES (?,?,?,?,?,?,?,?)',
                [$uid, $o['id_pesanan'] ?? null, $r, $a['r_kecepatan'], $a['r_keramahan'], $a['r_kemasan'], $masukan ?: null, now()]);
        } catch (PDOException $x) { if ($x->getCode() === '23000') salah('Pesanan ini sudah Anda beri penilaian layanan.'); throw $x; }
        if (!$o) catat_percobaan("layanan:$uid");
        notif_admin('Masukan layanan baru (' . $r . '/5) dari ' . user()['nama'] . '.', $o['id_pesanan'] ?? null);
        flash('Terima kasih atas masukan Anda! Ini sangat membantu kami meningkatkan layanan.');
        go($o ? 'pesanan_detail.php?id=' . $oid : 'masukan.php');
    } catch (RuntimeException $x) { $err = $x->getMessage(); }
}
$riwayat = rows('SELECT l.*, o.kode_pesanan FROM penilaian_layanan l LEFT JOIN pesanan o ON o.id_pesanan = l.id_pesanan WHERE l.id_pengguna = ? ORDER BY l.tanggal DESC LIMIT 5', [$uid]);
$judul = 'Penilaian Layanan'; $akun_aktif = 'masukan'; $aktif = 'profil'; $noindex = true;
require __DIR__ . '/includes/header.php';
$starpick = fn(string $nama, string $id, int $size = 30) => '<div class="starpick" role="radiogroup" aria-label="' . e($id) . '">' . implode('', array_map(fn($s) =>
    '<input type="radio" name="' . $nama . '" id="' . $nama . $s . '" value="' . $s . '"' . ((int) post($nama) === $s ? ' checked' : '') . '><label for="' . $nama . $s . '" title="' . $s . ' bintang">' . icon('star', $size, 'star') . '</label>', [5, 4, 3, 2, 1])) . '</div>';
?>
<div class="wrap akun">
  <?php require __DIR__ . '/includes/side_akun.php'; ?>
  <div class="akun-main">
    <section class="box">
      <div class="box-h"><h1><?= icon('smile', 22) ?> Penilaian Layanan</h1></div>
      <?php if ($o): ?><p class="muted">Untuk pesanan <b><?= e($o['kode_pesanan']) ?></b> &bull; <?= tgl($o['tanggal_pesan']) ?></p><?php else: ?><p class="muted">Bagikan kritik dan saran Anda tentang layanan galeri USG.</p><?php endif; ?>
      <?php if ($sudah): ?>
        <div class="alert ok"><?= icon('circle-check', 18) ?><span>Anda sudah memberikan penilaian layanan untuk pesanan ini. Terima kasih!</span></div>
        <a class="btn" href="<?= url('pesanan_detail.php?id=' . $oid) ?>">Kembali ke Pesanan</a>
      <?php else: ?>
      <?= field_error($err) ?>
      <form method="post" class="form" novalidate>
        <?= csrf() ?><input type="hidden" name="pesanan" value="<?= $oid ?>">
        <div class="fld"><span>Seberapa puas Anda dengan layanan kami?</span><?= $starpick('rating', 'Kepuasan keseluruhan', 40) ?><small class="hint" data-kepuasan>Pilih bintang untuk memberi nilai.</small></div>
        <div class="aspek"><?php foreach (ASPEK as $k => $nama): ?><div class="fld"><span><?= e($nama) ?></span><?= $starpick($k, $nama, 24) ?></div><?php endforeach; ?></div>
        <label class="fld"><span>Kritik &amp; saran</span><textarea class="input" name="masukan" rows="4" maxlength="1000" placeholder="Tuliskan kritik atau saran agar layanan kami semakin baik"><?= e(post('masukan')) ?></textarea></label>
        <button class="btn btn-p btn-lg" type="submit" data-once>Kirim Penilaian</button>
      </form>
      <?php endif; ?>
    </section>
    <?php if ($riwayat): ?>
    <section class="box"><div class="box-h"><h2>Penilaian Anda Sebelumnya</h2></div>
      <?php foreach ($riwayat as $r): ?><div class="rv"><div class="rv-b"><b><?= stars((float) $r['rating'], 14) ?> <?= e(KEPUASAN[$r['rating']]) ?></b><small class="muted"><?= tgl($r['tanggal'], true) ?><?= $r['kode_pesanan'] ? ' | Pesanan ' . e($r['kode_pesanan']) : '' ?></small><?php if ($r['masukan']): ?><p><?= nl2br(e($r['masukan'])) ?></p><?php endif; ?></div></div><?php endforeach; ?>
    </section><?php endif; ?>
  </div>
</div>
<script type="application/json" id="kepuasan"><?= json_encode(KEPUASAN, JSON_UNESCAPED_UNICODE) ?></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
