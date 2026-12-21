<?php
require dirname(__DIR__) . '/includes/init.php';
need_izin('log');
const PER_HAL = 25;
$grup_aksi = ['' => 'Semua aktivitas', 'login' => 'Masuk / keluar', 'produk' => 'Produk', 'pesanan' => 'Pesanan', 'validasi' => 'Validasi', 'laporan' => 'Laporan', 'akun' => 'Akun', 'hak_akses' => 'Hak akses', 'pengaturan' => 'Pengaturan'];
$cari = get('q'); $aksi = get('aksi');
$w = ['1=1']; $par = [];
if ($cari !== '') { $w[] = "(l.detail LIKE ? ESCAPE '!' OR u.nama LIKE ? ESCAPE '!' OR l.ip LIKE ? ESCAPE '!')"; array_push($par, like($cari), like($cari), like($cari)); }
if ($aksi === 'login') $w[] = "l.aksi IN ('login', 'logout')";
elseif (isset($grup_aksi[$aksi]) && $aksi !== '') { $w[] = 'l.aksi LIKE ?'; $par[] = $aksi . '%'; }
$where = implode(' AND ', $w);
$total = (int) val("SELECT COUNT(*) FROM log_aktivitas l LEFT JOIN pengguna u ON u.id_pengguna = l.id_pengguna WHERE $where", $par);
$page = min(halaman(), max(1, (int) ceil($total / PER_HAL)));
$daftar = rows("SELECT l.*, u.nama FROM log_aktivitas l LEFT JOIN pengguna u ON u.id_pengguna = l.id_pengguna WHERE $where ORDER BY l.waktu DESC, l.id DESC LIMIT " . PER_HAL . ' OFFSET ' . (($page - 1) * PER_HAL), $par);
$judul = 'Log Aktivitas'; $menu_aktif = 'log';
require __DIR__ . '/_header.php';
?>
<form class="toolbar card" method="get">
  <div class="tb-search"><?= icon('search', 18) ?><input class="input" type="search" name="q" value="<?= e($cari) ?>" placeholder="Cari pengguna, detail, atau alamat IP..." aria-label="Cari log"></div>
  <select class="input" name="aksi" aria-label="Jenis aktivitas"><?php foreach ($grup_aksi as $k => $t): ?><option value="<?= $k ?>" <?= $aksi === $k ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select>
  <button class="btn btn-p" type="submit">Terapkan</button><?php if ($cari !== '' || $aksi !== ''): ?><a class="btn" href="<?= url('admin/log.php') ?>">Reset</a><?php endif; ?></form>
<section class="card"><?php if (!$daftar): ?><div class="empty"><?= icon('list', 48) ?><h3>Belum ada aktivitas</h3></div><?php else: ?>
  <div class="table-wrap"><table class="tbl resp"><thead><tr><th>Waktu</th><th>Pengguna</th><th>Aktivitas</th><th>Detail</th><th>IP</th></tr></thead><tbody>
  <?php foreach ($daftar as $l): ?><tr><td data-l="Waktu"><?= tgl($l['waktu'], true) ?></td><td data-l="Pengguna"><?= e($l['nama'] ?: 'Sistem / tamu') ?></td><td data-l="Aktivitas"><code class="aksi"><?= e($l['aksi']) ?></code></td><td data-l="Detail" class="wrap"><?= e($l['detail']) ?></td><td data-l="IP" class="muted"><?= e($l['ip']) ?></td></tr><?php endforeach; ?></tbody></table></div>
  <?= pager($total, $page, PER_HAL) ?><?php endif; ?></section>
<?php require __DIR__ . '/_footer.php'; ?>
