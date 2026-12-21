<?php
require dirname(__DIR__) . '/includes/init.php';
need_izin('akun');
const PER_HAL = 15;
$aku = (int) user()['id'];
$tab = get('tab') === 'pelanggan' ? 'pelanggan' : 'admin';

function superadmin_aktif(): int { return (int) val("SELECT COUNT(*) FROM pengguna p JOIN hak_akses h ON h.id_hak_akses = p.id_hak_akses WHERE h.kode = 'superadmin' AND p.status_akun = 'aktif'"); }

if (posted()) {
    $aksi = post('aksi'); $id = (int) post('id');
    try {
        [$pesan, $tipe, $foto] = transaksi(function () use ($aksi, $id, $aku) {
            $pesan = ''; $tipe = 'ok'; $foto = null;
            $t = $id ? row('SELECT p.*, h.kode AS role FROM pengguna p JOIN hak_akses h ON h.id_hak_akses = p.id_hak_akses WHERE p.id_pengguna = ?', [$id]) : null;
            if ($id && !$t) salah('Akun tidak ditemukan.');
            if ($aksi === 'simpan') {
                $nama = post('nama'); $email = mb_strtolower(post('email')); $telp = preg_replace('/[\s\-().]/', '', post('no_telp')); $pw = (string) ($_POST['password'] ?? '');
                $status = post('status') === 'nonaktif' ? 'nonaktif' : 'aktif';
                $role = $t['role'] ?? 'admin';
                if (!$t || $role !== 'pelanggan') $role = in_array(post('peran'), ['admin', 'superadmin'], true) ? post('peran') : ($t['role'] ?? 'admin');
                if (mb_strlen($nama) < 3 || mb_strlen($nama) > 100) salah('Nama lengkap harus 3 - 100 karakter.');
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) salah('Format email tidak valid.');
                if ($telp !== '' && !preg_match('/^(\+62|62|0)8\d{7,12}$/', $telp)) salah('Nomor HP tidak valid. Contoh: 081234567890.');
                if (val('SELECT COUNT(*) FROM pengguna WHERE LOWER(email) = ? AND id_pengguna <> ?', [$email, $id])) salah('Email tersebut sudah dipakai akun lain.');
                if (!$t && ($e = cek_sandi($pw))) salah($e);
                if ($t && $pw !== '' && ($e = cek_sandi($pw))) salah($e);
                if ($t && $id === $aku && ($status !== 'aktif' || $role !== $t['role'])) salah('Anda tidak dapat menonaktifkan akun sendiri atau mengubah peran sendiri.');
                if ($t) {
                    q('UPDATE pengguna SET nama = ?, email = ?, no_telp = ?, status_akun = ?, id_hak_akses = (SELECT id_hak_akses FROM hak_akses WHERE kode = ?)' . ($pw !== '' ? ', password = ?, wajib_ganti_sandi = 1' : '') . ' WHERE id_pengguna = ?',
                        [$nama, $email, $telp ?: null, $status, $role, ...($pw !== '' ? [password_hash($pw, PASSWORD_DEFAULT)] : []), $id]);
                    catat('akun_ubah', "$nama ($role, $status)"); $pesan = 'Data akun berhasil diperbarui.';
                } else {
                    q('INSERT INTO pengguna (id_hak_akses, nama, username, email, password, no_telp, status_akun, wajib_ganti_sandi) VALUES ((SELECT id_hak_akses FROM hak_akses WHERE kode = ?), ?,?,?,?,?,?,1)',
                        [$role, $nama, username_unik($email), $email, password_hash($pw, PASSWORD_DEFAULT), $telp ?: null, $status]);
                    catat('akun_tambah', "$nama ($role)"); $pesan = 'Akun berhasil dibuat. Pengguna wajib mengganti kata sandi saat masuk pertama kali.';
                }
            } elseif ($aksi === 'status') {
                if ($id === $aku) salah('Anda tidak dapat menonaktifkan akun sendiri.');
                $baru = $t['status_akun'] === 'aktif' ? 'nonaktif' : 'aktif';
                q('UPDATE pengguna SET status_akun = ? WHERE id_pengguna = ?', [$baru, $id]);
                catat('akun_status', $t['nama'] . " -> $baru"); [$pesan, $tipe] = [$baru === 'aktif' ? 'Akun diaktifkan kembali.' : 'Akun dinonaktifkan. Pengguna tidak dapat masuk lagi.', 'info'];
            } elseif ($aksi === 'reset') {
                $pw = 'Usg' . random_int(1000, 9999) . substr(bin2hex(random_bytes(3)), 0, 4);
                q('UPDATE pengguna SET password = ?, wajib_ganti_sandi = 1 WHERE id_pengguna = ?', [password_hash($pw, PASSWORD_DEFAULT), $id]);
                catat('akun_reset', $t['nama']); $_SESSION['sandi_baru'] = [$t['nama'], $pw]; $pesan = 'Kata sandi sementara dibuat.';
            } elseif ($aksi === 'hapus') {
                if ($id === $aku) salah('Anda tidak dapat menghapus akun sendiri.');
                try { q('DELETE FROM pengguna WHERE id_pengguna = ?', [$id]); }
                catch (PDOException) { salah('Akun ini memiliki riwayat transaksi atau penilaian sehingga tidak dapat dihapus. Nonaktifkan saja agar tidak bisa masuk.'); }
                catat('akun_hapus', $t['nama'] . ' (' . $t['role'] . ')'); $pesan = 'Akun dihapus.'; $foto = $t['foto'];
            }
            if (!superadmin_aktif()) salah('Minimal harus ada satu Super Admin yang aktif.');
            return [$pesan, $tipe, $foto];
        });
        flash($pesan, $tipe); hapus_gambar($foto);
    } catch (RuntimeException $x) { flash($x->getMessage(), 'err'); }
    back();
}

