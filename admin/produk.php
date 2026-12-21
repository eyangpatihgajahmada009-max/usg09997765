<?php
require dirname(__DIR__) . '/includes/init.php';
need_izin('produk');
const PER_HAL = 15;
$kat = rows('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori');
$err = null; $f = null;

function angka(string $s, int $min, int $maks, string $pesan): int
{
    $n = preg_replace('/\D/', '', $s);
    if ($n === '' || strlen($n) > 10 || (int) $n < $min || (int) $n > $maks) salah($pesan);
    return (int) $n;
}
function skalar($v): string { return is_scalar($v) ? trim((string) $v) : ''; }

/** Baca & validasi baris varian dari formulir. Baris yang sama sekali kosong diabaikan. */
function varian_kiriman(): array
{
    $nm = (array) ($_POST['v_nama'] ?? []); $st = (array) ($_POST['v_stok'] ?? []); $id = (array) ($_POST['v_id'] ?? []); $aw = (array) ($_POST['v_awal'] ?? []);
    $out = []; $sudah = [];
    foreach ($nm as $k => $nama) {
        $nama = skalar($nama); $stok = skalar($st[$k] ?? '');
        if ($nama === '' && $stok === '') continue;
        if ($nama === '' || mb_strlen($nama) > 40) salah('Nama varian wajib diisi (maksimal 40 karakter).');
        if (isset($sudah[mb_strtolower($nama)])) salah("Varian \"$nama\" ditulis dua kali.");
        $sudah[mb_strtolower($nama)] = 1;
        $out[] = ['id' => (int) skalar($id[$k] ?? 0), 'nama' => $nama, 'stok' => angka($stok === '' ? '0' : $stok, 0, 99999, "Stok varian \"$nama\" harus berupa angka 0 - 99.999."), 'awal' => (int) skalar($aw[$k] ?? 0)];
    }
    if (count($out) > 30) salah('Maksimal 30 varian per produk.');
    return $out;
}

/** Simpan produk (baru bila $id = 0). Mengembalikan id produk. Stok diubah secara selisih (delta) agar tidak menimpa pesanan yang masuk saat formulir terbuka.
 *  $terjual_diubah diisi [lama, baru] bila Super Admin mengubah jumlah terjual. */
