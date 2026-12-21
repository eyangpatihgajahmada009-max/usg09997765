<?php
require dirname(__DIR__) . '/includes/init.php';
need_login('admin', 'superadmin');
$uid = (int) user()['id'];
if ($b = (int) get('buka')) {                         // tandai dibaca lalu buka pesanan terkait (antrian validasi bila memang sedang menunggu validasi)
    $n = row('SELECT n.id_pesanan, o.status_pesanan FROM notifikasi n LEFT JOIN pesanan o ON o.id_pesanan = n.id_pesanan WHERE n.id_notifikasi = ? AND n.id_pengguna = ?', [$b, $uid]);
    if ($n) {
        q('UPDATE notifikasi SET status_baca = 1 WHERE id_notifikasi = ?', [$b]);
        if (!$n['id_pesanan'] || !can('pesanan')) go('admin/notifikasi.php');
        go(($n['status_pesanan'] ?? '') === 'menunggu_validasi' && can('validasi') ? 'admin/validasi.php?id=' . $n['id_pesanan'] : 'admin/pesanan.php?id=' . $n['id_pesanan']);
    }
}
if (posted()) { q('UPDATE notifikasi SET status_baca = 1 WHERE id_pengguna = ?', [$uid]); flash('Semua notifikasi ditandai sudah dibaca.', 'info'); go('admin/notifikasi.php'); }
const PER_HAL = 20;
$total = (int) val('SELECT COUNT(*) FROM notifikasi WHERE id_pengguna = ?', [$uid]);
$page = min(halaman(), max(1, (int) ceil($total / PER_HAL)));
$daftar = rows('SELECT * FROM notifikasi WHERE id_pengguna = ? ORDER BY tanggal DESC, id_notifikasi DESC LIMIT ' . PER_HAL . ' OFFSET ' . (($page - 1) * PER_HAL), [$uid]);
$belum = (int) val('SELECT COUNT(*) FROM notifikasi WHERE id_pengguna = ? AND status_baca = 0', [$uid]);
$judul = 'Notifikasi'; $menu_aktif = '';
require __DIR__ . '/_header.php';
?>
<div class="page-h"><p class="muted"><?= $belum ? $belum . ' belum dibaca' : 'Semua sudah dibaca' ?></p><?php if ($belum): ?><form method="post"><?= csrf() ?><button class="btn btn-sm"><?= icon('check', 15) ?> Tandai semua dibaca</button></form><?php endif; ?></div>
<section class="card notif-list">
  <?php foreach ($daftar as $n): ?>
    <a class="notif <?= $n['status_baca'] ? '' : 'baru' ?>" href="<?= e(url('admin/notifikasi.php?buka=' . $n['id_notifikasi'])) ?>"><span class="ni"><?= icon($n['id_pesanan'] ? 'box' : 'bell', 18) ?></span><span class="nb"><?= e($n['pesan']) ?><small><?= waktu_lalu($n['tanggal']) ?></small></span></a>
  <?php endforeach; ?>
  <?php if (!$daftar): ?><div class="empty"><?= icon('bell', 48) ?><h3>Belum ada notifikasi</h3><p>Pesanan baru dan bukti pembayaran yang perlu divalidasi akan muncul di sini.</p></div><?php endif; ?>
  <?= pager($total, $page, PER_HAL) ?>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
