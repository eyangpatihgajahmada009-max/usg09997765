<?php
require __DIR__ . '/includes/init.php';

$kat = (int) get('kat'); $cari = mb_substr(preg_replace('/\s+/u', ' ', get('q')), 0, 80); $urut = get('urut', 'laris');
$min = max(0, (int) preg_replace('/\D/', '', get('min'))); $max = max(0, (int) preg_replace('/\D/', '', get('max')));
if ($min && $max && $min > $max) [$min, $max] = [$max, $min];          // pengguna tertukar mengisi min/maks: tukar otomatis
const URUT = ['laris' => 'Terlaris', 'baru' => 'Terbaru', 'murah' => 'Harga Terendah', 'mahal' => 'Harga Tertinggi', 'rating' => 'Rating Tertinggi'];
if (!isset(URUT[$urut])) $urut = 'laris';
/* REQ-11: aturan urutan bila nilainya sama (tie-breaker), berurutan dari kiri ke kanan:
   Terlaris  : terjual terbanyak -> rating tertinggi -> jumlah penilaian terbanyak -> produk terbaru
   Rating    : rating tertinggi (1 desimal) -> jumlah penilaian terbanyak -> terjual terbanyak -> produk terbaru; produk tanpa penilaian di akhir
   Terbaru   : tanggal ditambahkan terbaru -> produk terbaru (ID)
   Harga     : harga -> terjual terbanyak -> produk terbaru */
$orderby = ['laris' => 'p.terjual DESC, ROUND(r, 1) DESC, n DESC, p.id_produk DESC', 'baru' => 'p.created_at DESC, p.id_produk DESC', 'murah' => 'p.harga ASC, p.terjual DESC, p.id_produk DESC',
            'mahal' => 'p.harga DESC, p.terjual DESC, p.id_produk DESC', 'rating' => '(n > 0) DESC, ROUND(r, 1) DESC, n DESC, p.terjual DESC, p.id_produk DESC'][$urut];

/* Kata kunci yang persis sama dengan nama kategori (mis. "Tas", "aksesoris") langsung dibuka sebagai filter kategori,
   sehingga hasilnya hanya produk di kategori tersebut, bukan semua produk yang deskripsinya kebetulan memuat kata itu. */
if ($cari !== '' && !$kat) {
    $kat_cocok = (int) val('SELECT id_kategori FROM kategori WHERE LOWER(nama_kategori) = ?', [mb_strtolower(trim($cari))]);
    if ($kat_cocok) go('index.php?' . http_build_query(array_filter(['kat' => $kat_cocok, 'min' => $min, 'max' => $max, 'urut' => $urut === 'laris' ? '' : $urut])) . '#produk');
}

$w = ["p.status = 'aktif'"]; $par = [];
if ($kat) { $w[] = 'p.id_kategori = ?'; $par[] = $kat; }
/* REQ-11: pencarian "MENGANDUNG kata kunci" (substring, huruf besar/kecil tidak dibedakan) pada NAMA PRODUK dan KATEGORI,
   mis. "umbler" atau "tumbler" sama-sama menemukan "Unusa Tumbler". Pada DESKRIPSI kata kunci dicocokkan per awal kata,
   agar "tas" tidak ikut menampilkan produk yang deskripsinya memuat "kualitas"/"aktivitas". Bila lebih dari satu kata
   (maks. 5), setiap kata harus ditemukan. Tanda baca diperlakukan sebagai spasi. */
$kata_sql = fn(string $kol) => "CONCAT(' ', REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE($kol, '\n', ' '), '-', ' '), '/', ' '), '(', ' '), ',', ' '), '.', ' '))";
foreach (array_slice(preg_split('/[\s\-\/(),.]+/u', $cari, -1, PREG_SPLIT_NO_EMPTY), 0, 5) as $kata) {
    $w[] = "(p.nama_produk LIKE ? ESCAPE '!' OR k.nama_kategori LIKE ? ESCAPE '!' OR " . $kata_sql('p.deskripsi') . " LIKE ? ESCAPE '!')";
    array_push($par, like($kata), like($kata), '% ' . substr(like($kata), 1));     // like() = "%kata%" (mengandung); deskripsi: "% kata%" (awal kata)
}
if ($min) { $w[] = 'p.harga >= ?'; $par[] = $min; }
if ($max) { $w[] = 'p.harga <= ?'; $par[] = $max; }
$where = implode(' AND ', $w);