$cari = get('q'); $fs = get('status');
$w = [$tab === 'admin' ? "h.kode IN ('admin','superadmin')" : "h.kode = 'pelanggan'"]; $par = [];
if ($cari !== '') { $w[] = "(p.nama LIKE ? ESCAPE '!' OR p.email LIKE ? ESCAPE '!' OR p.username LIKE ? ESCAPE '!' OR p.no_telp LIKE ? ESCAPE '!')"; array_push($par, like($cari), like($cari), like($cari), like($cari)); }
if (in_array($fs, ['aktif', 'nonaktif'], true)) { $w[] = 'p.status_akun = ?'; $par[] = $fs; }
$where = implode(' AND ', $w);
$from = 'FROM pengguna p JOIN hak_akses h ON h.id_hak_akses = p.id_hak_akses';
$total = (int) val("SELECT COUNT(*) $from WHERE $where", $par);
$page = min(halaman(), max(1, (int) ceil($total / PER_HAL)));
$daftar = rows("SELECT p.*, h.kode AS role, h.nama_peran, (SELECT COUNT(*) FROM pesanan o WHERE o.id_pengguna = p.id_pengguna) AS pesanan $from WHERE $where ORDER BY h.kode DESC, p.nama LIMIT " . PER_HAL . ' OFFSET ' . (($page - 1) * PER_HAL), $par);
$jml = array_column(rows("SELECT CASE WHEN h.kode = 'pelanggan' THEN 'pelanggan' ELSE 'admin' END AS g, COUNT(*) AS n $from GROUP BY g"), 'n', 'g');

$sb = $_SESSION['sandi_baru'] ?? null; unset($_SESSION['sandi_baru']);
$judul = 'Kelola Pengguna'; $menu_aktif = 'akun';
require __DIR__ . '/_header.php';
?>
<?php if ($sb): ?><div class="alert info big" role="alert"><?= icon('lock', 20) ?><div><b>Kata sandi sementara untuk <?= e($sb[0]) ?></b><div class="pw-baru"><code id="pwBaru"><?= e($sb[1]) ?></code><button type="button" class="chip" data-copy="<?= e($sb[1]) ?>"><?= icon('copy', 13) ?> Salin</button></div>
  <small>Catat dan sampaikan langsung ke pengguna. Kata sandi ini hanya ditampilkan sekali dan wajib diganti saat ia masuk.</small></div></div><?php endif; ?>
