<?php
require __DIR__ . '/includes/init.php';
need_login('pelanggan');
$uid = (int) user()['id'];

if (posted()) {
    $aksi = post('aksi');
    try {
        if ($aksi === 'tambah' || $aksi === 'beli') {
            $pid = (int) post('id_produk'); $vid = (int) post('varian'); $jml = max(1, min(999, (int) post('jumlah', '1')));
            $p = row('SELECT nama_produk, stok, status FROM produk WHERE id_produk = ?', [$pid]);
            if (!$p || $p['status'] !== 'aktif') salah('Produk tidak tersedia.');
            if (val('SELECT COUNT(*) FROM varian_produk WHERE id_produk = ?', [$pid])) {
                $v = row('SELECT stok FROM varian_produk WHERE id_varian = ? AND id_produk = ?', [$vid, $pid]);
                if (!$v) salah('Pilih ukuran/varian terlebih dahulu.');
                $stok = (int) $v['stok'];
            } else { $vid = 0; $stok = (int) $p['stok']; }
            if ($stok < 1) salah('Stok produk ini sedang habis.');
            $cari = fn() => row('SELECT id_keranjang, jumlah FROM keranjang WHERE id_pengguna = ? AND id_produk = ? AND id_varian = ?', [$uid, $pid, $vid]);
            $ada = $cari();
            if (!$ada) {
                try { q('INSERT INTO keranjang (id_pengguna, id_produk, id_varian, jumlah) VALUES (?,?,?,?)', [$uid, $pid, $vid, min($jml, $stok)]); $ada = $cari(); $baru = min($jml, $stok); $lama = 0; }
                catch (PDOException $x) { if ($x->getCode() !== '23000') throw $x; $ada = $cari(); }     // klik ganda: baris sudah dibuat permintaan lain
            }
            if (!isset($baru)) {
                $lama = (int) $ada['jumlah']; $baru = min($stok, $lama + $jml);
                q('UPDATE keranjang SET jumlah = ? WHERE id_keranjang = ?', [$baru, $ada['id_keranjang']]);
            }
            $kid = (int) $ada['id_keranjang'];
            $pesan = $baru < $lama + $jml ? "Jumlah disesuaikan dengan stok yang tersedia ($stok)." : 'Produk berhasil dimasukkan ke keranjang.';
            $n = (int) val('SELECT COUNT(*) FROM keranjang WHERE id_pengguna = ?', [$uid]);
            if (ajax()) json_out(['ok' => true, 'pesan' => $pesan, 'jumlah' => $n, 'redirect' => $aksi === 'beli' ? url('checkout.php?pilih=' . $kid) : null]);
            if ($aksi === 'beli') go('checkout.php?pilih=' . $kid);
            flash($pesan); back();
        }
        if ($aksi === 'qty') {
            $b = row('SELECT k.id_keranjang, k.id_produk, k.id_varian, p.harga FROM keranjang k JOIN produk p ON p.id_produk = k.id_produk WHERE k.id_keranjang = ? AND k.id_pengguna = ?', [(int) post('id'), $uid]);
            if (!$b) salah('Item keranjang tidak ditemukan.');
            $stok = (int) ($b['id_varian'] ? val('SELECT stok FROM varian_produk WHERE id_varian = ?', [$b['id_varian']]) : val('SELECT stok FROM produk WHERE id_produk = ?', [$b['id_produk']]));
            $jml = max(1, min((int) post('jumlah'), max(1, $stok)));
            q('UPDATE keranjang SET jumlah = ? WHERE id_keranjang = ?', [$jml, $b['id_keranjang']]);
            json_out(['ok' => true, 'jumlah' => $jml, 'stok' => $stok, 'subtotal' => $b['harga'] * $jml, 'subtotal_f' => rp($b['harga'] * $jml), 'pesan' => (int) post('jumlah') > $stok ? "Stok tersedia hanya $stok." : '']);
        }
        if (isset($_POST['hapus']) || $aksi === 'hapus_terpilih') {
            $ids = isset($_POST['hapus']) ? [(int) $_POST['hapus']] : array_map('intval', (array) ($_POST['ids'] ?? []));
            if ($ids) q('DELETE FROM keranjang WHERE id_pengguna = ? AND id_keranjang IN (' . marks($ids) . ')', [$uid, ...$ids]);
            if (ajax()) json_out(['ok' => true, 'jumlah' => (int) val('SELECT COUNT(*) FROM keranjang WHERE id_pengguna = ?', [$uid])]);
            flash('Produk dihapus dari keranjang.', 'info'); go('keranjang.php');
        }
    } catch (RuntimeException $x) {
        if (ajax()) json_out(['ok' => false, 'pesan' => $x->getMessage()], 422);
        flash($x->getMessage(), 'err'); back();
    }
    go('keranjang.php');
}

