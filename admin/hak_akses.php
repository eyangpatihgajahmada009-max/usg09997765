<?php
require dirname(__DIR__) . '/includes/init.php';
need_izin('hak_akses');
const AKSI = ['lihat' => 'Lihat', 'tambah' => 'Tambah', 'ubah' => 'Ubah', 'hapus' => 'Hapus'];
$menu = array_filter(MENU, fn($m, $k) => $k !== 'dashboard' && !$m[3], ARRAY_FILTER_USE_BOTH);   // menu yang boleh diatur; menu khusus Super Admin tidak dapat diberikan

if (posted()) {
    need_izin('hak_akses', 'ubah');
    $izin = ['dashboard' => ['lihat']];
    foreach ($menu as $k => $m) {
        $pilih = array_values(array_filter(array_keys(AKSI), fn($a) => in_array($a, $m[2], true) && in_array($a, array_filter((array) ($_POST['izin'][$k] ?? []), 'is_string'), true)));
        if ($pilih && !in_array('lihat', $pilih, true)) array_unshift($pilih, 'lihat');            // hak mengubah selalu butuh hak melihat
        if ($pilih) $izin[$k] = $pilih;
    }
    q("UPDATE hak_akses SET daftar_izin = ? WHERE kode = 'admin'", [json_encode($izin)]);
    catat('hak_akses_ubah', json_encode($izin));
    flash('Hak akses Admin berhasil disimpan. Berlaku langsung pada permintaan berikutnya.');
    back();
}

$izin = json_decode((string) val("SELECT daftar_izin FROM hak_akses WHERE kode = 'admin'"), true) ?: [];
$jml_admin = (int) val("SELECT COUNT(*) FROM pengguna p JOIN hak_akses h ON h.id_hak_akses = p.id_hak_akses WHERE h.kode = 'admin' AND p.status_akun = 'aktif'");
$judul = 'Hak Akses'; $menu_aktif = 'hak_akses';
require __DIR__ . '/_header.php';
?>
<div class="alert info"><?= icon('info', 18) ?><span>Atur apa saja yang boleh dilakukan akun berperan <b>Admin</b> (<?= $jml_admin ?> akun aktif). <b>Super Admin</b> selalu memiliki seluruh hak akses; menu Kelola Pengguna dan Hak Akses hanya untuk Super Admin.</span></div>
<form class="card" method="post" data-once><?= csrf() ?>
  <div class="table-wrap"><table class="tbl matrix"><thead><tr><th>Menu</th>
    <?php foreach (AKSI as $a => $t): ?><th class="c"><label class="chk"><input type="checkbox" data-colall="<?= $a ?>" aria-label="Pilih semua <?= e($t) ?>"><span><?= $t ?></span></label></th><?php endforeach; ?></tr></thead><tbody>
    <tr class="fixed"><td><span class="mrow"><?= icon(MENU['dashboard'][1], 18) ?><?= e(MENU['dashboard'][0]) ?></span></td><td class="c"><label class="cellchk"><input type="checkbox" checked disabled aria-label="Dashboard: lihat"></label></td><td class="c muted">&ndash;</td><td class="c muted">&ndash;</td><td class="c muted">&ndash;</td></tr>
    <?php foreach ($menu as $k => $m): ?><tr><td><span class="mrow"><?= icon($m[1], 18) ?><?= e($m[0]) ?></span></td>
      <?php foreach (AKSI as $a => $t): ?><td class="c"><?php if (in_array($a, $m[2], true)): ?><label class="cellchk"><input type="checkbox" name="izin[<?= $k ?>][]" value="<?= $a ?>" data-col="<?= $a ?>" aria-label="<?= e($m[0] . ': ' . $t) ?>" <?= in_array($a, $izin[$k] ?? [], true) ? 'checked' : '' ?>></label><?php else: ?><span class="muted">&ndash;</span><?php endif; ?></td><?php endforeach; ?></tr><?php endforeach; ?>
  </tbody></table></div>
  <div class="form-act"><p class="hint">Memberi hak Tambah / Ubah / Hapus otomatis ikut memberi hak Lihat.</p><button class="btn btn-p" type="submit"><?= icon('check', 16) ?> Simpan Hak Akses</button></div>
</form>
<?php require __DIR__ . '/_footer.php'; ?>