<div class="tabs"><a class="tab <?= $tab === 'admin' ? 'on' : '' ?>" href="<?= url('admin/akun.php') ?>">Admin <b><?= (int) ($jml['admin'] ?? 0) ?></b></a><a class="tab <?= $tab === 'pelanggan' ? 'on' : '' ?>" href="<?= url('admin/akun.php?tab=pelanggan') ?>">Pelanggan <b><?= (int) ($jml['pelanggan'] ?? 0) ?></b></a></div>
<form class="toolbar card" method="get"><input type="hidden" name="tab" value="<?= $tab ?>">
  <div class="tb-search"><?= icon('search', 18) ?><input class="input" type="search" name="q" value="<?= e($cari) ?>" placeholder="Cari nama, email, username, atau no. HP..." aria-label="Cari pengguna"></div>
  <select class="input" name="status" aria-label="Status"><option value="">Semua status</option><option value="aktif" <?= $fs === 'aktif' ? 'selected' : '' ?>>Aktif</option><option value="nonaktif" <?= $fs === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option></select>
  <button class="btn btn-p" type="submit">Terapkan</button><?php if ($cari !== '' || $fs): ?><a class="btn" href="<?= url('admin/akun.php?tab=' . $tab) ?>">Reset</a><?php endif; ?>
  <?php if ($tab === 'admin' && can('akun', 'tambah')): ?><button class="btn btn-gold push" type="button" data-modal="akunModal" data-fill='{"id":0,"judul":"Tambah Akun Admin","nama":"","email":"","no_telp":"","peran":"admin","status":"aktif","password":""}'><?= icon('plus', 16) ?> Tambah Admin</button><?php endif; ?></form>
<section class="card">
  <?php if (!$daftar): ?><div class="empty"><?= icon('users', 48) ?><h3>Akun tidak ditemukan</h3></div><?php else: ?>
  <div class="table-wrap"><table class="tbl resp"><thead><tr><th>Pengguna</th><th>Kontak</th><th>Peran</th><th>Status</th><th>Terakhir Masuk</th><th class="r">Aksi</th></tr></thead><tbody>
  <?php foreach ($daftar as $u): $diri = (int) $u['id_pengguna'] === $aku; ?><tr>
    <td data-l="Pengguna"><div class="prod-cell"><img class="av" src="<?= e(avatar($u['foto'])) ?>" alt="" loading="lazy"><div><b><?= e($u['nama']) ?></b><?= $diri ? ' <span class="chip sm on">Anda</span>' : '' ?><div class="muted">@<?= e($u['username']) ?><?= $tab === 'pelanggan' ? ' &middot; ' . (int) $u['pesanan'] . ' pesanan' : '' ?></div></div></div></td>
    <td data-l="Kontak"><?= e($u['email']) ?><div class="muted"><?= e($u['no_telp'] ?: '-') ?></div></td>
    <td data-l="Peran"><span class="badge <?= $u['role'] === 'superadmin' ? 's-dikirim' : ($u['role'] === 'admin' ? 's-diproses' : 's-selesai') ?>"><?= e($u['nama_peran']) ?></span></td>
    <td data-l="Status"><span class="badge <?= $u['status_akun'] === 'aktif' ? 's-selesai' : 's-dibatalkan' ?>"><?= $u['status_akun'] === 'aktif' ? 'Aktif' : 'Nonaktif' ?></span></td>
    <td data-l="Terakhir masuk"><?= $u['login_terakhir'] ? waktu_lalu($u['login_terakhir']) : '<span class="muted">Belum pernah</span>' ?></td>
    <td class="r act" data-l="Aksi">
      <?php if (can('akun', 'ubah')): ?><button type="button" class="icon-btn" data-modal="akunModal" aria-label="Ubah" title="Ubah" data-fill='<?= e(json_encode(['id' => (int) $u['id_pengguna'], 'judul' => 'Ubah Akun', 'nama' => $u['nama'], 'email' => $u['email'], 'no_telp' => (string) $u['no_telp'], 'peran' => $u['role'], 'status' => $u['status_akun'], 'password' => ''], JSON_UNESCAPED_UNICODE)) ?>'><?= icon('edit', 18) ?></button>
        <?php if (!$diri): ?><form method="post" data-confirm="Buat kata sandi sementara baru untuk <?= e($u['nama']) ?>? Kata sandi lama tidak berlaku lagi."><?= csrf() ?><input type="hidden" name="aksi" value="reset"><input type="hidden" name="id" value="<?= $u['id_pengguna'] ?>"><button class="icon-btn" type="submit" aria-label="Reset kata sandi" title="Reset kata sandi"><?= icon('lock', 18) ?></button></form>
        <form method="post" data-confirm="<?= $u['status_akun'] === 'aktif' ? 'Nonaktifkan akun ' . e($u['nama']) . '? Ia tidak akan bisa masuk.' : 'Aktifkan kembali akun ' . e($u['nama']) . '?' ?>"><?= csrf() ?><input type="hidden" name="aksi" value="status"><input type="hidden" name="id" value="<?= $u['id_pengguna'] ?>"><button class="icon-btn" type="submit" aria-label="<?= $u['status_akun'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>" title="<?= $u['status_akun'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>"><?= icon($u['status_akun'] === 'aktif' ? 'ban' : 'refresh', 18) ?></button></form><?php endif; endif; ?>
      <?php if (can('akun', 'hapus') && !$diri): ?><form method="post" data-confirm="Hapus akun <?= e($u['nama']) ?> secara permanen? Akun yang punya riwayat transaksi tidak dapat dihapus."><?= csrf() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $u['id_pengguna'] ?>"><button class="icon-btn danger" type="submit" aria-label="Hapus" title="Hapus"><?= icon('trash', 18) ?></button></form><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?= pager($total, $page, PER_HAL) ?><?php endif; ?>