$total = (int) val("SELECT COUNT(*) FROM produk p JOIN kategori k ON k.id_kategori = p.id_kategori WHERE $where", $par);
$page = min(halaman(), max(1, (int) ceil($total / PER_PAGE)));
$produk = rows(SQL_PRODUK . " WHERE $where ORDER BY $orderby LIMIT " . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE), $par);
$kategori = rows('SELECT k.*, (SELECT COUNT(*) FROM produk p WHERE p.id_kategori = k.id_kategori AND p.status = \'aktif\') AS jml FROM kategori k ORDER BY k.id_kategori');
$filter = $kat || $cari !== '' || $min || $max;
$nama_kat = $kat ? (array_column($kategori, 'nama_kategori', 'id_kategori')[$kat] ?? '') : '';
$laris = (!$filter && $page === 1) ? rows(SQL_PRODUK . " WHERE p.status = 'aktif' AND p.stok > 0 ORDER BY p.terjual DESC, ROUND(r, 1) DESC, n DESC, p.id_produk DESC LIMIT 6") : [];
$gratis = (int) cfg('gratis_ongkir_min');

$judul = $cari !== '' ? "Hasil pencarian \"$cari\"" : ($nama_kat ?: '');
if ($page > 1) $judul = ($judul ?: 'Semua Produk') . " - Halaman $page";
$desk = $nama_kat ? "Belanja $nama_kat resmi UNUSA di " . cfg('nama_toko') . '. Bayar COD atau transfer, ambil di galeri atau dikirim.' : null;
$aktif = 'beranda'; $head_extra = ($cari !== '' || $min || $max) ? '<meta name="robots" content="noindex, follow">' : '';
require __DIR__ . '/includes/header.php';
/* $o (nilai baru) harus berada di KIRI operator "+" agar menimpa nilai lama. Sebelumnya terbalik, sehingga semua chip
   "Urutkan" tetap membawa urutan lama dan tampak tidak berfungsi. */
$qs = fn(array $o) => '?' . http_build_query(array_filter($o + ['q' => $cari, 'kat' => $kat, 'min' => $min, 'max' => $max, 'urut' => $urut === 'laris' ? '' : $urut], fn($v) => $v !== '' && $v !== 0 && $v !== null));
?>
<h1 class="sr"><?= e($judul ?: cfg('nama_toko') . ' - Toko Souvenir Resmi UNUSA') ?></h1>
<?php if (!$filter && $page === 1):
  $foto_hero = array_values(array_filter(array_column($laris, 'foto')));
  $art = fn(array $f, string $ikon) => $f ? '<div class="sl-photos">' . implode('', array_map(fn($x) => '<img src="' . e(img($x)) . '" alt="" loading="lazy" width="220" height="220">', array_slice($f, 0, 2))) . '</div>' : '<div class="sl-art">' . icon($ikon, 150) . '</div>';
  $i_wisuda = array_search('Wisuda', array_column($kategori, 'nama_kategori'), true);
