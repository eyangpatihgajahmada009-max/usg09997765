</main>
<footer class="foot">
  <div class="wrap foot-grid">
    <div class="fc about">
      <a class="brand dark" href="<?= url() ?>"><?= logo('#ffffff', 38) ?><span><b>USG</b><small><?= e($nama_toko) ?></small></span></a>
      <p>Galeri souvenir resmi Universitas Nahdlatul Ulama Surabaya. Belanja online semudah di marketplace, ambil di galeri atau kirim ke alamat Anda.</p>
    </div>
    <div class="fc"><h2>Layanan Pelanggan</h2>
      <a href="<?= url('index.php') ?>">Semua Produk</a>
      <a href="<?= url('pesanan.php') ?>">Pesanan Saya</a>
      <a href="<?= url('masukan.php') ?>">Kritik &amp; Saran</a>
      <a href="<?= url('lupa_sandi.php') ?>">Lupa Kata Sandi</a>
    </div>
    <div class="fc"><h2>Cara Pembayaran</h2>
      <span class="pay"><?= icon('cash', 16) ?> COD / Bayar di tempat</span>
      <span class="pay"><?= icon('bank', 16) ?> Transfer <?= e(cfg('bank_nama', 'Bank')) ?></span>
      <span class="pay"><?= icon('wallet', 16) ?> <?= e(cfg('ewallet_nama', 'E-Wallet')) ?></span>
      <span class="pay"><?= icon('store', 16) ?> Ambil di galeri USG</span>
    </div>
    <div class="fc"><h2>Hubungi Kami</h2>
      <span class="pay"><?= icon('pin', 16) ?> <?= e(cfg('alamat_toko')) ?></span>
      <span class="pay"><?= icon('clock', 16) ?> <?= e(cfg('jam_buka')) ?></span>
      <?php if ($wa): /* nomor diambil dari Admin > Pengaturan Toko (sebelumnya ditulis mati di sini sehingga berbeda dengan tombol Bantuan) */ ?><a class="pay" href="https://wa.me/<?= e($wa) ?>" target="_blank" rel="noopener"><?= icon('phone', 16) ?> WhatsApp <?= e(cfg('whatsapp')) ?></a><?php endif; ?>
    </div>
  </div>
  <div class="copy"><div class="wrap">&copy; <?= date('Y') ?> <?= e($nama_toko) ?> &mdash; Universitas Nahdlatul Ulama Surabaya. Hak cipta dilindungi.</div></div>
</footer>

<nav class="bottom-nav" aria-label="Navigasi utama">
  <a href="<?= url() ?>" class="<?= $aktif === 'beranda' ? 'on' : '' ?>"><?= icon('home', 22) ?><span>Beranda</span></a>
  <a href="<?= url('index.php#kategori') ?>"><?= icon('grid', 22) ?><span>Kategori</span></a>
  <a href="<?= url('pesanan.php') ?>" class="<?= $aktif === 'pesanan' ? 'on' : '' ?>"><?= icon('clipboard', 22) ?><span>Pesanan</span></a>
  <a href="<?= url('notifikasi.php') ?>" class="<?= $aktif === 'notifikasi' ? 'on' : '' ?>"><?= icon('bell', 22) ?><span>Notifikasi</span><?php if ($notif_baru): ?><b class="dot"><?= $notif_baru > 9 ? '9+' : $notif_baru ?></b><?php endif; ?></a>
  <a href="<?= url($cu ? 'profil.php' : 'login.php') ?>" class="<?= $aktif === 'profil' ? 'on' : '' ?>"><?= icon('user', 22) ?><span><?= $cu ? 'Akun' : 'Masuk' ?></span></a>
</nav>

<?php if (!$cu): ?>
<div class="modal" id="loginModal" hidden role="dialog" aria-modal="true" aria-labelledby="lmTitle"><div class="modal-box sm center">
  <button type="button" class="x" data-close aria-label="Tutup"><?= icon('x', 20) ?></button>
  <div class="cf-ic"><?= icon('lock', 30) ?></div>
  <h3 id="lmTitle">Masuk untuk melanjutkan</h3>
  <p>Anda bisa melihat produk tanpa akun. Untuk memasukkan produk ke keranjang atau membeli, silakan masuk atau daftar terlebih dahulu.</p>
  <div class="modal-act col"><a class="btn btn-p btn-lg" id="lmMasuk" href="<?= url('login.php') ?>">Masuk</a><a class="btn btn-o btn-lg" id="lmDaftar" href="<?= url('register.php') ?>">Daftar Akun Baru</a></div>
</div></div>
<?php endif; ?>
<?php ui_dasar(); ?>
</body>
</html>
