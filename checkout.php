<?php
require __DIR__ . '/includes/init.php';
need_login('pelanggan');
$cu = user(); $uid = (int) $cu['id'];

$ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
if (!$ids && get('pilih')) $ids = [(int) get('pilih')];
$baris = array_values(array_filter(keranjang($uid), fn($b) => in_array((int) $b['id_keranjang'], $ids, true)));
if (!$baris) { flash('Pilih produk di keranjang terlebih dahulu.', 'info'); go('keranjang.php'); }
$masalah = array_filter($baris, fn($b) => !$b['ok'] || $b['jumlah'] > $b['stok']);

$wilayah = wilayah_layan();
$wil_lalu = (string) val("SELECT wilayah_kirim FROM pesanan WHERE id_pengguna = ? AND wilayah_kirim IS NOT NULL ORDER BY id_pesanan DESC LIMIT 1", [$uid]);   // isi otomatis dari pesanan terakhir
$wil_default = 0; foreach ($wilayah as $w) if ($w['nama_wilayah'] . ', ' . $w['kota'] === $wil_lalu) $wil_default = (int) $w['id_wilayah'];
$f = ['ambil' => post('ambil', 'dikirim'), 'bayar' => post('bayar', 'transfer'), 'alamat' => $_SERVER['REQUEST_METHOD'] === 'POST' && post('aksi') === 'pesan' ? post('alamat') : ($cu['alamat'] ?? ''), 'catatan' => post('catatan'),
      'wilayah' => $_SERVER['REQUEST_METHOD'] === 'POST' && post('aksi') === 'pesan' ? (int) post('id_wilayah') : $wil_default];