function simpan_produk(int $id, ?array &$terjual_diubah = null): int
{
    $terjual_diubah = null;
    $nama = post('nama'); $idk = (int) post('kategori'); $desk = post('deskripsi'); $status = post('status') === 'nonaktif' ? 'nonaktif' : 'aktif';
    if (mb_strlen($nama) < 3 || mb_strlen($nama) > 120) salah('Nama produk harus 3 - 120 karakter.');
    if (!val('SELECT COUNT(*) FROM kategori WHERE id_kategori = ?', [$idk])) salah('Pilih kategori produk.');
    if (mb_strlen($desk) > 3000) salah('Deskripsi maksimal 3.000 karakter.');
    $harga = angka(post('harga'), 1, 10000000, 'Harga harus berupa angka antara Rp1 dan Rp10.000.000.');
    if (val('SELECT COUNT(*) FROM produk WHERE LOWER(nama_produk) = LOWER(?) AND id_produk <> ?', [$nama, $id])) salah('Sudah ada produk dengan nama yang sama.');
    $varian = varian_kiriman();
    $stok = $varian ? 0 : angka(post('stok', '0'), 0, 99999, 'Stok harus berupa angka 0 - 99.999.');
    $awal = (int) post('stok_awal');
    if ($id && !val('SELECT COUNT(*) FROM produk WHERE id_produk = ?', [$id])) salah('Produk tidak ditemukan.');

    /* Jumlah terjual: HANYA Super Admin, hanya saat mengubah produk. Untuk peran lain kolom ini diabaikan
       walaupun dikirim lewat form buatan, jadi Admin tidak bisa memanipulasi angka penjualan. */
    $terjual = null;
    if ($id && role() === 'superadmin' && isset($_POST['terjual'])) {
        $t = str_replace(['.', ',', ' '], '', post('terjual'));
        if (!preg_match('/^\d{1,7}$/', $t)) salah('Jumlah terjual harus berupa angka bulat 0 - 9.999.999.');
        $t_awal = (int) post('terjual_awal');
        if ((int) $t !== $t_awal) $terjual = [$t_awal, (int) $t];
    }

    $foto = simpan_gambar('foto', 'produk');          // null bila tidak ada file baru
    try {
        [$id, $lama] = transaksi(function () use ($id, $nama, $idk, $desk, $harga, $status, $stok, $awal, $varian, $foto, $terjual) {
            $lama = null; $ubah = $id > 0;
            if ($id) {
                $lama = val('SELECT foto FROM produk WHERE id_produk = ?', [$id]);
                q('UPDATE produk SET id_kategori = ?, nama_produk = ?, deskripsi = ?, harga = ?, status = ?' . ($foto ? ', foto = ?' : '') . ' WHERE id_produk = ?',
                    [$idk, $nama, $desk, $harga, $status, ...($foto ? [$foto] : []), $id]);
            } else {
                q('INSERT INTO produk (id_kategori, nama_produk, deskripsi, harga, stok, foto, terjual, status, created_at) VALUES (?,?,?,?,?,?,0,?,?)', [$idk, $nama, $desk, $harga, $stok, $foto, $status, now()]);
                $id = (int) db()->lastInsertId();
            }
            $ada = array_map('intval', array_column(rows('SELECT id_varian FROM varian_produk WHERE id_produk = ?', [$id]), 'id_varian'));
            if ($varian) {
                $dipakai = [];
                foreach ($varian as $v) {
                    if ($v['id'] && in_array($v['id'], $ada, true)) {
                        $dipakai[] = $v['id'];
                        $d = $v['stok'] - $v['awal'];
                        q('UPDATE varian_produk SET nama = ?, stok = CASE WHEN stok + ? < 0 THEN 0 ELSE stok + ? END WHERE id_varian = ?', [$v['nama'], $d, $d, $v['id']]);
                    } else {
                        q('INSERT INTO varian_produk (id_produk, nama, stok) VALUES (?,?,?)', [$id, $v['nama'], $v['stok']]);
                    }
                }
                foreach (array_diff($ada, $dipakai) as $vid) q('DELETE FROM varian_produk WHERE id_varian = ?', [$vid]);
                stok_total_varian($id);
            } else {
                if ($ada) q('DELETE FROM varian_produk WHERE id_produk = ?', [$id]);
                $d = $stok - $awal;
                // sebelumnya "$lama !== null" ($lama = nama file foto), sehingga stok produk TANPA foto tidak pernah tersimpan saat diubah
                if ($ubah || $ada) q('UPDATE produk SET stok = CASE WHEN stok + ? < 0 THEN 0 ELSE stok + ? END WHERE id_produk = ?', [$d, $d, $id]);
            }
            if ($terjual) {
                /* Ditimpa hanya bila angkanya masih sama seperti saat formulir dibuka. Bila sementara itu ada pesanan yang selesai
                   (terjual bertambah otomatis), penyimpanan ditolak agar penambahan tersebut tidak hilang tertimpa. */
                if (!q('UPDATE produk SET terjual = ? WHERE id_produk = ? AND terjual = ?', [$terjual[1], $id, $terjual[0]])->rowCount())
                    salah('Jumlah terjual berubah karena ada pesanan yang baru selesai saat formulir dibuka (sekarang '
                        . number_format((int) val('SELECT terjual FROM produk WHERE id_produk = ?', [$id]), 0, ',', '.') . '). Periksa lagi angkanya lalu simpan ulang.');
            }
            return [$id, $lama];
        });
    } catch (Throwable $x) {
        if ($foto) @unlink(ROOT . '/uploads/' . $foto);
        throw $x;
    }
    if ($foto) hapus_gambar($lama);
    if ($terjual) { $terjual_diubah = $terjual; catat('produk_terjual', "$nama (#$id): terjual {$terjual[0]} -> {$terjual[1]}"); }
    return $id;
}