$items = keranjang($uid);
$pilih = (int) get('pilih');
$judul = 'Keranjang Belanja'; $aktif = 'keranjang'; $noindex = true;
require __DIR__ . '/includes/header.php';
?>
<div class="wrap page-h"><h1><?= icon('cart', 26) ?> Keranjang Belanja</h1></div>
<?php if (!$items): ?>
<section class="wrap box"><div class="empty"><?= icon('cart', 64) ?><h3>Keranjang Anda masih kosong</h3><p>Yuk, temukan souvenir UNUSA favoritmu!</p><a class="btn btn-p btn-lg" href="<?= url() ?>">Mulai Belanja</a></div></section>
<?php else: ?>
<form id="cartForm" method="post" action="<?= url('checkout.php') ?>" class="wrap cart" data-keranjang>
  <?= csrf() ?>
  <div class="cart-list box">
    <div class="cart-head"><label class="chk"><input type="checkbox" data-all checked><span></span> Pilih Semua (<?= count($items) ?>)</label><span class="c-price">Harga Satuan</span><span class="c-qty">Kuantitas</span><span class="c-sub">Subtotal</span><span class="c-del"></span></div>
    <?php foreach ($items as $b): ?>
      <div class="cart-row <?= $b['ok'] ? '' : 'off' ?>" data-row data-id="<?= $b['id_keranjang'] ?>" data-harga="<?= (int) $b['harga'] ?>">
        <label class="chk"><input type="checkbox" name="ids[]" value="<?= $b['id_keranjang'] ?>" data-pilih <?= $b['ok'] && (!$pilih || $pilih === (int) $b['id_keranjang']) ? 'checked' : '' ?> <?= $b['ok'] ? '' : 'disabled' ?>><span></span></label>
        <a class="c-prod" href="<?= e(url('produk.php?id=' . $b['id_produk'])) ?>"><img src="<?= e(img($b['foto'])) ?>" alt="" loading="lazy"><span><b><?= e($b['nama_produk']) ?></b><?php if ($b['varian']): ?><em>Varian: <?= e($b['varian']) ?></em><?php endif; ?>
          <?php if ($b['status'] !== 'aktif'): ?><i class="warn">Produk sudah tidak dijual</i><?php elseif ($b['stok'] < 1): ?><i class="warn">Stok habis</i><?php elseif ($b['jumlah'] > $b['stok']): ?><i class="warn">Stok tersisa <?= (int) $b['stok'] ?></i><?php endif; ?></span></a>
        <span class="c-price"><?= rp($b['harga']) ?></span>
        <div class="qty c-qty"><button type="button" data-qty="-1" aria-label="Kurangi">&minus;</button><input type="number" value="<?= (int) $b['jumlah'] ?>" min="1" max="<?= max(1, (int) $b['stok']) ?>" data-jml aria-label="Jumlah" <?= $b['ok'] ? '' : 'disabled' ?>><button type="button" data-qty="1" aria-label="Tambah">+</button></div>
        <span class="c-sub" data-sub><?= rp($b['subtotal']) ?></span>
        <button class="c-del icon-btn" name="hapus" value="<?= $b['id_keranjang'] ?>" formaction="<?= url('keranjang.php') ?>" data-confirm="Hapus produk ini dari keranjang?" aria-label="Hapus"><?= icon('trash', 18) ?></button>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="cart-bar">
    <label class="chk"><input type="checkbox" data-all checked><span></span> Semua</label>
    <button class="linklike danger" name="aksi" value="hapus_terpilih" formaction="<?= url('keranjang.php') ?>" data-confirm="Hapus semua produk yang dipilih dari keranjang?">Hapus</button>
    <div class="cart-total"><span>Total (<b id="selN">0</b> produk):</span><strong id="selTotal">Rp0</strong></div>
    <button class="btn btn-p btn-lg" type="submit" id="coBtn" disabled>Checkout</button>
  </div>
</form>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