$err = null;
if (posted() && post('aksi') === 'pesan') {
    try {
        if ($masalah) salah('Ada produk yang stoknya tidak mencukupi. Perbarui keranjang Anda terlebih dahulu.');
        [$id, $kode] = buat_pesanan($uid, $baris, $f['ambil'], $f['alamat'], $f['bayar'], $f['catatan'], $f['wilayah']);
        if ($f['ambil'] === 'dikirim' && (post('simpan_alamat') || trim((string) $cu['alamat']) === '')) q('UPDATE pengguna SET alamat = ? WHERE id_pengguna = ?', [$f['alamat'], $uid]);
        flash("Pesanan $kode berhasil dibuat!");
        go('pesanan_detail.php?id=' . $id . '&baru=1');
    } catch (RuntimeException $x) { $err = $x->getMessage(); }
}
$sub = array_sum(array_column($baris, 'subtotal'));
$wil = wilayah_pilih($f['wilayah']);
$ongkir = hitung_ongkir($sub, $f['ambil'], $wil);
$gratis = (int) cfg('gratis_ongkir_min');
$km = fn($v) => rtrim(rtrim(number_format((float) $v, 1, ',', ''), '0'), ',');
$judul = 'Checkout'; $aktif = 'keranjang'; $noindex = true;
require __DIR__ . '/includes/header.php';
?>
<div class="wrap page-h"><h1><?= icon('receipt', 26) ?> Checkout</h1></div>
<form method="post" class="wrap co" data-checkout data-gratis="<?= $gratis ?>" data-sub="<?= $sub ?>">
  <?= csrf() ?><input type="hidden" name="aksi" value="pesan">
  <?php foreach ($ids as $i): ?><input type="hidden" name="ids[]" value="<?= $i ?>"><?php endforeach; ?>
  <div class="co-main">
    <?= field_error($err) ?>
    <?php if ($masalah): ?><div class="alert err"><?= icon('alert', 18) ?><span>Beberapa produk stoknya tidak mencukupi atau sudah tidak dijual. <a class="lnk" href="<?= url('keranjang.php') ?>">Perbarui keranjang</a>.</span></div><?php endif; ?>

    <section class="box"><div class="box-h"><h2><?= icon('truck', 20) ?> Metode Pengambilan</h2></div>
      <div class="opts">
        <?php foreach (AMBIL as $k => $v): ?>
          <label class="opt"><input type="radio" name="ambil" value="<?= $k ?>" <?= $f['ambil'] === $k ? 'checked' : '' ?>><span><b><?= icon($k === 'dikirim' ? 'truck' : 'store', 18) ?> <?= e($v) ?></b>
            <small><?= $k === 'dikirim' ? 'Ongkir mulai ' . rp(ongkir_mulai()) . ' sesuai jarak kecamatan (maks. ' . $km(maks_km()) . ' km)' . ($gratis ? ', gratis min. belanja ' . rp($gratis) : '') : 'Gratis. ' . e(cfg('alamat_toko')) . ' (' . e(cfg('jam_buka')) . ')' ?></small></span></label>
        <?php endforeach; ?>
      </div>
      <div id="boxAlamat" class="alamat">
        <label class="fld"><span>Kecamatan Tujuan</span>
          <select class="input" name="id_wilayah"><option value="">&mdash; Pilih kecamatan &mdash;</option>
            <?php foreach (array_unique(array_column($wilayah, 'kota')) as $kota): ?><optgroup label="<?= e($kota) ?>">
              <?php foreach ($wilayah as $w) if ($w['kota'] === $kota): ?><option value="<?= (int) $w['id_wilayah'] ?>" data-ongkir="<?= (int) $w['ongkir'] ?>" data-km="<?= e($km($w['jarak_km'])) ?>" <?= $f['wilayah'] === (int) $w['id_wilayah'] ? 'selected' : '' ?>><?= e($w['nama_wilayah']) ?> (± <?= e($km($w['jarak_km'])) ?> km &middot; <?= rp($w['ongkir']) ?>)</option><?php endif; ?>
            </optgroup><?php endforeach; ?></select>
          <small class="ongkir-info" id="ongkirInfo"><?= $wil ? 'Jarak ± ' . e($km($wil['jarak_km'])) . ' km dari galeri' : '' ?></small>
          <small class="hint">Kecamatan Anda tidak ada di daftar? Berarti di luar jangkauan pengiriman (maks. <?= e($km(maks_km())) ?> km dari galeri); silakan pilih <b>Ambil di Galeri USG</b>.</small></label>
        <label class="fld"><span>Alamat Pengiriman</span><textarea class="input" name="alamat" rows="3" maxlength="400" placeholder="Nama jalan, nomor rumah, kecamatan, kota, kode pos"><?= e($f['alamat']) ?></textarea></label>
        <label class="chk inline"><input type="checkbox" name="simpan_alamat" value="1" <?= post('simpan_alamat') ? 'checked' : '' ?>><span></span> Simpan sebagai alamat utama di profil</label>
        <p class="muted sm">Penerima: <b><?= e($cu['nama']) ?></b> &bull; <?= e($cu['no_telp'] ?? '-') ?></p>
      </div>
    </section>

    <section class="box"><div class="box-h"><h2><?= icon('wallet', 20) ?> Metode Pembayaran</h2></div>
      <div class="opts">
        <?php foreach (['cod' => ['cash', 'Bayar tunai saat barang diterima / diambil di galeri. Pesanan langsung diproses.'], 'transfer' => ['bank', 'Transfer ke rekening ' . cfg('bank_nama') . '. Unggah bukti setelah membayar.'], 'ewallet' => ['wallet', 'Bayar lewat ' . cfg('ewallet_nama') . ' / QRIS. Unggah bukti setelah membayar.']] as $k => [$ic, $ket]): ?>
          <label class="opt"><input type="radio" name="bayar" value="<?= $k ?>" <?= $f['bayar'] === $k ? 'checked' : '' ?>><span><b><?= icon($ic, 18) ?> <?= e(BAYAR[$k]) ?></b><small><?= e($ket) ?></small></span></label>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="box"><div class="box-h"><h2><?= icon('box', 20) ?> Produk Dipesan</h2></div>
      <?php foreach ($baris as $b): ?>
        <div class="co-item"><img src="<?= e(img($b['foto'])) ?>" alt="" loading="lazy"><span><b><?= e($b['nama_produk']) ?></b><?php if ($b['varian']): ?><em>Varian: <?= e($b['varian']) ?></em><?php endif; ?></span><span><?= rp($b['harga']) ?> &times; <?= (int) $b['jumlah'] ?></span><b><?= rp($b['subtotal']) ?></b></div>
      <?php endforeach; ?>
      <label class="fld"><span>Catatan untuk penjual (opsional)</span><input class="input" name="catatan" maxlength="200" value="<?= e($f['catatan']) ?>" placeholder="Contoh: tolong dikemas rapi"></label>
    </section>
  </div>

  <aside class="co-side box">
    <h3>Ringkasan Pesanan</h3>
    <dl class="sum">
      <dt>Subtotal produk (<?= array_sum(array_column($baris, 'jumlah')) ?>)</dt><dd><?= rp($sub) ?></dd>
      <dt>Ongkos kirim</dt><dd id="sumOngkir"><?= $f['ambil'] === 'dikirim' && !$wil ? '-' : ($ongkir ? rp($ongkir) : 'Gratis') ?></dd>
    </dl>
    <div class="sum-total"><span>Total Pembayaran</span><strong id="sumTotal"><?= rp($sub + $ongkir) ?></strong></div>
    <button class="btn btn-p btn-lg btn-block" type="submit" <?= $masalah ? 'disabled' : '' ?> data-once>Buat Pesanan</button>
    <p class="muted sm center">Dengan membuat pesanan, Anda menyetujui bahwa stok akan dipesan untuk Anda<?= '' ?>. Pesanan transfer/e-wallet otomatis batal bila tidak dibayar dalam <?= (int) cfg('batas_bayar_jam', '24') ?> jam.</p>
  </aside>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