/* ---------- aksi ---------- */
if (posted()) {
    $aksi = post('aksi'); $id = (int) post('id');
    try {
        if ($aksi === 'simpan') {
            need_izin('produk', $id ? 'ubah' : 'tambah');
            $baru = !$id;
            $id = simpan_produk($id, $tj);
            catat($baru ? 'produk_tambah' : 'produk_ubah', post('nama') . " (#$id)");
            flash($baru ? 'Produk baru berhasil ditambahkan.' : 'Perubahan produk berhasil disimpan.' . ($tj ? ' Jumlah terjual diubah dari ' . number_format($tj[0], 0, ',', '.') . ' menjadi ' . number_format($tj[1], 0, ',', '.') . '.' : ''));
            go('admin/produk.php' . ($baru ? '' : '?q=' . urlencode(post('nama'))));
        } elseif ($aksi === 'status') {
            need_izin('produk', 'ubah');
            q("UPDATE produk SET status = CASE status WHEN 'aktif' THEN 'nonaktif' ELSE 'aktif' END WHERE id_produk = ?", [$id]);
            catat('produk_status', "Produk #$id"); flash('Status produk diperbarui.'); back();
        } elseif ($aksi === 'hapus') {
            need_izin('produk', 'hapus');
            $p = row('SELECT nama_produk, foto FROM produk WHERE id_produk = ?', [$id]) ?: salah('Produk tidak ditemukan.');
            try {
                if (val('SELECT COUNT(*) FROM detail_pesanan WHERE id_produk = ?', [$id])) throw new PDOException('terpakai');
                q('DELETE FROM produk WHERE id_produk = ?', [$id]);
                hapus_gambar($p['foto']);
                catat('produk_hapus', $p['nama_produk'] . " (#$id)"); flash('Produk berhasil dihapus.');
            } catch (PDOException) {
                q("UPDATE produk SET status = 'nonaktif' WHERE id_produk = ?", [$id]);
                catat('produk_arsip', $p['nama_produk'] . " (#$id)");
                flash('Produk ini sudah tercatat di pesanan, jadi tidak dihapus permanen. Produk dinonaktifkan dan tidak tampil lagi di toko.', 'info');
            }
            back();
        }
    } catch (RuntimeException $x) { $err = $x->getMessage(); $f = $_POST; }
}

