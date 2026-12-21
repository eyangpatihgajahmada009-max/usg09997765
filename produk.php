<?php
require __DIR__ . '/includes/init.php';

$id = (int) get('id');
$p = row(SQL_PRODUK . " WHERE p.id_produk = ? AND p.status = 'aktif'", [$id]);
if (!$p) tampil_error(404, 'Produk Tidak Ditemukan', 'Produk ini tidak tersedia atau sudah tidak dijual lagi.');

$varian = rows('SELECT * FROM varian_produk WHERE id_produk = ? ORDER BY id_varian', [$id]);
$dist = array_fill(1, 5, 0);
foreach (rows('SELECT rating, COUNT(*) AS n FROM penilaian_produk WHERE id_produk = ? GROUP BY rating', [$id]) as $d) $dist[(int) $d['rating']] = (int) $d['n'];
$bintang = in_array((int) get('bintang'), [1, 2, 3, 4, 5], true) ? (int) get('bintang') : 0;
$per = 6; $nr = $bintang ? $dist[$bintang] : (int) $p['n'];
$pg = min(halaman(), max(1, (int) ceil($nr / $per)));
$ulasan = rows('SELECT r.*, u.nama, u.foto AS avatar, d.nama_varian FROM penilaian_produk r JOIN pengguna u ON u.id_pengguna = r.id_pengguna
                LEFT JOIN detail_pesanan d ON d.id_pesanan = r.id_pesanan AND d.id_produk = r.id_produk
                WHERE r.id_produk = ?' . ($bintang ? ' AND r.rating = ' . $bintang : '') . " ORDER BY r.tanggal DESC, r.id_penilaian DESC LIMIT $per OFFSET " . (($pg - 1) * $per), [$id]);
$serupa = rows(SQL_PRODUK . " WHERE p.status = 'aktif' AND p.id_kategori = ? AND p.id_produk <> ? ORDER BY p.terjual DESC LIMIT 6", [$p['id_kategori'], $id]);
$cu = user(); $pelanggan = $cu && $cu['role'] === 'pelanggan';
$ongkir = ongkir_mulai(); $gratis = (int) cfg('gratis_ongkir_min');

$judul = $p['nama_produk'];
$desk = mb_substr(preg_replace('/\s+/', ' ', $p['deskripsi']), 0, 155);
$og = 'uploads/' . $p['foto']; $aktif = 'beranda'; $kat_nav = (int) $p['id_kategori'];
$ld = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['nama_produk'], 'image' => url_abs($og), 'description' => $desk, 'category' => $p['nama_kategori'],
       'offers' => ['@type' => 'Offer', 'priceCurrency' => 'IDR', 'price' => (int) $p['harga'], 'availability' => $p['stok'] > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock', 'url' => url_abs('produk.php?id=' . $id)]];
if ($p['n']) $ld['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => round((float) $p['r'], 1), 'reviewCount' => (int) $p['n']];
$head_extra = '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';
$canonical = url_abs('produk.php?id=' . $id);
require __DIR__ . '/includes/header.php';
$habis = (int) $p['stok'] <= 0;
?>
<div class="wrap crumbs"><a href="<?= url() ?>">Beranda</a><?= icon('chevron', 12) ?><a href="<?= e(url('index.php?kat=' . $p['id_kategori'])) ?>"><?= e($p['nama_kategori']) ?></a><?= icon('chevron', 12) ?><span><?= e($p['nama_produk']) ?></span></div>

<section class="wrap box detail">
  <div class="gal">
    <div class="gal-main"><img src="<?= e(img($p['foto'])) ?>" alt="<?= e($p['nama_produk']) ?>" width="560" height="560"><?php if ($habis): ?><span class="tag tag-habis">Stok Habis</span><?php endif; ?></div>
  </div>
  <form class="info" method="post" action="<?= url('keranjang.php') ?>" data-cart>
    <?= csrf() ?><input type="hidden" name="id_produk" value="<?= $id ?>">
    <h1><?= e($p['nama_produk']) ?></h1>
    <div class="rate-line">
      <?php if ($p['n']): ?><span class="r1"><b><?= number_format((float) $p['r'], 1) ?></b> <?= stars((float) $p['r'], 15) ?></span><span class="vr"></span><span><b><?= (int) $p['n'] ?></b> Penilaian</span><span class="vr"></span><?php endif; ?>
      <span><b><?= number_format((int) $p['terjual'], 0, ',', '.') ?></b> Terjual</span>
    </div>
    <div class="price-box"><span class="price"><?= rp($p['harga']) ?></span></div>
    <dl class="spec">
      <dt>Pengambilan</dt><dd><?= icon('truck', 16) ?> Dikirim ke alamat (<?= $gratis ? 'gratis ongkir min. ' . rp($gratis) . ', selain itu ' : '' ?>mulai <?= rp($ongkir) ?> sesuai jarak, wilayah Surabaya &amp; sekitarnya) &bull; <?= icon('store', 16) ?> Ambil di Galeri USG (gratis)</dd>
      <dt>Pembayaran</dt><dd>COD &bull; Transfer Bank &bull; E-Wallet / QRIS</dd>
      <?php if ($varian): ?>
      <dt>Ukuran / Varian</dt>
      <dd><div class="varian" role="radiogroup" aria-label="Pilih varian">
        <?php foreach ($varian as $v): ?>
          <label class="vopt <?= $v['stok'] <= 0 ? 'off' : '' ?>"><input type="radio" name="varian" value="<?= $v['id_varian'] ?>" data-stok="<?= (int) $v['stok'] ?>" <?= $v['stok'] <= 0 ? 'disabled' : '' ?>><span><?= e($v['nama']) ?></span></label>
        <?php endforeach; ?>
      </div></dd>
      <?php endif; ?>
      <dt>Kuantitas</dt>
      <dd class="qty-row"><div class="qty"><button type="button" data-qty="-1" aria-label="Kurangi">&minus;</button><input type="number" name="jumlah" value="1" min="1" max="<?= max(1, (int) $p['stok']) ?>" inputmode="numeric" aria-label="Jumlah" <?= $habis ? 'disabled' : '' ?>><button type="button" data-qty="1" aria-label="Tambah">+</button></div>
        <span class="stok-info" id="stokInfo" data-total="<?= (int) $p['stok'] ?>"><?= $habis ? 'Stok habis' : (int) $p['stok'] . ' tersedia' ?></span></dd>
    </dl>
    <div class="buy">
      <?php if ($pelanggan || !$cu): ?>
        <button class="btn btn-o btn-lg" name="aksi" value="tambah" <?= $habis ? 'disabled' : '' ?> <?= $cu ? '' : 'data-need-login' ?>><?= icon('cart', 20) ?> Masukkan Keranjang</button>
        <button class="btn btn-p btn-lg" name="aksi" value="beli" <?= $habis ? 'disabled' : '' ?> <?= $cu ? '' : 'data-need-login' ?>>Beli Sekarang</button>
      <?php else: ?>
        <div class="alert info"><?= icon('info', 18) ?><span>Anda masuk sebagai <?= e($cu['role']) ?>. Pembelian hanya dapat dilakukan oleh akun Pelanggan.</span></div>
      <?php endif; ?>
    </div>
    <div class="share"><span>Bagikan:</span><button type="button" class="chip" data-copy="<?= e(url_abs('produk.php?id=' . $id)) ?>"><?= icon('copy', 14) ?> Salin Tautan</button>
      <a class="chip" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode($p['nama_produk'] . ' - ' . url_abs('produk.php?id=' . $id)) ?>"><?= icon('share', 14) ?> WhatsApp</a></div>
  </form>
</section>

<section class="wrap box">
  <div class="box-h"><h2>Spesifikasi &amp; Deskripsi Produk</h2></div>
  <table class="kv"><tr><th>Kategori</th><td><a class="lnk" href="<?= e(url('index.php?kat=' . $p['id_kategori'])) ?>"><?= e($p['nama_kategori']) ?></a></td></tr>
    <tr><th>Stok</th><td><?= $habis ? 'Habis' : (int) $p['stok'] ?></td></tr>
    <?php if ($varian): ?><tr><th>Varian</th><td><?= e(implode(', ', array_column($varian, 'nama'))) ?></td></tr><?php endif; ?></table>
  <div class="desc"><?= nl2br(e($p['deskripsi'])) ?></div>
</section>

<section class="wrap box" id="ulasan">
  <div class="box-h"><h2>Penilaian Produk</h2></div>
  <?php if ($p['n']): ?>
  <div class="rv-sum">
    <div class="rv-big"><b><?= number_format((float) $p['r'], 1) ?></b><span>dari 5</span><?= stars((float) $p['r'], 20) ?></div>
    <div class="rv-filter">
      <a class="chip <?= !$bintang ? 'on' : '' ?>" href="?id=<?= $id ?>#ulasan">Semua (<?= (int) $p['n'] ?>)</a>
      <?php for ($b = 5; $b >= 1; $b--): ?><a class="chip <?= $bintang === $b ? 'on' : '' ?>" href="?id=<?= $id ?>&bintang=<?= $b ?>#ulasan"><?= $b ?> Bintang (<?= $dist[$b] ?>)</a><?php endfor; ?>
    </div>
  </div>
  <?php endif; ?>
  <?php foreach ($ulasan as $r): ?>
    <article class="rv">
      <img class="av" src="<?= e(avatar($r['avatar'])) ?>" alt="" loading="lazy">
      <div class="rv-b">
        <b><?= e(samar_nama($r['nama'])) ?></b><?= stars((float) $r['rating'], 13) ?>
        <small class="muted"><?= tgl($r['tanggal'], true) ?><?= $r['nama_varian'] ? ' | Varian: ' . e($r['nama_varian']) : '' ?></small>
        <?php if ($r['label']): ?><div class="tags"><?php foreach (explode(',', $r['label']) as $l): ?><span class="chip sm"><?= e(trim($l)) ?></span><?php endforeach; ?></div><?php endif; ?>
        <?php if (trim((string) $r['ulasan']) !== ''): ?><p><?= nl2br(e($r['ulasan'])) ?></p><?php endif; ?>
        <?php if ($r['foto']): ?><a href="<?= e(img($r['foto'])) ?>" target="_blank" rel="noopener"><img class="rv-img" src="<?= e(img($r['foto'])) ?>" alt="Foto ulasan" loading="lazy"></a><?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
  <?php if (!$ulasan): ?><div class="empty sm"><?= icon('star', 40) ?><p><?= $p['n'] ? 'Belum ada ulasan dengan rating tersebut.' : 'Belum ada penilaian untuk produk ini.' ?></p></div><?php endif; ?>
  <?= pager($nr, $pg, $per, '#ulasan') ?>
</section>

<?php if ($serupa): ?>
<section class="wrap box"><div class="box-h"><h2>Produk Serupa</h2></div><div class="grid-produk g6"><?php foreach ($serupa as $s) echo kartu_produk($s); ?></div></section>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
