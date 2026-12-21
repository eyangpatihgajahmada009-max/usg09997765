<?php
require __DIR__ . '/includes/init.php';
need_login('pelanggan');
$uid = (int) user()['id'];
if ($b = (int) get('buka')) {                         // tandai dibaca lalu lanjut ke pesanan terkait
    $n = row('SELECT id_pesanan FROM notifikasi WHERE id_notifikasi = ? AND id_pengguna = ?', [$b, $uid]);
    if ($n) { q('UPDATE notifikasi SET status_baca = 1 WHERE id_notifikasi = ?', [$b]); go($n['id_pesanan'] ? 'pesanan_detail.php?id=' . $n['id_pesanan'] : 'notifikasi.php'); }
}
if (posted()) { q('UPDATE notifikasi SET status_baca = 1 WHERE id_pengguna = ?', [$uid]); flash('Semua notifikasi ditandai sudah dibaca.', 'info'); go('notifikasi.php'); }
$per = 15; $total = (int) val('SELECT COUNT(*) FROM notifikasi WHERE id_pengguna = ?', [$uid]);
$page = min(halaman(), max(1, (int) ceil($total / $per)));
$daftar = rows("SELECT * FROM notifikasi WHERE id_pengguna = ? ORDER BY tanggal DESC, id_notifikasi DESC LIMIT $per OFFSET " . (($page - 1) * $per), [$uid]);
$belum = (int) val('SELECT COUNT(*) FROM notifikasi WHERE id_pengguna = ? AND status_baca = 0', [$uid]);
$judul = 'Notifikasi'; $akun_aktif = 'notifikasi'; $aktif = 'notifikasi'; $noindex = true;
require __DIR__ . '/includes/header.php';
?>
<div class="wrap akun">
  <?php require __DIR__ . '/includes/side_akun.php'; ?>
  <div class="akun-main">
    <section class="box">
      <div class="box-h"><h1><?= icon('bell', 22) ?> Notifikasi <?php if ($belum): ?><small class="muted"><?= $belum ?> belum dibaca</small><?php endif; ?></h1>
        <?php if ($belum): ?><form method="post"><?= csrf() ?><button class="btn btn-sm">Tandai semua dibaca</button></form><?php endif; ?></div>
      <?php foreach ($daftar as $n): ?>
        <a class="notif <?= $n['status_baca'] ? '' : 'baru' ?>" href="<?= e(url('notifikasi.php?buka=' . $n['id_notifikasi'])) ?>"><span class="ni"><?= icon($n['id_pesanan'] ? 'box' : 'bell', 18) ?></span><span class="nb"><?= e($n['pesan']) ?><small><?= waktu_lalu($n['tanggal']) ?></small></span><?php if (!$n['status_baca']): ?><i class="udot"></i><?php endif; ?></a>
      <?php endforeach; ?>
      <?php if (!$daftar): ?><div class="empty"><?= icon('bell', 56) ?><h3>Belum ada notifikasi</h3><p>Pembaruan status pesanan Anda akan muncul di sini.</p></div><?php endif; ?>
      <?= pager($total, $page, $per) ?>
    </section>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
