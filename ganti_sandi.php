<?php
require __DIR__ . '/includes/init.php';
need_login();
$cu = user(); $err = null;
if (posted()) {
    try {
        if (kena_batas("sandi:{$cu['id']}", 5, 15)) salah('Terlalu banyak percobaan. Coba lagi dalam 15 menit.');
        $lama = row('SELECT password FROM pengguna WHERE id_pengguna = ?', [$cu['id']])['password'];
        if (!password_verify((string) ($_POST['lama'] ?? ''), $lama)) { catat_percobaan("sandi:{$cu['id']}"); salah('Kata sandi saat ini salah.'); }
        if ($e = cek_sandi((string) ($_POST['baru'] ?? ''))) salah($e);
        if ($_POST['baru'] !== ($_POST['baru2'] ?? '')) salah('Konfirmasi kata sandi baru tidak sama.');
        if ($_POST['baru'] === $_POST['lama']) salah('Kata sandi baru harus berbeda dari yang lama.');
        $hash = password_hash($_POST['baru'], PASSWORD_DEFAULT);
        q('UPDATE pengguna SET password = ?, wajib_ganti_sandi = 0 WHERE id_pengguna = ?', [$hash, $cu['id']]);
        $_SESSION['stamp'] = substr(hash('sha256', $hash), 0, 20);
        catat('ganti_sandi', 'Kata sandi diganti');
        flash('Kata sandi berhasil diganti.');
        go(is_admin() ? 'admin/' : '');
    } catch (RuntimeException $x) { $err = $x->getMessage(); }
}
$judul = 'Ganti Kata Sandi';
$sub = $cu['wajib_ganti_sandi'] ? 'Untuk keamanan, ganti kata sandi bawaan sebelum melanjutkan.' : 'Gunakan kata sandi yang kuat dan belum pernah dipakai di tempat lain.';
require __DIR__ . '/includes/auth_top.php';
?>
      <?= field_error($err) ?>
      <form method="post" class="form" novalidate>
        <?= csrf() ?>
        <label class="fld"><span>Kata Sandi Saat Ini</span><input class="input" type="password" name="lama" required autocomplete="current-password" autofocus maxlength="100"></label>
        <label class="fld"><span>Kata Sandi Baru</span><span class="pw"><input class="input" type="password" name="baru" required minlength="8" maxlength="72" autocomplete="new-password"><button type="button" class="pw-t" data-pw aria-label="Tampilkan kata sandi"><?= icon('eye', 18) ?></button></span><small class="hint">Minimal 8 karakter, kombinasi huruf dan angka.</small></label>
        <label class="fld"><span>Ulangi Kata Sandi Baru</span><input class="input" type="password" name="baru2" required maxlength="72" autocomplete="new-password"></label>
        <button class="btn btn-p btn-lg btn-block" type="submit">Simpan Kata Sandi</button>
      </form>
      <form method="post" action="<?= url('logout.php') ?>" class="alt"><?= csrf() ?><button class="lnk linklike" type="submit">Keluar</button></form>
<?php require __DIR__ . '/includes/auth_bottom.php'; ?>
