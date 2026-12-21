<?php
require dirname(__DIR__) . '/includes/init.php';
need_izin('kategori');
const IKON = ['gift' => 'Hadiah', 'shirt' => 'Pakaian', 'mug' => 'Cangkir', 'bag' => 'Tas', 'pen' => 'Alat Tulis', 'key' => 'Gantungan', 'cap' => 'Topi', 'umbrella' => 'Payung', 'tag' => 'Umum', 'star' => 'Bintang', 'heart' => 'Hati', 'sparkle' => 'Spesial', 'box' => 'Kotak'];

if (posted()) {
    $aksi = post('aksi'); $id = (int) post('id');
    try {
        if ($aksi === 'simpan') {
            need_izin('kategori', $id ? 'ubah' : 'tambah');
            $nama = post('nama'); $ikon = isset(IKON[post('ikon')]) ? post('ikon') : 'tag'; $desk = post('deskripsi');
            if (mb_strlen($nama) < 3 || mb_strlen($nama) > 50) salah('Nama kategori harus 3 - 50 karakter.');
            if (mb_strlen($desk) > 255) salah('Deskripsi maksimal 255 karakter.');
            if (val('SELECT COUNT(*) FROM kategori WHERE LOWER(nama_kategori) = LOWER(?) AND id_kategori <> ?', [$nama, $id])) salah('Nama kategori sudah dipakai.');
            if ($id) {
                if (!val('SELECT COUNT(*) FROM kategori WHERE id_kategori = ?', [$id])) salah('Kategori tidak ditemukan.');
                q('UPDATE kategori SET nama_kategori = ?, ikon = ?, deskripsi = ? WHERE id_kategori = ?', [$nama, $ikon, $desk !== '' ? $desk : null, $id]);
            } else {
                q('INSERT INTO kategori (nama_kategori, ikon, deskripsi) VALUES (?,?,?)', [$nama, $ikon, $desk !== '' ? $desk : null]);
            }
            catat($id ? 'kategori_ubah' : 'kategori_tambah', $nama);
            flash('Kategori berhasil disimpan.');
        } elseif ($aksi === 'hapus') {
            need_izin('kategori', 'hapus');
            $k = row('SELECT nama_kategori FROM kategori WHERE id_kategori = ?', [$id]) ?: salah('Kategori tidak ditemukan.');
            if (val('SELECT COUNT(*) FROM produk WHERE id_kategori = ?', [$id])) salah('Kategori masih dipakai produk. Pindahkan atau hapus produknya terlebih dahulu.');
            try { q('DELETE FROM kategori WHERE id_kategori = ?', [$id]); } catch (PDOException) { salah('Kategori masih dipakai produk.'); }
            catat('kategori_hapus', $k['nama_kategori']); flash('Kategori dihapus.');
        }
    } catch (RuntimeException $x) { flash($x->getMessage(), 'err'); }
    back();
}

$daftar = rows('SELECT k.*, (SELECT COUNT(*) FROM produk p WHERE p.id_kategori = k.id_kategori) AS jml FROM kategori k ORDER BY k.nama_kategori');
$judul = 'Kategori Produk'; $menu_aktif = 'kategori';
require __DIR__ . '/_header.php';
?>
<div class="page-h"><p class="muted"><?= count($daftar) ?> kategori</p>
  <?php if (can('kategori', 'tambah')): ?><button class="btn btn-p" type="button" data-modal="katModal" data-fill='{"id":0,"nama":"","ikon":"tag","deskripsi":"","judul":"Tambah Kategori"}'><?= icon('plus', 16) ?> Tambah Kategori</button><?php endif; ?></div>
<section class="card">
  <div class="table-wrap"><table class="tbl resp"><thead><tr><th>Kategori</th><th>Deskripsi</th><th class="r">Produk</th><th class="r">Aksi</th></tr></thead><tbody>
  <?php foreach ($daftar as $k): ?>
    <tr><td data-l="Kategori"><div class="prod-cell"><span class="cat-ic sm"><?= icon($k['ikon'] ?: 'tag', 22) ?></span><b><?= e($k['nama_kategori']) ?></b></div></td>
      <td data-l="Deskripsi" class="muted"><?= e($k['deskripsi'] ?: '-') ?></td>
      <td class="r" data-l="Produk"><a class="lnk" href="<?= url('admin/produk.php?kat=' . $k['id_kategori']) ?>"><?= (int) $k['jml'] ?> produk</a></td>
      <td class="r act" data-l="Aksi">
        <?php if (can('kategori', 'ubah')): ?><button type="button" class="icon-btn" data-modal="katModal" aria-label="Ubah" title="Ubah" data-fill='<?= e(json_encode(['id' => (int) $k['id_kategori'], 'nama' => $k['nama_kategori'], 'ikon' => $k['ikon'] ?: 'tag', 'deskripsi' => (string) $k['deskripsi'], 'judul' => 'Ubah Kategori'], JSON_UNESCAPED_UNICODE)) ?>'><?= icon('edit', 18) ?></button><?php endif; ?>
        <?php if (can('kategori', 'hapus')): ?><form method="post" data-confirm="Hapus kategori &quot;<?= e($k['nama_kategori']) ?>&quot;?"><?= csrf() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $k['id_kategori'] ?>"><button class="icon-btn danger" type="submit" aria-label="Hapus" title="<?= $k['jml'] ? 'Masih dipakai produk' : 'Hapus' ?>" <?= $k['jml'] ? 'disabled' : '' ?>><?= icon('trash', 18) ?></button></form><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
</section>
<div class="modal" id="katModal" hidden role="dialog" aria-modal="true" aria-labelledby="katJudul">
  <form class="modal-box" method="post" data-once autocomplete="off"><?= csrf() ?><input type="hidden" name="aksi" value="simpan"><input type="hidden" name="id" data-f="id" value="0">
    <button type="button" class="x" data-close aria-label="Tutup"><?= icon('x', 20) ?></button><h3 id="katJudul" data-f="judul" data-t>Tambah Kategori</h3>
    <div class="fld"><label for="kNama">Nama Kategori</label><input class="input" id="kNama" name="nama" data-f="nama" required minlength="3" maxlength="50"></div>
    <div class="fld"><label>Ikon</label><div class="ikon-pick"><?php foreach (IKON as $k => $n): ?><label title="<?= e($n) ?>"><input type="radio" name="ikon" value="<?= $k ?>" data-f="ikon" <?= $k === 'tag' ? 'checked' : '' ?>><span><?= icon($k, 22) ?></span></label><?php endforeach; ?></div></div>
    <div class="fld"><label for="kDesk">Deskripsi <small>(opsional)</small></label><input class="input" id="kDesk" name="deskripsi" data-f="deskripsi" maxlength="255"></div>
    <div class="modal-act"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-p" type="submit">Simpan</button></div>
  </form>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