</section>
<div class="modal" id="akunModal" hidden role="dialog" aria-modal="true" aria-labelledby="akunJudul">
  <form class="modal-box" method="post" data-once autocomplete="off"><?= csrf() ?><input type="hidden" name="aksi" value="simpan"><input type="hidden" name="id" data-f="id" value="0">
    <button type="button" class="x" data-close aria-label="Tutup"><?= icon('x', 20) ?></button><h3 id="akunJudul" data-f="judul" data-t>Tambah Akun</h3>
    <div class="fld"><label for="aNama">Nama Lengkap</label><input class="input" id="aNama" name="nama" data-f="nama" required minlength="3" maxlength="100"></div>
    <div class="row2"><div class="fld"><label for="aEmail">Email</label><input class="input" id="aEmail" type="email" name="email" data-f="email" required maxlength="100"></div>
      <div class="fld"><label for="aTelp">No. HP <small>(opsional)</small></label><input class="input" id="aTelp" name="no_telp" data-f="no_telp" inputmode="tel" maxlength="20"></div></div>
    <div class="row2"><?php if ($tab === 'admin'): ?><div class="fld"><label for="aPeran">Peran</label><select class="input" id="aPeran" name="peran" data-f="peran"><option value="admin">Admin</option><option value="superadmin">Super Admin</option></select></div><?php endif; ?>
      <div class="fld"><label for="aStatus">Status</label><select class="input" id="aStatus" name="status" data-f="status"><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option></select></div></div>
    <div class="fld"><label for="aPw">Kata Sandi <small>(kosongkan saat mengubah bila tidak diganti)</small></label><div class="pw"><input class="input" id="aPw" type="password" name="password" data-f="password" autocomplete="new-password" maxlength="72"><button type="button" data-pw aria-label="Tampilkan kata sandi"><?= icon('eye', 18) ?></button></div>
      <p class="hint">Minimal 8 karakter, kombinasi huruf dan angka. Pengguna wajib menggantinya saat masuk.</p></div>
    <div class="modal-act"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-p" type="submit">Simpan</button></div>
  </form>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