/* ---------- tampilan: formulir ---------- */
$mode = get('form');
if ($mode !== '' || $f) {
    $id = $f ? (int) ($f['id'] ?? 0) : (int) $mode;
    $p = $id ? row('SELECT * FROM produk WHERE id_produk = ?', [$id]) : null;
    if ($id && !$p) { flash('Produk tidak ditemukan.', 'err'); go('admin/produk.php'); }
    need_izin('produk', $id ? 'ubah' : 'tambah');
    $v = $f ?: ($p ?: ['nama_produk' => '', 'id_kategori' => '', 'harga' => '', 'stok' => 0, 'deskripsi' => '', 'status' => 'aktif', 'foto' => null]);
    if ($f) { $v = ['nama_produk' => $f['nama'] ?? '', 'id_kategori' => $f['kategori'] ?? '', 'harga' => $f['harga'] ?? '', 'stok' => $f['stok'] ?? 0, 'deskripsi' => $f['deskripsi'] ?? '', 'status' => $f['status'] ?? 'aktif', 'foto' => $p['foto'] ?? null]; }
    $vr = [];
    if ($f) { foreach ((array) ($f['v_nama'] ?? []) as $k => $n) $vr[] = ['id_varian' => (int) skalar($f['v_id'][$k] ?? 0), 'nama' => skalar($n), 'stok' => skalar($f['v_stok'][$k] ?? ''), 'awal' => skalar($f['v_awal'][$k] ?? 0)]; }
    elseif ($id) { foreach (rows('SELECT id_varian, nama, stok FROM varian_produk WHERE id_produk = ? ORDER BY id_varian', [$id]) as $r) $vr[] = $r + ['awal' => $r['stok']]; }
    $judul = $id ? 'Ubah Produk' : 'Tambah Produk'; $menu_aktif = 'produk';
    require __DIR__ . '/_header.php';
    $baris = fn($r = ['id_varian' => 0, 'nama' => '', 'stok' => '', 'awal' => 0]) =>
        '<div class="vrow" data-row><input type="hidden" name="v_id[]" value="' . (int) $r['id_varian'] . '"><input type="hidden" name="v_awal[]" value="' . e($r['awal'] ?? $r['stok']) . '">'
        . '<input class="input" name="v_nama[]" value="' . e($r['nama']) . '" maxlength="40" placeholder="Nama varian, mis. M / Hitam" aria-label="Nama varian">'
        . '<input class="input" name="v_stok[]" value="' . e($r['stok']) . '" inputmode="numeric" placeholder="Stok" aria-label="Stok varian">'
        . '<button type="button" class="icon-btn danger" data-del-row aria-label="Hapus varian">' . icon('trash', 18) . '</button></div>';
?>
<a class="back-link" href="<?= url('admin/produk.php') ?>"><?= icon('arrow-left', 16) ?> Kembali ke daftar produk</a>
<?= field_error($err) ?>
<form class="card form-card" method="post" enctype="multipart/form-data" data-once autocomplete="off">
  <?= csrf() ?><input type="hidden" name="aksi" value="simpan"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="stok_awal" value="<?= (int) ($p['stok'] ?? 0) ?>">
  <div class="fgrid">
    <div class="fcol">
      <div class="fld"><label for="nama">Nama Produk</label><input class="input" id="nama" name="nama" value="<?= e($v['nama_produk']) ?>" required minlength="3" maxlength="120"></div>
      <div class="row2">
        <div class="fld"><label for="kategori">Kategori</label><select class="input" id="kategori" name="kategori" required><option value="">Pilih kategori</option>
          <?php foreach ($kat as $k): ?><option value="<?= $k['id_kategori'] ?>" <?= (int) $v['id_kategori'] === (int) $k['id_kategori'] ? 'selected' : '' ?>><?= e($k['nama_kategori']) ?></option><?php endforeach; ?></select></div>
        <div class="fld"><label for="harga">Harga (Rp)</label><input class="input" id="harga" name="harga" value="<?= e($v['harga']) ?>" inputmode="numeric" required placeholder="45000"></div>
      </div>
      <div class="fld"><label for="deskripsi">Deskripsi</label><textarea class="input" id="deskripsi" name="deskripsi" rows="6" maxlength="3000" placeholder="Bahan, ukuran, keunggulan, cara perawatan..."><?= e($v['deskripsi']) ?></textarea></div>
      <div class="fld"><label>Varian <small>(opsional, mis. ukuran / warna)</small></label>
        <div class="vrows" id="vrows"><?php foreach ($vr as $r) echo $baris($r); ?></div>
        <template id="tplVarian"><?= $baris() ?></template>
        <button type="button" class="btn btn-sm btn-o" data-add-row="#tplVarian" data-into="#vrows"><?= icon('plus', 15) ?> Tambah Varian</button>
        <p class="hint">Jika produk memiliki varian, stok produk otomatis dihitung dari jumlah stok semua varian.</p></div>
      <div class="fld" id="stokTunggal"><label for="stok">Stok</label><input class="input" id="stok" name="stok" value="<?= e($v['stok']) ?>" inputmode="numeric" placeholder="0"></div>
      <?php if ($id && role() === 'superadmin'): /* khusus Super Admin; Admin tidak melihat & tidak bisa mengubah */ ?>
      <div class="fld"><label for="terjual">Jumlah Terjual <small>(khusus Super Admin)</small></label>
        <div class="terjual-row"><input class="input" id="terjual" name="terjual" value="<?= e($f ? ($f['terjual'] ?? $p['terjual']) : $p['terjual']) ?>" inputmode="numeric" maxlength="9" required data-awal="<?= (int) $p['terjual'] ?>">
          <button type="button" class="btn btn-o" data-reset-terjual="#terjual"><?= icon('refresh', 16) ?> Reset ke 0</button></div>
        <input type="hidden" name="terjual_awal" value="<?= (int) $p['terjual'] ?>">
        <p class="hint">Bertambah otomatis setiap ada pesanan berstatus <b>Selesai</b>, termasuk setelah di-reset. Perubahan berlaku setelah <b>Simpan Produk</b> dan tercatat di Log Aktivitas.</p></div>
      <?php endif; ?>
    </div>
    <div class="fcol side">
      <div class="fld"><label>Foto Produk</label>
        <label class="drop" data-drop><input type="file" name="foto" accept="image/jpeg,image/png,image/webp" data-preview="#prevProduk"><span class="drop-t"><?= icon('upload', 28) ?><b>Pilih foto produk</b><small>JPG, PNG, WEBP &middot; maks. 8 MB &middot; rasio persegi disarankan</small></span>
          <img id="prevProduk" class="drop-img" src="<?= $v['foto'] ? e(img($v['foto'])) : '' ?>" alt="Pratinjau foto produk" <?= $v['foto'] ? '' : 'hidden' ?>></label></div>
      <div class="fld"><label for="status">Status</label><select class="input" id="status" name="status"><option value="aktif" <?= $v['status'] === 'aktif' ? 'selected' : '' ?>>Aktif &mdash; tampil di toko</option><option value="nonaktif" <?= $v['status'] === 'nonaktif' ? 'selected' : '' ?>>Nonaktif &mdash; disembunyikan</option></select></div>
    </div>
  </div>
  <div class="form-act"><a class="btn" href="<?= url('admin/produk.php') ?>">Batal</a><button class="btn btn-p" type="submit"><?= icon('check', 16) ?> Simpan Produk</button></div>
</form>
<?php require __DIR__ . '/_footer.php'; exit; }

