<?php
require dirname(__DIR__) . '/includes/init.php';
need_login('admin', 'superadmin');
$cu = user(); $uid = (int) $cu['id']; $err = $err2 = null;

if (posted()) {
    try {
        if (post('aksi') === 'sandi') {
            if (kena_batas("sandi:$uid", 5, 15)) salah('Terlalu banyak percobaan. Coba lagi dalam 15 menit.');
            if (!password_verify((string) ($_POST['lama'] ?? ''), val('SELECT password FROM pengguna WHERE id_pengguna = ?', [$uid]))) { catat_percobaan("sandi:$uid"); salah('Kata sandi saat ini salah.'); }
            if ($e = cek_sandi((string) ($_POST['baru'] ?? ''))) salah($e);
            if ($_POST['baru'] !== ($_POST['baru2'] ?? '')) salah('Konfirmasi kata sandi baru tidak sama.');
            if ($_POST['baru'] === $_POST['lama']) salah('Kata sandi baru harus berbeda dari yang lama.');
            $hash = password_hash($_POST['baru'], PASSWORD_DEFAULT);
            q('UPDATE pengguna SET password = ?, wajib_ganti_sandi = 0 WHERE id_pengguna = ?', [$hash, $uid]);
            $_SESSION['stamp'] = substr(hash('sha256', $hash), 0, 20);
            catat('ganti_sandi', 'Kata sandi diganti'); flash('Kata sandi berhasil diganti.'); go('admin/profil.php');
        }
        $nama = post('nama'); $email = mb_strtolower(post('email')); $telp = preg_replace('/[\s\-().]/', '', post('no_telp'));
        if (mb_strlen($nama) < 3 || mb_strlen($nama) > 100) salah('Nama lengkap harus 3 - 100 karakter.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) salah('Format email tidak valid.');
        if ($telp !== '' && !preg_match('/^(\+62|62|0)8\d{7,12}$/', $telp)) salah('Nomor HP tidak valid. Contoh: 081234567890.');
        if (val('SELECT COUNT(*) FROM pengguna WHERE LOWER(email) = ? AND id_pengguna <> ?', [$email, $uid])) salah('Email tersebut sudah dipakai akun lain.');
        $foto = $cu['foto']; $baru = simpan_gambar('foto', 'profil', 400);
        if ($baru) $foto = $baru; elseif (post('hapus_foto')) $foto = null;
        q('UPDATE pengguna SET nama = ?, email = ?, no_telp = ?, foto = ? WHERE id_pengguna = ?', [$nama, $email, $telp ?: null, $foto, $uid]);
        if ($foto !== $cu['foto']) hapus_gambar($cu['foto']);
        flash('Profil berhasil diperbarui.'); go('admin/profil.php');
    } catch (RuntimeException $x) { if (post('aksi') === 'sandi') $err2 = $x->getMessage(); else $err = $x->getMessage(); }
}
$d = $_SERVER['REQUEST_METHOD'] === 'POST' && post('aksi') !== 'sandi' ? ['nama' => post('nama'), 'email' => post('email'), 'no_telp' => post('no_telp')] + $cu : $cu;
$judul = 'Profil Saya'; $menu_aktif = '';
require __DIR__ . '/_header.php';
?>
<div class="grid2">
  <section class="card form-card"><div class="card-h"><h2>Data Akun</h2></div><?= field_error($err) ?>
    <form method="post" enctype="multipart/form-data" data-once><?= csrf() ?><input type="hidden" name="aksi" value="data">
      <div class="avatar-edit"><img id="prevFoto" src="<?= e(avatar($cu['foto'])) ?>" alt="Foto profil" class="av lg"><div><label class="btn btn-sm btn-o"><?= icon('camera', 15) ?> Pilih Foto<input type="file" name="foto" accept="image/jpeg,image/png,image/webp" hidden data-preview="#prevFoto"></label>
        <?php if ($cu['foto']): ?><label class="chk"><input type="checkbox" name="hapus_foto" value="1"><span>Hapus foto</span></label><?php endif; ?></div></div>
      <div class="fld"><label for="nama">Nama Lengkap</label><input class="input" id="nama" name="nama" value="<?= e($d['nama']) ?>" required minlength="3" maxlength="100"></div>
      <div class="row2"><div class="fld"><label for="email">Email</label><input class="input" id="email" type="email" name="email" value="<?= e($d['email']) ?>" required maxlength="100"></div>
        <div class="fld"><label for="telp">No. HP</label><input class="input" id="telp" name="no_telp" value="<?= e($d['no_telp']) ?>" inputmode="tel" maxlength="20"></div></div>
      <div class="fld"><label>Username &amp; Peran</label><div class="ro"><?= e($cu['username']) ?> &middot; <?= $cu['role'] === 'superadmin' ? 'Super Admin' : 'Admin' ?></div></div>
      <div class="form-act"><button class="btn btn-p" type="submit"><?= icon('check', 16) ?> Simpan Perubahan</button></div></form></section>
  <section class="card form-card"><div class="card-h"><h2>Ganti Kata Sandi</h2></div><?= field_error($err2) ?>
    <?php if ($cu['wajib_ganti_sandi']): ?><div class="alert info"><?= icon('info', 18) ?><span>Demi keamanan, ganti kata sandi sementara Anda dengan yang baru.</span></div><?php endif; ?>
    <form method="post" data-once autocomplete="off"><?= csrf() ?><input type="hidden" name="aksi" value="sandi">
      <div class="fld"><label for="lama">Kata Sandi Saat Ini</label><div class="pw"><input class="input" id="lama" type="password" name="lama" required autocomplete="current-password"><button type="button" data-pw aria-label="Tampilkan kata sandi"><?= icon('eye', 18) ?></button></div></div>
      <div class="fld"><label for="baru">Kata Sandi Baru</label><div class="pw"><input class="input" id="baru" type="password" name="baru" required minlength="8" maxlength="72" autocomplete="new-password"><button type="button" data-pw aria-label="Tampilkan kata sandi"><?= icon('eye', 18) ?></button></div><p class="hint">Minimal 8 karakter, kombinasi huruf dan angka.</p></div>
      <div class="fld"><label for="baru2">Ulangi Kata Sandi Baru</label><div class="pw"><input class="input" id="baru2" type="password" name="baru2" required autocomplete="new-password"><button type="button" data-pw aria-label="Tampilkan kata sandi"><?= icon('eye', 18) ?></button></div></div>
      <div class="form-act"><button class="btn btn-p" type="submit"><?= icon('lock', 16) ?> Ganti Kata Sandi</button></div></form></section>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