?>
<section class="wrap hero">
  <div class="slider" data-slider aria-roledescription="carousel" aria-label="Banner promo">
    <div class="slides">
      <a class="slide s1" href="#produk"><div class="sl-txt"><small><?= icon('sparkle', 13) ?> Koleksi Resmi</small><h2>Souvenir Kebanggaan Sivitas UNUSA</h2><p>Kaos, mug, tumbler, tas, dan aksesoris dengan kualitas terbaik.</p><span class="btn btn-gold">Belanja Sekarang <?= icon('chevron', 16) ?></span></div><?= $art(array_slice($foto_hero, 0, 2), 'shirt') ?></a>
      <a class="slide s2" href="#produk"><div class="sl-txt"><small><?= icon('truck', 13) ?> Promo 11.11 &ndash; 12.12</small><h2><?= $gratis ? 'Gratis Ongkir Min. ' . rp($gratis) : 'Belanja Hemat Akhir Tahun' ?></h2><p>Bayar di tempat (COD) atau ambil langsung di galeri tanpa ongkir.</p><span class="btn btn-gold">Lihat Produk <?= icon('chevron', 16) ?></span></div><?= $art(array_slice($foto_hero, 2, 2), 'truck') ?></a>
      <a class="slide s3" href="<?= e(url('index.php' . ($i_wisuda !== false ? '?kat=' . $kategori[$i_wisuda]['id_kategori'] : ''))) ?>#produk"><div class="sl-txt"><small><?= icon('cap', 13) ?> Spesial Wisuda</small><h2>Hampers &amp; Souvenir Wisuda</h2><p>Kenang-kenangan manis untuk hari yang tak terlupakan.</p><span class="btn btn-gold">Pilih Hadiah <?= icon('chevron', 16) ?></span></div><?= $art(array_slice($foto_hero, 4, 2), 'cap') ?></a>
    </div>
    <button type="button" class="sl-nav prev" aria-label="Banner sebelumnya"><?= icon('chevron', 22, 'flip') ?></button>
    <button type="button" class="sl-nav next" aria-label="Banner berikutnya"><?= icon('chevron', 22) ?></button>
    <div class="dots" role="tablist"></div>
  </div>
  <div class="hero-side">
    <a class="tile t1" href="#produk"><span class="tile-ic"><?= icon('cash', 26) ?></span><div><b>Bayar di Tempat</b><span>COD tersedia untuk semua produk</span></div><?= icon('chevron', 18, 'tile-go') ?></a>
    <a class="tile t2" href="#produk"><span class="tile-ic"><?= icon('store', 26) ?></span><div><b>Ambil di Galeri</b><span>Tanpa ongkir, siap diambil</span></div><?= icon('chevron', 18, 'tile-go') ?></a>
  </div>
</section>
<section class="wrap perks" aria-label="Keunggulan">
  <div><span class="pk-ic"><?= icon('badge-check', 20) ?></span><span><b>100% Resmi UNUSA</b><small>Produk orisinal galeri</small></span></div>
  <div><span class="pk-ic"><?= icon('cash', 20) ?></span><span><b>COD &amp; Transfer</b><small>Bayar sesuai kenyamanan</small></span></div>
  <div><span class="pk-ic"><?= icon('truck', 20) ?></span><span><b><?= $gratis ? 'Gratis Ongkir' : 'Kirim ke Alamat' ?></b><small><?= $gratis ? 'Min. belanja ' . rp($gratis) : 'Ongkir mulai ' . rp(ongkir_mulai()) ?></small></span></div>
  <div><span class="pk-ic"><?= icon('clock', 20) ?></span><span><b>Pantau Pesanan</b><small>Status real-time</small></span></div>
</section>
<?php endif; ?>

<?php if (!$filter): /* saat menyaring, kategori cukup dari baris kategori di header agar hasil langsung terlihat */ ?>
<section class="wrap box" id="kategori">
  <div class="box-h"><h2>Kategori</h2></div>
  <div class="cats">
    <?php foreach ($kategori as $k): ?>
      <a class="cat <?= $kat === (int) $k['id_kategori'] ? 'on' : '' ?>" href="<?= e(url('index.php?kat=' . $k['id_kategori'])) ?>#produk"<?= $kat === (int) $k['id_kategori'] ? ' aria-current="page"' : '' ?>><span class="cat-ic"><?= icon($k['ikon'], 26) ?></span><span class="cat-nm"><?= e($k['nama_kategori']) ?></span><small class="cat-n"><?= (int) $k['jml'] ?> produk</small></a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($laris): ?>
<section class="wrap box">
  <div class="box-h"><h2><?= icon('bolt', 20, 'on gold') ?> Produk Terlaris</h2><a class="lnk" href="<?= e(url('index.php?urut=laris')) ?>#produk">Lihat semua <?= icon('chevron', 14) ?></a></div>
  <div class="grid-produk g6"><?php foreach ($laris as $p) echo kartu_produk($p); ?></div>
</section>
<?php endif; ?>

