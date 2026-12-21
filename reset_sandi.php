<?php
/** Lupa kata sandi, langkah 2: masukkan kode OTP dari email + kata sandi baru (REQ-10). */
require __DIR__ . '/includes/init.php';
if (user()) go('');
$rs = $_SESSION['reset'] ?? null;
if (!$rs || time() - (int) $rs['mulai'] > 3600) {
    unset($_SESSION['reset']);
    flash('Silakan masukkan email Anda terlebih dahulu untuk menerima kode.', 'info');
    go('lupa_sandi.php');
}
$email = (string) $rs['email'];
$u = row("SELECT id_pengguna, nama, email FROM pengguna WHERE LOWER(email) = ? AND status_akun = 'aktif'", [$email]);
$uid = (int) ($u['id_pengguna'] ?? 0);
$err = null;

if (posted()) {
    try {
        if (post('aksi') === 'ulang') {
            if ($uid && ($j = otp_jeda($uid, 'reset')) > 0) salah("Tunggu $j detik sebelum meminta kode baru.");
            if (kena_batas('lupa:ip:' . ip(), 10, 60) || kena_batas('lupa:e:' . $email, 5, 60)) salah('Terlalu banyak permintaan kode. Silakan coba lagi dalam 1 jam.');
            catat_percobaan('lupa:ip:' . ip()); catat_percobaan('lupa:e:' . $email);
            if ($u) otp_kirim($u, 'reset');
            flash('Kode baru sudah dikirim. Gunakan kode yang paling baru.', 'info');
            go('reset_sandi.php');
        }
        if (kena_batas('reset:ip:' . ip(), 30, 60)) salah('Terlalu banyak percobaan. Silakan coba lagi dalam 1 jam.');
        if ($e = cek_sandi((string) ($_POST['password'] ?? ''))) salah($e);
        if (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) salah('Konfirmasi kata sandi tidak sama.');
        catat_percobaan('reset:ip:' . ip());
        if (!$uid) salah('Kode tidak berlaku atau sudah kedaluwarsa. Silakan kirim ulang kode.');   // pesan sama seperti kode salah
        if ($e = otp_cek($uid, 'reset', post('kode'))) salah($e);
        q('UPDATE pengguna SET password = ?, wajib_ganti_sandi = 0, email_terverifikasi = COALESCE(email_terverifikasi, ?) WHERE id_pengguna = ?',
            [password_hash($_POST['password'], PASSWORD_DEFAULT), now(), $uid]);
        q('DELETE FROM percobaan WHERE kunci = ?', ["login:u:$uid"]);     // kepemilikan email terbukti: buka blokir login akun ini
        unset($_SESSION['reset']);
        catat('reset_sandi', 'Kata sandi diatur ulang dengan kode OTP email', $uid);
        flash('Kata sandi berhasil diubah. Silakan masuk dengan kata sandi baru.');
        go('login.php');
    } catch (RuntimeException $x) { $err = $x->getMessage(); }
}
$jeda = $uid ? otp_jeda($uid, 'reset') : max(0, (int) $rs['mulai'] + OTP_JEDA_DETIK - time());
$judul = 'Buat Kata Sandi Baru';
$sub = 'Masukkan kode 6 digit yang kami kirim ke ' . samar_email($email) . ', lalu buat kata sandi baru.';
require __DIR__ . '/includes/auth_top.php';
?>
      <?= field_error($err) ?>
      <form method="post" class="form" novalidate data-once>
        <?= csrf() ?><input type="hidden" name="aksi" value="simpan">
        <label class="fld"><span>Kode dari Email</span><input class="input otp-in" name="kode" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code" required autofocus placeholder="______"><small class="hint">Kode berlaku <?= OTP_BERLAKU_MENIT ?> menit. Tidak ada di kotak masuk? Periksa folder spam/promosi.</small></label>
        <label class="fld"><span>Kata Sandi Baru</span><span class="pw"><input class="input" type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password"><button type="button" class="pw-t" data-pw aria-label="Tampilkan kata sandi"><?= icon('eye', 18) ?></button></span><small class="hint">Minimal 8 karakter, kombinasi huruf dan angka.</small></label>
        <label class="fld"><span>Ulangi Kata Sandi Baru</span><input class="input" type="password" name="password2" required maxlength="72" autocomplete="new-password"></label>
        <button class="btn btn-p btn-lg btn-block" type="submit">Simpan Kata Sandi</button>
      </form>
      <form method="post" class="alt otp-ulang"><?= csrf() ?><input type="hidden" name="aksi" value="ulang">
        Belum menerima kode? <button class="lnk linklike" type="submit" data-jeda="<?= $jeda ?>">Kirim ulang kode</button></form>
      <p class="alt"><a class="lnk" href="<?= url('lupa_sandi.php') ?>">Ganti email</a> &middot; <a class="lnk" href="<?= url('login.php') ?>">Kembali ke halaman masuk</a></p>
<?php require __DIR__ . '/includes/auth_bottom.php'; ?>
