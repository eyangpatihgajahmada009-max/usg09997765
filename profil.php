<?php
require __DIR__ . '/includes/init.php';
need_login('pelanggan');
$cu = user(); $uid = (int) $cu['id'];
$err = null; $tab = get('tab') === 'sandi' ? 'sandi' : 'data';

if (posted()) {
    try {
        if (post('aksi') === 'sandi') {
            $tab = 'sandi';
            if (kena_batas("sandi:$uid", 5, 15)) salah('Terlalu banyak percobaan. Coba lagi dalam 15 menit.');
            if (!password_verify((string) ($_POST['lama'] ?? ''), val('SELECT password FROM pengguna WHERE id_pengguna = ?', [$uid]))) { catat_percobaan("sandi:$uid"); salah('Kata sandi saat ini salah.'); }
            if ($e = cek_sandi((string) ($_POST['baru'] ?? ''))) salah($e);
            if ($_POST['baru'] !== ($_POST['baru2'] ?? '')) salah('Konfirmasi kata sandi baru tidak sama.');
            if ($_POST['baru'] === $_POST['lama']) salah('Kata sandi baru harus berbeda dari yang lama.');
            $hash = password_hash($_POST['baru'], PASSWORD_DEFAULT);
            q('UPDATE pengguna SET password = ?, wajib_ganti_sandi = 0 WHERE id_pengguna = ?', [$hash, $uid]);
            $_SESSION['stamp'] = substr(hash('sha256', $hash), 0, 20);
            catat('ganti_sandi', 'Kata sandi diganti');
            flash('Kata sandi berhasil diganti.'); go('profil.php?tab=sandi');
        }
        /* ---------- ganti email: baru berlaku setelah kode OTP dari email baru dikonfirmasi (REQ-01) ---------- */
        if (in_array(post('aksi'), ['email_konfirmasi', 'email_ulang', 'email_batal'], true)) {
            $baru_email = (string) val('SELECT email_baru FROM pengguna WHERE id_pengguna = ?', [$uid]);
            if ($baru_email === '') salah('Tidak ada perubahan email yang menunggu konfirmasi.');
            if (post('aksi') === 'email_batal') {
                q('UPDATE pengguna SET email_baru = NULL WHERE id_pengguna = ?', [$uid]); q("DELETE FROM kode_otp WHERE id_pengguna = ? AND tujuan = 'ganti_email'", [$uid]);
                flash('Perubahan email dibatalkan.', 'info'); go('profil.php');
            }
            if (post('aksi') === 'email_ulang') {
                if (($j = otp_jeda($uid, 'ganti_email')) > 0) salah("Tunggu $j detik sebelum meminta kode baru.");
                if (kena_batas("otp:ganti_email:$uid", 6, 60)) salah('Terlalu banyak permintaan kode. Silakan coba lagi dalam 1 jam.');
                catat_percobaan("otp:ganti_email:$uid");
                flash(otp_kirim($cu, 'ganti_email', $baru_email) ? 'Kode baru dikirim ke ' . $baru_email . '.' : 'Kode belum dapat dikirim karena gangguan email. Coba lagi beberapa saat lagi.', 'info');
                go('profil.php');
            }
            if ($e = otp_cek($uid, 'ganti_email', post('kode'))) salah($e);
            if (val('SELECT COUNT(*) FROM pengguna WHERE LOWER(email) = ? AND id_pengguna <> ?', [$baru_email, $uid])) { q('UPDATE pengguna SET email_baru = NULL WHERE id_pengguna = ?', [$uid]); salah('Email tersebut sudah dipakai akun lain.'); }
            $jenis = jenis_dari_email($baru_email);
            q('UPDATE pengguna SET email = ?, email_baru = NULL, email_terverifikasi = ?, jenis_pelanggan = ? WHERE id_pengguna = ?', [$baru_email, now(), $jenis, $uid]);
            catat('ganti_email', "Email diganti menjadi $baru_email ($jenis)");
            flash("Email berhasil diganti. Jenis pelanggan Anda: $jenis."); go('profil.php');
        }
        $nama = post('nama'); $email = mb_strtolower(post('email')); $telp = preg_replace('/[\s\-().]/', '', post('no_telp'));
        if (mb_strlen($nama) < 3 || mb_strlen($nama) > 100) salah('Nama lengkap harus 3-100 karakter.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) salah('Format email tidak valid.');
        if (!preg_match('/^(\+62|62|0)8\d{7,12}$/', $telp)) salah('Nomor HP tidak valid. Contoh: 081234567890.');
        $ganti_email = $email !== mb_strtolower($cu['email']);
        if ($ganti_email) {
            if ($e = cek_domain_pelanggan($email)) salah($e);
            if (val('SELECT COUNT(*) FROM pengguna WHERE LOWER(email) = ? AND id_pengguna <> ?', [$email, $uid])) salah('Email tersebut sudah dipakai akun lain.');
            if (otp_jeda($uid, 'ganti_email') > 0 || kena_batas("otp:ganti_email:$uid", 6, 60)) salah('Tunggu sebentar sebelum mengganti email lagi.');
        }
        $foto = $cu['foto'];
        $baru = simpan_gambar('foto', 'profil', 400);
        if ($baru) $foto = $baru; elseif (post('hapus_foto')) $foto = null;
        q('UPDATE pengguna SET nama = ?, no_telp = ?, alamat = ?, foto = ? WHERE id_pengguna = ?', [$nama, $telp, mb_substr(post('alamat'), 0, 400) ?: null, $foto, $uid]);
        if ($foto !== $cu['foto']) hapus_gambar($cu['foto']);
        if ($ganti_email) {
            q('UPDATE pengguna SET email_baru = ? WHERE id_pengguna = ?', [$email, $uid]);
            catat_percobaan("otp:ganti_email:$uid");
            $ok = otp_kirim($cu, 'ganti_email', $email);
            flash($ok ? "Profil disimpan. Kode konfirmasi dikirim ke $email; email baru berlaku setelah kode dimasukkan." : 'Profil disimpan, tetapi kode konfirmasi email baru belum terkirim. Tekan "Kirim ulang kode".', $ok ? 'ok' : 'err');
            go('profil.php#email-baru');
        }
        flash('Profil berhasil diperbarui.'); go('profil.php');
    } catch (RuntimeException $x) { $err = $x->getMessage(); }
}
$cu = $akun = row('SELECT * FROM pengguna WHERE id_pengguna = ?', [$uid]);   // $akun: header.php menimpa $cu dengan user()
$d = $_SERVER['REQUEST_METHOD'] === 'POST' && post('aksi') === '' ? ['nama' => post('nama'), 'email' => post('email'), 'no_telp' => post('no_telp'), 'alamat' => post('alamat')] + $cu : $cu;
$judul = 'Profil Akun'; $akun_aktif = 'profil'; $aktif = 'profil'; $noindex = true;
require __DIR__ . '/includes/header.php';
?>
<div class="wrap akun">
  <?php require __DIR__ . '/includes/side_akun.php'; ?>
  <div class="akun-main">
    <h1 class="sr"><?= $tab === 'sandi' ? 'Ganti Kata Sandi' : 'Profil Akun' ?></h1>
    <section class="box">
      <div class="tabs flat"><a class="tab <?= $tab === 'data' ? 'on' : '' ?>" href="<?= url('profil.php') ?>">Data Diri &amp; Alamat</a><a class="tab <?= $tab === 'sandi' ? 'on' : '' ?>" href="<?= url('profil.php?tab=sandi') ?>">Ganti Kata Sandi</a></div>
      <?= field_error($err) ?>
      <?php if ($tab === 'data' && $akun['email_baru']): ?>
      <div class="alert info big email-baru" id="email-baru"><?= icon('mail', 20) ?><div><b>Konfirmasi email baru</b>
        <p>Masukkan kode 6 digit yang dikirim ke <b><?= e($akun['email_baru']) ?></b>. Sampai dikonfirmasi, akun tetap memakai <?= e($akun['email']) ?>.</p>
        <form method="post" class="inl-form" novalidate><?= csrf() ?><input type="hidden" name="aksi" value="email_konfirmasi">
          <input class="input otp-in sm" name="kode" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code" required placeholder="______" aria-label="Kode konfirmasi">
          <button class="btn btn-p" type="submit">Konfirmasi</button></form>
        <div class="inl-form"><form method="post"><?= csrf() ?><input type="hidden" name="aksi" value="email_ulang"><button class="lnk linklike" type="submit" data-jeda="<?= otp_jeda($uid, 'ganti_email') ?>">Kirim ulang kode</button></form>
          <form method="post"><?= csrf() ?><input type="hidden" name="aksi" value="email_batal"><button class="lnk linklike" type="submit">Batalkan perubahan email</button></form></div></div></div>
      <?php endif; ?>
      <?php if ($tab === 'data'): ?>
      <form method="post" enctype="multipart/form-data" class="form prof" novalidate>
        <?= csrf() ?>
        <div class="prof-photo">
          <img class="av xl" id="prevFoto" src="<?= e(avatar($cu['foto'])) ?>" alt="Foto profil">
          <label class="btn btn-sm btn-o"><?= icon('camera', 15) ?> Pilih Foto<input type="file" name="foto" accept="image/jpeg,image/png,image/webp" hidden data-preview="#prevFoto" data-maks="2"></label>
          <?php if ($cu['foto']): ?><label class="chk inline"><input type="checkbox" name="hapus_foto" value="1"><span></span> Hapus foto</label><?php endif; ?>
          <small class="muted">JPG/PNG/WEBP, maks. 2 MB.</small>
        </div>
        <div class="prof-fields">
          <label class="fld"><span>Username</span><input class="input" value="<?= e($cu['username']) ?>" disabled></label>
          <label class="fld"><span>Nama Lengkap</span><input class="input" name="nama" value="<?= e($d['nama']) ?>" required maxlength="100"></label>
          <div class="row2">
            <label class="fld"><span>Email</span><input class="input" type="email" name="email" value="<?= e($d['email']) ?>" required maxlength="100"></label>
            <label class="fld"><span>Nomor HP</span><input class="input" type="tel" name="no_telp" value="<?= e($d['no_telp']) ?>" required maxlength="20"></label>
          </div>
          <label class="fld"><span>Jenis Pelanggan</span><input class="input" value="<?= e($akun['jenis_pelanggan'] ?: JENIS_PELANGGAN[1]) ?>" disabled><small class="hint">Ditentukan otomatis dari domain email (@<?= e(domain_sivitas()[0]) ?> = Sivitas Akademika UNUSA). Mengganti email memerlukan kode konfirmasi.</small></label>
          <label class="fld"><span>Alamat Pengiriman</span><textarea class="input" name="alamat" rows="3" maxlength="400" placeholder="Nama jalan, nomor rumah, kecamatan, kota, kode pos"><?= e($d['alamat']) ?></textarea></label>
          <button class="btn btn-p btn-lg" type="submit" data-once>Simpan Perubahan</button>
        </div>
      </form>
      <?php else: ?>
      <form method="post" class="form narrow" novalidate>
        <?= csrf() ?><input type="hidden" name="aksi" value="sandi">
        <label class="fld"><span>Kata Sandi Saat Ini</span><input class="input" type="password" name="lama" required autocomplete="current-password" maxlength="100"></label>
        <label class="fld"><span>Kata Sandi Baru</span><span class="pw"><input class="input" type="password" name="baru" required minlength="8" maxlength="72" autocomplete="new-password"><button type="button" class="pw-t" data-pw aria-label="Tampilkan kata sandi"><?= icon('eye', 18) ?></button></span><small class="hint">Minimal 8 karakter, kombinasi huruf dan angka.</small></label>
        <label class="fld"><span>Ulangi Kata Sandi Baru</span><input class="input" type="password" name="baru2" required maxlength="72" autocomplete="new-password"></label>
        <button class="btn btn-p btn-lg" type="submit" data-once>Ganti Kata Sandi</button>
      </form>
      <?php endif; ?>
    </section>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
