<?php
/**
 * Lupa kata sandi, langkah 1: minta kode OTP ke email (REQ-10).
 * Kode 6 digit dikirim lewat SMTP; langkah 2 (masukkan kode + sandi baru) ada di reset_sandi.php.
 * Respons sama untuk email terdaftar maupun tidak, agar orang lain tidak bisa menebak email yang terdaftar.
 */
require __DIR__ . '/includes/init.php';
if (user()) go('');
$err = null;
if (posted()) {
    $email = mb_strtolower(post('email'));
    try {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) salah('Masukkan alamat email yang valid.');
        if (kena_batas('lupa:ip:' . ip(), 10, 60) || kena_batas('lupa:e:' . $email, 5, 60)) salah('Terlalu banyak permintaan. Silakan coba lagi dalam 1 jam.');
        catat_percobaan('lupa:ip:' . ip()); catat_percobaan('lupa:e:' . $email);
        $u = row("SELECT id_pengguna, nama, email FROM pengguna WHERE LOWER(email) = ? AND status_akun = 'aktif'", [$email]);
        if ($u && otp_jeda((int) $u['id_pengguna'], 'reset') === 0) otp_kirim($u, 'reset');      // dalam masa jeda: kode sebelumnya masih berlaku
        $_SESSION['reset'] = ['email' => $email, 'mulai' => time()];
        flash('Jika email tersebut terdaftar, kode 6 digit sudah dikirim. Periksa kotak masuk dan folder spam/promosi.', 'info');
        go('reset_sandi.php');
    } catch (RuntimeException $x) { $err = $x->getMessage(); }
}
$judul = 'Lupa Kata Sandi';
$sub = 'Masukkan email akun Anda. Kami akan mengirim kode 6 digit untuk membuat kata sandi baru.';
require __DIR__ . '/includes/auth_top.php';
?>
      <?= field_error($err) ?>
      <form method="post" class="form" novalidate data-once>
        <?= csrf() ?>
        <label class="fld"><span>Email</span><input class="input" type="email" name="email" value="<?= e(post('email') ?: ($_SESSION['reset']['email'] ?? '')) ?>" required autofocus maxlength="100" autocomplete="email" placeholder="mis. nama@unusa.ac.id"></label>
        <button class="btn btn-p btn-lg btn-block" type="submit">Kirim Kode</button>
      </form>
      <p class="alt"><a class="lnk" href="<?= url('login.php') ?>">Kembali ke halaman masuk</a></p>
<?php require __DIR__ . '/includes/auth_bottom.php'; ?>
