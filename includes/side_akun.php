<?php
/** Menu akun pelanggan (kiri). $akun_aktif: profil | pesanan | notifikasi | masukan */
$_n = (int) val('SELECT COUNT(*) FROM notifikasi WHERE id_pengguna = ? AND status_baca = 0', [user()['id']]);
$_menu = ['profil' => ['Profil Akun', 'user', 'profil.php'], 'pesanan' => ['Pesanan Saya', 'clipboard', 'pesanan.php'], 'notifikasi' => ['Notifikasi', 'bell', 'notifikasi.php'], 'masukan' => ['Penilaian Layanan', 'smile', 'masukan.php']];
?>
<aside class="akun-side box">
  <div class="akun-me"><img class="av lg" src="<?= e(avatar(user()['foto'])) ?>" alt=""><div><b><?= e(user()['nama']) ?></b><a href="<?= url('profil.php') ?>" class="lnk sm"><?= icon('edit', 13) ?> Ubah profil</a></div></div>
  <nav class="akun-nav">
    <?php foreach ($_menu as $k => [$nama, $ic, $href]): ?>
      <a class="<?= ($akun_aktif ?? '') === $k ? 'on' : '' ?>" href="<?= url($href) ?>"><?= icon($ic, 18) ?><span><?= e($nama) ?></span><?php if ($k === 'notifikasi' && $_n): ?><b class="dot"><?= $_n ?></b><?php endif; ?></a>
    <?php endforeach; ?>
  </nav>
</aside>