/* ---------- tampilan: daftar ---------- */
$cari = get('q'); $fk = (int) get('kat'); $fs = get('status'); $fst = get('stok'); $fu = get('urut');
const URUT_ADM = ['' => 'Terbaru', 'nama' => 'Nama A - Z', 'murah' => 'Harga terendah', 'mahal' => 'Harga tertinggi', 'stok' => 'Stok paling sedikit', 'laris' => 'Terlaris'];
if (!isset(URUT_ADM[$fu])) $fu = '';
$ob = ['' => 'p.id_produk DESC', 'nama' => 'p.nama_produk ASC, p.id_produk DESC', 'murah' => 'p.harga ASC, p.id_produk DESC', 'mahal' => 'p.harga DESC, p.id_produk DESC', 'stok' => 'p.stok ASC, p.id_produk DESC', 'laris' => 'p.terjual DESC, p.id_produk DESC'][$fu];
$w = ['1=1']; $par = [];
if ($cari !== '') { $w[] = "p.nama_produk LIKE ? ESCAPE '!'"; $par[] = like($cari); }
if ($fk) { $w[] = 'p.id_kategori = ?'; $par[] = $fk; }
if (in_array($fs, ['aktif', 'nonaktif'], true)) { $w[] = 'p.status = ?'; $par[] = $fs; }
if ($fst === 'rendah') $w[] = 'p.stok <= 5'; elseif ($fst === 'habis') $w[] = 'p.stok <= 0';
$where = implode(' AND ', $w);
$total = (int) val("SELECT COUNT(*) FROM produk p WHERE $where", $par);
$page = min(halaman(), max(1, (int) ceil($total / PER_HAL)));
$daftar = rows("SELECT p.*, k.nama_kategori FROM produk p JOIN kategori k ON k.id_kategori = p.id_kategori WHERE $where ORDER BY $ob LIMIT " . PER_HAL . ' OFFSET ' . (($page - 1) * PER_HAL), $par);
$vm = [];
if ($daftar) foreach (rows('SELECT id_produk, nama, stok FROM varian_produk WHERE id_produk IN (' . marks($daftar) . ') ORDER BY id_varian', array_column($daftar, 'id_produk')) as $r) $vm[$r['id_produk']][] = $r;

$judul = 'Data Produk'; $menu_aktif = 'produk';
require __DIR__ . '/_header.php';
?>
<div class="page-h"><p class="muted"><?= number_format($total, 0, ',', '.') ?> produk ditemukan</p>
  <?php if (can('produk', 'tambah')): ?><a class="btn btn-p" href="<?= url('admin/produk.php?form=0') ?>"><?= icon('plus', 16) ?> Tambah Produk</a><?php endif; ?></div>
<form class="toolbar card" method="get">
  <div class="tb-search"><?= icon('search', 18) ?><input class="input" type="search" name="q" value="<?= e($cari) ?>" placeholder="Cari nama produk..." aria-label="Cari produk"></div>
  <select class="input" name="kat" aria-label="Kategori"><option value="">Semua kategori</option><?php foreach ($kat as $k): ?><option value="<?= $k['id_kategori'] ?>" <?= $fk === (int) $k['id_kategori'] ? 'selected' : '' ?>><?= e($k['nama_kategori']) ?></option><?php endforeach; ?></select>
  <select class="input" name="status" aria-label="Status"><option value="">Semua status</option><option value="aktif" <?= $fs === 'aktif' ? 'selected' : '' ?>>Aktif</option><option value="nonaktif" <?= $fs === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option></select>
  <select class="input" name="stok" aria-label="Stok"><option value="">Semua stok</option><option value="rendah" <?= $fst === 'rendah' ? 'selected' : '' ?>>Stok menipis (&le; 5)</option><option value="habis" <?= $fst === 'habis' ? 'selected' : '' ?>>Stok habis</option></select>
  <select class="input" name="urut" aria-label="Urutkan"><?php foreach (URUT_ADM as $k => $t): ?><option value="<?= $k ?>" <?= $fu === $k ? 'selected' : '' ?>><?= $k === '' ? 'Urutan: ' . $t : $t ?></option><?php endforeach; ?></select>
  <button class="btn btn-p" type="submit">Terapkan</button><?php if ($cari !== '' || $fk || $fs || $fst || $fu !== ''): ?><a class="btn" href="<?= url('admin/produk.php') ?>">Reset</a><?php endif; ?>