<?php
  /* filter aktif ditampilkan sebagai chip yang bisa dihapus satu per satu */
  $afil = [];
  if ($kat && $nama_kat !== '') $afil[] = ['Kategori: ' . $nama_kat, $qs(['kat' => '', 'page' => ''])];
  if ($cari !== '') $afil[] = ['Kata kunci: “' . $cari . '”', $qs(['q' => '', 'page' => ''])];
  if ($min || $max) $afil[] = ['Harga: ' . ($min && $max ? rp($min) . ' – ' . rp($max) : ($min ? '≥ ' . rp($min) : '≤ ' . rp($max))), $qs(['min' => '', 'max' => '', 'page' => ''])];
  $preset = [[0, 25000, '< 25rb'], [25000, 50000, '25rb – 50rb'], [50000, 100000, '50rb – 100rb'], [100000, 0, '> 100rb']];
?>
<section class="wrap box katalog" id="produk" data-katalog aria-live="polite">
  <div class="box-h">
    <h2><?= $cari !== '' ? 'Hasil untuk &ldquo;' . e($cari) . '&rdquo;' : ($nama_kat ? e($nama_kat) : 'Semua Produk') ?> <small class="muted"><?= number_format($total, 0, ',', '.') ?> produk</small></h2>
    <?php if ($filter): ?><a class="lnk" href="<?= url('index.php') ?>#produk"><?= icon('x', 14) ?> Hapus semua filter</a><?php endif; ?>
  </div>
  <div class="sortbar">
    <div class="sort-l"><span class="lbl"><?= icon('filter', 15) ?> Urutkan</span>
      <div class="seg" role="group" aria-label="Urutkan produk">
        <?php foreach (URUT as $k => $v): ?><a class="chip <?= $urut === $k ? 'on' : '' ?>" href="<?= e($qs(['urut' => $k === 'laris' ? '' : $k, 'page' => ''])) ?>#produk"<?= $urut === $k ? ' aria-current="true"' : '' ?> data-ajax><?= e($v) ?></a><?php endforeach; ?>
      </div>
    </div>
    <form class="pf" method="get" action="<?= url('index.php') ?>#produk" data-ajax>
      <?php foreach (['q' => $cari, 'kat' => $kat, 'urut' => $urut === 'laris' ? '' : $urut] as $k => $v) if ($v) echo '<input type="hidden" name="' . $k . '" value="' . e($v) . '">'; ?>
      <label class="rp-in"><span>Rp</span><input class="input sm" type="number" name="min" value="<?= $min ?: '' ?>" placeholder="Min" min="0" inputmode="numeric" aria-label="Harga minimum"></label><span class="pf-sep">&ndash;</span>
      <label class="rp-in"><span>Rp</span><input class="input sm" type="number" name="max" value="<?= $max ?: '' ?>" placeholder="Maks" min="0" inputmode="numeric" aria-label="Harga maksimum"></label>
      <button class="btn btn-sm btn-p" type="submit">Terapkan</button>
    </form>
  </div>
  <div class="presets-h" aria-label="Rentang harga cepat">
    <span class="lbl">Rentang harga:</span>
    <?php foreach ($preset as [$a, $b, $t]): $on = $min === $a && $max === $b; ?><a class="chip sm <?= $on ? 'on' : '' ?>" href="<?= e($qs($on ? ['min' => '', 'max' => '', 'page' => ''] : ['min' => $a ?: '', 'max' => $b ?: '', 'page' => ''])) ?>#produk" data-ajax><?= e($t) ?></a><?php endforeach; ?>
  </div>
  <?php if ($afil): ?>
  <div class="afil" aria-label="Filter aktif">
    <?php foreach ($afil as [$t, $h]): ?><a class="afil-chip" href="<?= e($h) ?>#produk" data-ajax aria-label="Hapus filter <?= e($t) ?>"><?= e($t) ?> <?= icon('x', 13) ?></a><?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php if ($produk): ?>
    <div class="grid-produk<?= $kat ? ' tanpa-kat' : '' ?>"><?php foreach ($produk as $p) echo kartu_produk($p); ?></div>
    <?= pager($total, $page, PER_PAGE, '#produk') ?>
  <?php else: ?>
    <div class="empty"><?= icon('search', 56) ?><h3>Produk tidak ditemukan</h3><p>Coba kata kunci lain, pilih kategori berbeda, atau hapus filter harga.</p><a class="btn btn-p" href="<?= url('index.php') ?>#produk">Lihat Semua Produk</a></div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
