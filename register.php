<?php
/**
 * Pendaftaran pelanggan (REQ-01):
 *  - Jenis pelanggan TIDAK lagi dipilih manual, tetapi ditentukan dari domain email:
 *    @unusa.ac.id (termasuk subdomain) = Sivitas Akademika UNUSA, @gmail.com = Umum (daftar domain diatur di Admin > Pengaturan).
 *  - Setelah mendaftar, akun wajib diverifikasi dengan kode OTP yang dikirim ke email sebelum bisa dipakai.
 */
require __DIR__ . '/includes/init.php';
if (user()) go('');
$next = aman_next(get('next') ?: post('next'));
$err = null;
$f = ['nama' => post('nama'), 'email' => post('email'), 'no_telp' => post('no_telp')];

if (posted()) {
    try {
        if (post('website') !== '') { flash('Akun berhasil dibuat. Periksa email Anda untuk kode verifikasi.'); go('login.php'); }       // jebakan bot (kolom tersembunyi)
        if (kena_batas('daftar:' . ip(), 8, 60)) salah('Terlalu banyak pendaftaran dari jaringan Anda. Coba lagi nanti.');
        $email = mb_strtolower($f['email']);
        $telp = preg_replace('/[\s\-().]/', '', $f['no_telp']);
        if (mb_strlen($f['nama']) < 3 || mb_strlen($f['nama']) > 100) salah('Nama lengkap harus 3-100 karakter.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) salah('Format email tidak valid.');
        if ($e = cek_domain_pelanggan($email)) salah($e);
        if (!preg_match('/^(\+62|62|0)8\d{7,12}$/', $telp)) salah('Nomor HP tidak valid. Contoh: 081234567890.');
        if ($e = cek_sandi((string) ($_POST['password'] ?? ''))) salah($e);
        if (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) salah('Konfirmasi kata sandi tidak sama.');
        $jenis = jenis_dari_email($email);
        $hash = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $ada = row('SELECT p.id_pengguna, p.email_terverifikasi, h.kode AS role FROM pengguna p JOIN hak_akses h ON h.id_hak_akses = p.id_hak_akses WHERE LOWER(p.email) = ?', [$email]);
        if ($ada && ($ada['email_terverifikasi'] || $ada['role'] !== 'pelanggan')) salah('Email tersebut sudah terdaftar. Silakan masuk atau gunakan fitur Lupa Kata Sandi.');
        if ($ada) {        // pendaftaran sebelumnya belum diverifikasi: timpa datanya, pemilik email dibuktikan lewat kode OTP
            $uid = (int) $ada['id_pengguna'];
            q('UPDATE pengguna SET nama = ?, password = ?, no_telp = ?, jenis_pelanggan = ? WHERE id_pengguna = ?', [$f['nama'], $hash, $telp, $jenis, $uid]);
            $username = (string) val('SELECT username FROM pengguna WHERE id_pengguna = ?', [$uid]);
        } else {
            $username = username_unik($email);
            q('INSERT INTO pengguna (id_hak_akses, nama, username, email, email_terverifikasi, password, no_telp, jenis_pelanggan) VALUES ((SELECT id_hak_akses FROM hak_akses WHERE kode = ?), ?,?,?,NULL,?,?,?)',
                ['pelanggan', $f['nama'], $username, $email, $hash, $telp, $jenis]);
            $uid = (int) db()->lastInsertId();
        }
        catat_percobaan('daftar:' . ip());
        catat('daftar', "Akun pelanggan baru: $username ($jenis), menunggu verifikasi email", $uid);
        $_SESSION['verif_uid'] = $uid;
        $_SESSION['verif_next'] = $next;
        $terkirim = otp_jeda($uid, 'verifikasi') > 0 || otp_kirim(['id_pengguna' => $uid, 'nama' => $f['nama'], 'email' => $email], 'verifikasi');
        flash($terkirim ? 'Akun dibuat! Masukkan kode verifikasi yang kami kirim ke ' . samar_email($email) . '.' : 'Akun dibuat, tetapi kode verifikasi belum terkirim karena gangguan email. Tekan "Kirim ulang kode" beberapa saat lagi.', $terkirim ? 'ok' : 'err');
        go('verifikasi_email.php');
    } catch (RuntimeException $x) { $err = $x->getMessage(); }
}
$judul = 'Daftar Akun';
$sub = 'Buat akun Pelanggan untuk mulai berbelanja.';
$lebar = 480;
require __DIR__ . '/includes/auth_top.php';
?>
      <?= field_error($err) ?>
      <form method="post" class="form" novalidate data-once>
        <?= csrf() ?><input type="hidden" name="next" value="<?= e($next) ?>">
        <input type="text" name="website" value="" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
        <label class="fld"><span>Nama Lengkap</span><input class="input" name="nama" value="<?= e($f['nama']) ?>" required maxlength="100" autocomplete="name" autofocus></label>
        <div class="row2">
          <label class="fld"><span>Email</span><input class="input" type="email" name="email" value="<?= e($f['email']) ?>" required maxlength="100" autocomplete="email"
            data-jenis-email data-sivitas="<?= e(implode(',', domain_sivitas())) ?>" data-umum="<?= e(implode(',', domain_umum())) ?>" aria-describedby="jenisInfo"></label>
          <label class="fld"><span>Nomor HP</span><input class="input" type="tel" name="no_telp" value="<?= e($f['no_telp']) ?>" required maxlength="20" autocomplete="tel" placeholder="081234567890"></label>
        </div>
        <p class="hint jenis-info" id="jenisInfo"><?= e(info_domain_pelanggan()) ?></p>
        <div class="row2">
          <label class="fld"><span>Kata Sandi</span><span class="pw"><input class="input" type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password"><button type="button" class="pw-t" data-pw aria-label="Tampilkan kata sandi"><?= icon('eye', 18) ?></button></span><small class="hint">Minimal 8 karakter, kombinasi huruf dan angka.</small></label>
          <label class="fld"><span>Ulangi Kata Sandi</span><input class="input" type="password" name="password2" required maxlength="72" autocomplete="new-password"></label>
        </div>
        <button class="btn btn-p btn-lg btn-block" type="submit">Daftar</button>
      </form>
      <p class="alt">Sudah punya akun? <a class="lnk" href="<?= url('login.php' . ($next ? '?next=' . urlencode($next) : '')) ?>">Masuk</a></p>
<?php require __DIR__ . '/includes/auth_bottom.php'; ?>
