<?php
/**
 * Masuk. Aturan blokir (REQ-02): setelah LOGIN_MAKS_GAGAL (5) kali salah kata sandi untuk satu akun, akun dikunci
 * sementara LOGIN_BLOKIR_MENIT (15) menit sejak kegagalan terakhir. Satu alamat IP diblokir 15 menit setelah
 * LOGIN_MAKS_IP (20) kali gagal (untuk menahan percobaan ke banyak akun). Nilai diatur di config.php.
 * Blokir akun terbuka otomatis setelah waktunya habis, atau setelah pemilik mengatur ulang kata sandi lewat email.
 */
require __DIR__ . '/includes/init.php';
if (user()) go(is_admin() ? 'admin/' : '');
$next = aman_next(get('next') ?: post('next'));
$err = null;

if (posted()) {
    $id = mb_strtolower(post('login'));
    $p = $id === '' ? null : row('SELECT p.*, h.kode AS role FROM pengguna p JOIN hak_akses h ON h.id_hak_akses = p.id_hak_akses WHERE LOWER(p.username) = ? OR LOWER(p.email) = ?', [$id, $id]);
    $k_ip = 'login:ip:' . ip();
    $k_user = 'login:u:' . ($p ? (int) $p['id_pengguna'] : substr($id, 0, 80));      // dihitung per akun, bukan per teks (username & email akun yang sama berbagi jatah)
    if ($s = sisa_blokir($k_user, LOGIN_MAKS_GAGAL, LOGIN_BLOKIR_MENIT)) {
        $err = 'Akun dikunci sementara karena ' . LOGIN_MAKS_GAGAL . ' kali salah kata sandi. Coba lagi dalam ' . teks_menit($s) . ', atau atur ulang lewat "Lupa kata sandi?".';
    } elseif ($s = sisa_blokir($k_ip, LOGIN_MAKS_IP, LOGIN_BLOKIR_MENIT)) {
        $err = 'Terlalu banyak percobaan masuk dari jaringan Anda. Coba lagi dalam ' . teks_menit($s) . '.';
    } else {
        $cocok = password_verify((string) ($_POST['password'] ?? ''), $p['password'] ?? '$2y$10$sMDXp12M3c2yj5Zd0me9IesESfBEVZKAEZJfuzG2c7dk4jmwzb5K2') && $p;   // hash tiruan menjaga waktu respons sama
        if (!$cocok) {
            catat_percobaan($k_ip); catat_percobaan($k_user);
            $sisa = LOGIN_MAKS_GAGAL - jumlah_gagal($k_user, LOGIN_BLOKIR_MENIT);
            if ($sisa <= 0) {
                catat('login_diblokir', 'Akun dikunci ' . LOGIN_BLOKIR_MENIT . ' menit setelah ' . LOGIN_MAKS_GAGAL . ' kali gagal: ' . ($p ? '@' . $p['username'] : mb_substr($id, 0, 60)), $p ? (int) $p['id_pengguna'] : null);
                $err = 'Kata sandi salah ' . LOGIN_MAKS_GAGAL . ' kali. Akun dikunci sementara selama ' . LOGIN_BLOKIR_MENIT . ' menit.';
            } else {
                $err = 'Username/email atau kata sandi salah. Sisa ' . $sisa . ' kali percobaan sebelum akun dikunci ' . LOGIN_BLOKIR_MENIT . ' menit.';
            }
        } elseif ($p['status_akun'] !== 'aktif') {
            $err = 'Akun Anda sedang dinonaktifkan. Silakan hubungi admin galeri.';
        } else {
            q('DELETE FROM percobaan WHERE kunci = ?', [$k_user]);
            if (password_needs_rehash($p['password'], PASSWORD_DEFAULT)) {      // mis. PHP 8.4 menaikkan cost bcrypt: perbarui hash, lalu pakai hash baru agar cap sesi tetap cocok
                $p['password'] = password_hash((string) $_POST['password'], PASSWORD_DEFAULT);
                q('UPDATE pengguna SET password = ? WHERE id_pengguna = ?', [$p['password'], $p['id_pengguna']]);
            }
            if ($p['role'] === 'pelanggan' && !$p['email_terverifikasi']) {      // REQ-01: email belum diverifikasi -> minta kode dulu
                $_SESSION['verif_uid'] = (int) $p['id_pengguna']; $_SESSION['verif_next'] = $next;
                $kirim = otp_jeda((int) $p['id_pengguna'], 'verifikasi') === 0 && !kena_batas('otp:verifikasi:' . $p['id_pengguna'], 6, 60);
                if ($kirim) { catat_percobaan('otp:verifikasi:' . $p['id_pengguna']); otp_kirim($p, 'verifikasi'); }
                flash('Email akun Anda belum diverifikasi. ' . ($kirim ? 'Kode verifikasi baru sudah dikirim ke ' . samar_email($p['email']) . '.' : 'Masukkan kode yang sudah dikirim ke email Anda.'), 'info');
                go('verifikasi_email.php');
            }
            masuk($p);
            catat('login', 'Masuk sebagai ' . $p['role'], (int) $p['id_pengguna']);
            flash('Selamat datang, ' . strtok($p['nama'], ' ') . '!');
            go($p['role'] === 'pelanggan' ? ($next ?: BASE) : (str_starts_with($next, BASE . 'admin/') ? $next : 'admin/'));
        }
    }
}
$judul = 'Masuk';
$sub = 'Masuk ke akun Pelanggan, Admin, atau Super Admin.';
require __DIR__ . '/includes/auth_top.php';
?>
      <?= field_error($err) ?>
      <form method="post" class="form" novalidate>
        <?= csrf() ?><input type="hidden" name="next" value="<?= e($next) ?>">
        <label class="fld"><span>Username atau Email</span>
          <input class="input" name="login" value="<?= e(post('login')) ?>" required autofocus autocomplete="username" maxlength="100" placeholder="mis. ahmad atau ahmad@email.com"></label>
        <label class="fld"><span>Kata Sandi <a class="lnk r" href="<?= url('lupa_sandi.php') ?>">Lupa kata sandi?</a></span>
          <span class="pw"><input class="input" type="password" name="password" required autocomplete="current-password" maxlength="100" placeholder="Masukkan kata sandi"><button type="button" class="pw-t" data-pw aria-label="Tampilkan kata sandi"><?= icon('eye', 18) ?></button></span></label>
        <button class="btn btn-p btn-lg btn-block" type="submit">Masuk</button>
      </form>
      <p class="alt">Belum punya akun? <a class="lnk" href="<?= url('register.php' . ($next ? '?next=' . urlencode($next) : '')) ?>">Daftar sekarang</a></p>
<?php require __DIR__ . '/includes/auth_bottom.php'; ?>