</form>
<section class="card">
  <?php if (!$daftar): ?><div class="empty"><?= icon('box', 48) ?><h3>Produk tidak ditemukan</h3><p>Ubah kata kunci atau filter, atau tambahkan produk baru.</p></div><?php else: ?>
  <div class="table-wrap"><table class="tbl resp"><thead><tr><th>Produk</th><th>Kategori</th><th class="r">Harga</th><th class="r">Stok</th><th class="r">Terjual</th><th>Status</th><th class="r">Aksi</th></tr></thead><tbody>
  <?php foreach ($daftar as $p): ?>
    <tr>
      <td data-l="Produk"><div class="prod-cell"><img class="thumb" src="<?= e(img($p['foto'])) ?>" alt="" loading="lazy"><div><b><?= e($p['nama_produk']) ?></b>
        <?php if (!empty($vm[$p['id_produk']])): ?><div class="vchips"><?php foreach ($vm[$p['id_produk']] as $r): ?><span class="chip sm <?= $r['stok'] < 1 ? 'off' : '' ?>"><?= e($r['nama']) ?>: <?= (int) $r['stok'] ?></span><?php endforeach; ?></div><?php endif; ?></div></div></td>
      <td data-l="Kategori"><?= e($p['nama_kategori']) ?></td>
      <td class="r" data-l="Harga"><?= rp($p['harga']) ?></td>
      <td class="r" data-l="Stok"><b class="<?= $p['stok'] < 1 ? 'neg' : ($p['stok'] <= 5 ? 'warn' : '') ?>"><?= (int) $p['stok'] ?></b></td>
      <td class="r" data-l="Terjual"><?= number_format($p['terjual'], 0, ',', '.') ?></td>
      <td data-l="Status"><?php if (can('produk', 'ubah')): ?>
        <form method="post"><?= csrf() ?><input type="hidden" name="aksi" value="status"><input type="hidden" name="id" value="<?= $p['id_produk'] ?>"><button class="switch <?= $p['status'] === 'aktif' ? 'on' : '' ?>" type="submit" role="switch" aria-checked="<?= $p['status'] === 'aktif' ? 'true' : 'false' ?>" title="Klik untuk mengubah status"><i></i><span><?= $p['status'] === 'aktif' ? 'Aktif' : 'Nonaktif' ?></span></button></form>
        <?php else: ?><span class="badge <?= $p['status'] === 'aktif' ? 's-selesai' : 's-dibatalkan' ?>"><?= ucfirst($p['status']) ?></span><?php endif; ?></td>
      <td class="r act" data-l="Aksi"><a class="icon-btn" href="<?= url('produk.php?id=' . $p['id_produk']) ?>" target="_blank" rel="noopener" aria-label="Lihat di toko" title="Lihat di toko"><?= icon('eye', 18) ?></a>
        <?php if (can('produk', 'ubah')): ?><a class="icon-btn" href="<?= url('admin/produk.php?form=' . $p['id_produk']) ?>" aria-label="Ubah" title="Ubah"><?= icon('edit', 18) ?></a><?php endif; ?>
        <?php if (can('produk', 'hapus')): ?><form method="post" data-confirm="Hapus produk &quot;<?= e($p['nama_produk']) ?>&quot;? Produk yang sudah pernah dipesan hanya akan dinonaktifkan."><?= csrf() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $p['id_produk'] ?>"><button class="icon-btn danger" type="submit" aria-label="Hapus" title="Hapus"><?= icon('trash', 18) ?></button></form><?php endif; ?></td>
    </tr>
  <?php endforeach; ?></tbody></table></div>
  <?= pager($total, $page, PER_HAL) ?>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
