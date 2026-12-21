<?php
/** Verifikasi email pelanggan baru dengan kode OTP (REQ-01). Akun belum bisa dipakai sebelum emailnya terverifikasi. */
require __DIR__ . '/includes/init.php';
if (user()) go('');
$uid = (int) ($_SESSION['verif_uid'] ?? 0);
$p = $uid ? row("SELECT p.*, h.kode AS role FROM pengguna p JOIN hak_akses h ON h.id_hak_akses = p.id_hak_akses WHERE p.id_pengguna = ? AND h.kode = 'pelanggan'", [$uid]) : null;
if (!$p || $p['email_terverifikasi']) {
    unset($_SESSION['verif_uid']);
    flash($p ? 'Email Anda sudah terverifikasi. Silakan masuk.' : 'Silakan masuk atau daftar terlebih dahulu.', 'info');
    go('login.php');
}
$err = null;
if (posted()) {
    try {
        if (post('aksi') === 'ulang') {
            if (($j = otp_jeda($uid, 'verifikasi')) > 0) salah("Tunggu $j detik sebelum meminta kode baru.");
            if (kena_batas("otp:verifikasi:$uid", 6, 60)) salah('Terlalu banyak permintaan kode. Silakan coba lagi dalam 1 jam.');
            catat_percobaan("otp:verifikasi:$uid");
            flash(otp_kirim($p, 'verifikasi') ? 'Kode baru sudah dikirim ke ' . samar_email($p['email']) . '.' : 'Kode belum dapat dikirim karena gangguan email. Coba lagi beberapa saat lagi atau hubungi admin galeri.', 'info');
            go('verifikasi_email.php');
        }
        if ($e = otp_cek($uid, 'verifikasi', post('kode'))) salah($e);
        q('UPDATE pengguna SET email_terverifikasi = ? WHERE id_pengguna = ?', [now(), $uid]);
        $next = aman_next((string) ($_SESSION['verif_next'] ?? ''));
        unset($_SESSION['verif_uid'], $_SESSION['verif_next']);
        catat('verifikasi_email', 'Email terverifikasi: ' . $p['email'], $uid);
        if ($p['status_akun'] !== 'aktif') { flash('Email terverifikasi, tetapi akun sedang dinonaktifkan. Hubungi admin galeri.', 'err'); go('login.php'); }
        masuk($p);
        catat('login', 'Masuk sebagai pelanggan (setelah verifikasi email)', $uid);
        flash('Email berhasil diverifikasi. Selamat datang, ' . strtok($p['nama'], ' ') . '!');
        go($next ?: BASE);
    } catch (RuntimeException $x) { $err = $x->getMessage(); }
}
$judul = 'Verifikasi Email';
$sub = 'Masukkan kode 6 digit yang kami kirim ke ' . samar_email($p['email']) . ' untuk mengaktifkan akun Anda.';
require __DIR__ . '/includes/auth_top.php';
?>
      <?= field_error($err) ?>
      <div class="alert info"><?= icon('info', 18) ?><span>Terdaftar sebagai <b><?= e($p['jenis_pelanggan'] ?: JENIS_PELANGGAN[1]) ?></b> (ditentukan dari domain email).</span></div>
      <form method="post" class="form" novalidate data-once>
        <?= csrf() ?><input type="hidden" name="aksi" value="verifikasi">
        <label class="fld"><span>Kode Verifikasi</span><input class="input otp-in" name="kode" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code" required autofocus placeholder="______"><small class="hint">Kode berlaku <?= OTP_BERLAKU_MENIT ?> menit. Tidak ada di kotak masuk? Periksa folder spam/promosi.</small></label>
        <button class="btn btn-p btn-lg btn-block" type="submit">Verifikasi &amp; Masuk</button>
      </form>
      <form method="post" class="alt otp-ulang"><?= csrf() ?><input type="hidden" name="aksi" value="ulang">
        Belum menerima kode? <button class="lnk linklike" type="submit" data-jeda="<?= otp_jeda($uid, 'verifikasi') ?>">Kirim ulang kode</button></form>
      <p class="alt">Salah menulis email? <a class="lnk" href="<?= url('register.php') ?>">Daftar ulang</a></p>
<?php require __DIR__ . '/includes/auth_bottom.php'; ?>
