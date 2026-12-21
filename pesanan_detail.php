<?php
require __DIR__ . '/includes/init.php';
require __DIR__ . '/includes/order_actions.php';
need_login('pelanggan');
$uid = (int) user()['id'];
$id = (int) (get('id') ?: post('id'));
$o = pesanan_milik($id, $uid);
if (!$o) tampil_error(404, 'Pesanan Tidak Ditemukan', 'Pesanan tidak ada atau bukan milik akun Anda.');

if (posted()) {
    try {
        switch (post('aksi')) {
            case 'batal':
                $alasan = post('alasan');
                if (!in_array($alasan, ALASAN_BATAL, true)) salah('Pilih alasan pembatalan.');
                if ($alasan === 'Lainnya') {        // REQ-06: pilihan "Lainnya" wajib disertai keterangan
                    $ket = preg_replace('/\s+/u', ' ', post('alasan_lain'));
                    if (mb_strlen($ket) < 5 || mb_strlen($ket) > 150) salah('Tuliskan alasan pembatalan pada kolom "Lainnya" (5 - 150 karakter).');
                    $alasan = "Lainnya: $ket";
                }
                if (!bisa_batal_pelanggan($o) || !batalkan($id, "Dibatalkan oleh pelanggan ($alasan).", $uid, true)) salah('Pesanan tidak dapat dibatalkan pada status ini.');
                flash('Pesanan berhasil dibatalkan.', 'info');
                break;
            case 'refund_tujuan':       // REQ-06: pelanggan mengisi rekening/e-wallet tujuan pengembalian dana
                if ($o['status_pesanan'] !== 'dibatalkan' || $o['status_refund'] !== 'menunggu') salah('Pesanan ini tidak sedang menunggu pengembalian dana.');
                $tujuan = preg_replace('/\s+/u', ' ', post('refund_tujuan'));
                if (mb_strlen($tujuan) < 8 || mb_strlen($tujuan) > 150) salah('Isi tujuan pengembalian dana: nama bank/e-wallet, nomor, dan atas nama (8 - 150 karakter).');
                q('UPDATE pesanan SET refund_tujuan = ? WHERE id_pesanan = ? AND status_refund = \'menunggu\'', [$tujuan, $id]);
                notif_admin("Pelanggan mengisi tujuan pengembalian dana pesanan {$o['kode_pesanan']}.", $id);
                flash('Tujuan pengembalian dana tersimpan. Admin akan mentransfer dan memberi kabar lewat notifikasi.');
                break;
            case 'bukti':
                if ($o['status_pesanan'] !== 'belum_bayar' || $o['metode_pembayaran'] === 'cod') salah('Pesanan ini tidak sedang menunggu pembayaran.');
                if (kena_batas("bukti:$uid", 20, 60)) salah('Terlalu banyak unggahan. Silakan coba lagi nanti.');
                $lama = val('SELECT bukti_transfer FROM pembayaran WHERE id_pesanan = ?', [$id]);
                $file = simpan_gambar('bukti', 'bukti', 1600) ?? salah('Pilih foto bukti pembayaran terlebih dahulu.');
                catat_percobaan("bukti:$uid");
                if (!unggah_bukti($id, $uid, $file)) { hapus_gambar($file); salah('Bukti tidak dapat diunggah. Batas waktu pembayaran mungkin sudah terlewati.'); }
                hapus_gambar($lama);
                flash('Bukti pembayaran terkirim. Admin akan segera memvalidasinya.');
                break;
            case 'terima':
                if (!selesaikan($id, $uid)) salah('Pesanan belum dapat dikonfirmasi pada status ini.');
                flash('Terima kasih! Pesanan Anda selesai. Yuk beri penilaian untuk produk dan layanan kami.');
                break;
            case 'nilai':
                if ($o['status_pesanan'] !== 'selesai') salah('Penilaian hanya dapat diberikan setelah pesanan selesai.');
                $pid = (int) post('id_produk'); $rating = (int) post('rating');
                if (!val('SELECT COUNT(*) FROM detail_pesanan WHERE id_pesanan = ? AND id_produk = ?', [$id, $pid])) salah('Produk tidak ada dalam pesanan ini.');
                if ($rating < 1 || $rating > 5) salah('Rating bintang wajib dipilih (1-5).');
                $label = implode(',', array_values(array_intersect(LABEL_ULASAN, array_filter((array) ($_POST['label'] ?? []), 'is_string'))));
                $foto = simpan_gambar('foto', 'ulasan', 1200);
                try {
                    q('INSERT INTO penilaian_produk (id_pengguna, id_produk, id_pesanan, rating, label, ulasan, foto, tanggal) VALUES (?,?,?,?,?,?,?,?)',
                        [$uid, $pid, $id, $rating, $label ?: null, mb_substr(post('ulasan'), 0, 1000) ?: null, $foto, now()]);
                } catch (PDOException $x) { hapus_gambar($foto); if ($x->getCode() === '23000') salah('Produk ini sudah Anda nilai sebelumnya.'); throw $x; }
                flash('Terima kasih! Penilaian Anda tersimpan dan tampil di halaman produk.');
                break;
            case 'beli_lagi':
                $n = 0;
                foreach (item_pesanan($id) as $d) {
                    $p = row("SELECT stok, status FROM produk WHERE id_produk = ?", [$d['id_produk']]);
                    $vid = (int) $d['id_varian'];
                    $stok = $vid ? (int) val('SELECT stok FROM varian_produk WHERE id_varian = ? AND id_produk = ?', [$vid, $d['id_produk']]) : (int) ($p['stok'] ?? 0);
                    if (!$p || $p['status'] !== 'aktif' || $stok < 1) continue;
                    $ada = row('SELECT id_keranjang, jumlah FROM keranjang WHERE id_pengguna = ? AND id_produk = ? AND id_varian = ?', [$uid, $d['id_produk'], $vid]);
                    if ($ada) q('UPDATE keranjang SET jumlah = ? WHERE id_keranjang = ?', [min($stok, $ada['jumlah'] + $d['jumlah']), $ada['id_keranjang']]);
                    else q('INSERT INTO keranjang (id_pengguna, id_produk, id_varian, jumlah) VALUES (?,?,?,?)', [$uid, $d['id_produk'], $vid, min($stok, $d['jumlah'])]);
                    $n++;
                }
                flash($n ? "$n produk dimasukkan ke keranjang." : 'Produk pada pesanan ini sedang tidak tersedia.', $n ? 'ok' : 'err');
                go($n ? 'keranjang.php' : 'pesanan_detail.php?id=' . $id);
        }
    } catch (RuntimeException $x) { flash($x->getMessage(), 'err'); }
    go('pesanan_detail.php?id=' . $id . (post('aksi') === 'bukti' ? '#bayar' : ''));
}

$byr = row('SELECT * FROM pembayaran WHERE id_pesanan = ?', [$id]) ?? [];
$item = item_pesanan($id);
$his = riwayat($id);
$nilai = array_column(rows('SELECT id_produk, rating FROM penilaian_produk WHERE id_pesanan = ?', [$id]), 'rating', 'id_produk');
$layanan = (bool) val('SELECT COUNT(*) FROM penilaian_layanan WHERE id_pesanan = ?', [$id]);
$belum = count($item) - count($nilai);
$st = $o['status_pesanan']; $cod = $o['metode_pembayaran'] === 'cod'; $ambil = $o['metode_pengambilan'] === 'ambil';
$langkah = ['dibuat' => 'Pesanan Dibuat'] + ($cod ? [] : ['bayar' => 'Pembayaran']) + ['diproses' => 'Diproses', 'kirim' => $ambil ? 'Siap Diambil' : 'Dikirim', 'selesai' => 'Selesai'];
$posisi = array_search(['belum_bayar' => 'bayar', 'menunggu_validasi' => 'bayar', 'diproses' => 'diproses', 'dikirim' => 'kirim', 'siap_diambil' => 'kirim', 'selesai' => 'selesai'][$st] ?? 'dibuat', array_keys($langkah));
$subtotal = array_sum(array_column($item, 'subtotal'));
$wa = preg_replace('/\D/', '', cfg('whatsapp')); if ($wa !== '' && $wa[0] === '0') $wa = '62' . substr($wa, 1);

$judul = 'Pesanan ' . $o['kode_pesanan']; $akun_aktif = 'pesanan'; $aktif = 'pesanan'; $noindex = true;
require __DIR__ . '/includes/header.php';
?>
<div class="wrap akun">
  <?php require __DIR__ . '/includes/side_akun.php'; ?>
  <div class="akun-main">
    <section class="box od-head">
      <div><a class="lnk sm" href="<?= url('pesanan.php') ?>"><?= icon('arrow-left', 14) ?> Kembali ke Pesanan Saya</a>
        <h1>Pesanan <?= e($o['kode_pesanan']) ?></h1><small class="muted">Dibuat <?= tgl($o['tanggal_pesan'], true) ?></small></div>
      <div class="od-act"><?= badge($st) ?><a class="btn btn-sm" href="<?= url('invoice.php?id=' . $id) ?>" target="_blank" rel="noopener"><?= icon('printer', 15) ?> Invoice</a></div>
    </section>

    <?php if ($st === 'dibatalkan'): ?>
      <section class="box alert err big"><?= icon('ban', 22) ?><div><b>Pesanan dibatalkan</b><p><?= e($o['alasan_batal'] ?: 'Pesanan ini telah dibatalkan.') ?></p></div></section>
      <?php if ($o['status_refund']): $rf = $o['status_refund'] === 'selesai'; ?>
      <section class="box refund <?= $rf ? 'selesai' : '' ?>" id="refund"><div class="box-h"><h2><?= icon('wallet', 20) ?> Pengembalian Dana</h2><span class="badge <?= $rf ? 's-refund-ok' : 's-refund' ?>"><?= $rf ? 'Sudah Dikembalikan' : 'Menunggu Diproses' ?></span></div>
        <p class="muted"><?= $rf ? 'Dana pesanan ini telah dikembalikan oleh admin.' : 'Pembayaran Anda akan dikembalikan penuh oleh admin galeri. Isi rekening/e-wallet tujuan agar dana bisa segera ditransfer.' ?></p>
        <dl class="kv2"><dt>Jumlah</dt><dd><b><?= rp($o['total_harga']) ?></b></dd>
          <dt>Tujuan</dt><dd><?= $o['refund_tujuan'] ? e($o['refund_tujuan']) : '<span class="muted">Belum diisi</span>' ?></dd>
          <?php if ($rf): ?><dt>Dikembalikan</dt><dd><?= tgl($o['refund_waktu'], true) ?></dd><dt>Keterangan</dt><dd><?= e($o['refund_catatan'] ?: '-') ?></dd><?php endif; ?></dl>
        <?php if (!$rf): ?><form method="post" class="inl-form" novalidate><?= csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="refund_tujuan">
          <input class="input" name="refund_tujuan" value="<?= e($o['refund_tujuan'] ?? '') ?>" maxlength="150" required placeholder="Mis. BSI 7123456789 a.n. Siti Rahma / DANA 0812xxxx a.n. ..." aria-label="Tujuan pengembalian dana">
          <button class="btn btn-p" type="submit" data-once><?= $o['refund_tujuan'] ? 'Perbarui' : 'Simpan' ?></button></form><?php endif; ?>
      </section>
      <?php endif; ?>
    <?php else: ?>
      <section class="box"><ol class="steps"><?php $i = 0; foreach ($langkah as $k => $nama): $kelas = $i < $posisi || $st === 'selesai' ? 'done' : ($i === $posisi ? 'now' : ''); ?>
        <li class="<?= $kelas ?>"><span class="dotc"><?= $kelas === 'done' ? icon('check', 16) : $i + 1 ?></span><b><?= e($nama) ?></b></li><?php $i++; endforeach; ?></ol></section>
    <?php endif; ?>

    <?php if ($st === 'belum_bayar'): ?>
    <section class="box pay" id="bayar">
      <div class="box-h"><h2><?= icon('wallet', 20) ?> Selesaikan Pembayaran</h2><?php if ($o['batas_bayar']): ?><span class="deadline" data-deadline="<?= e(date('c', strtotime($o['batas_bayar']))) ?>">Bayar sebelum <?= tgl($o['batas_bayar'], true) ?></span><?php endif; ?></div>
      <?php if (($byr['status_validasi'] ?? '') === 'ditolak'): ?><div class="alert err"><?= icon('alert', 18) ?><span><b>Bukti sebelumnya ditolak.</b> <?= e($byr['catatan_admin'] ?: 'Silakan unggah bukti pembayaran yang benar.') ?></span></div><?php endif; ?>
      <div class="pay-grid">
        <div class="pay-info">
          <p class="muted">Transfer tepat sesuai nominal berikut lalu unggah buktinya.</p>
          <div class="pay-amt"><span>Total yang harus dibayar</span><b><?= rp($o['total_harga']) ?></b><button type="button" class="chip" data-copy="<?= (int) $o['total_harga'] ?>"><?= icon('copy', 13) ?> Salin</button></div>
          <?php if ($o['metode_pembayaran'] === 'transfer'): ?>
            <div class="acc"><?= icon('bank', 22) ?><div><small>Bank <?= e(cfg('bank_nama')) ?></small><b><?= e(cfg('bank_no')) ?></b><small>a.n. <?= e(cfg('bank_an')) ?></small></div><button type="button" class="chip" data-copy="<?= e(cfg('bank_no')) ?>"><?= icon('copy', 13) ?> Salin</button></div>
          <?php else: ?>
            <div class="acc"><?= icon('wallet', 22) ?><div><small><?= e(cfg('ewallet_nama')) ?></small><b><?= e(cfg('ewallet_no')) ?></b><small>a.n. <?= e(cfg('ewallet_an')) ?></small></div><button type="button" class="chip" data-copy="<?= e(cfg('ewallet_no')) ?>"><?= icon('copy', 13) ?> Salin</button></div>
          <?php endif; ?>
        </div>
        <form method="post" enctype="multipart/form-data" class="pay-up">
          <?= csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="bukti">
          <label class="drop" data-drop><input type="file" name="bukti" accept="image/jpeg,image/png,image/webp" required data-preview="#prevBukti"><span class="drop-t"><?= icon('upload', 28) ?><b>Unggah Bukti Pembayaran</b><small>JPG, PNG, atau WEBP &bull; maks. 8 MB</small></span><img id="prevBukti" alt="Pratinjau bukti" hidden></label>
          <button class="btn btn-p btn-lg btn-block" type="submit" data-once>Kirim Bukti Pembayaran</button>
        </form>
      </div>
    </section>
    <?php elseif ($st === 'menunggu_validasi'): ?>
      <section class="box alert info big"><?= icon('clock', 22) ?><div><b>Menunggu validasi admin</b><p>Bukti pembayaran Anda sudah kami terima dan sedang diperiksa. Anda akan mendapat notifikasi setelah divalidasi.</p></div></section>
    <?php elseif ($cod && in_array($st, ['diproses', 'dikirim', 'siap_diambil'], true)): ?>
      <section class="box alert info big"><?= icon('cash', 22) ?><div><b>Bayar di tempat (COD)</b><p>Siapkan uang tunai <b><?= rp($o['total_harga']) ?></b> saat <?= $ambil ? 'mengambil pesanan di galeri' : 'pesanan diterima' ?>.<?= $st === 'diproses' ? ' Pesanan COD masih bisa dibatalkan selama berstatus Diproses, yaitu sebelum admin menekan ' . ($ambil ? '&ldquo;Tandai Siap Diambil&rdquo;' : '&ldquo;Kirim Pesanan&rdquo;') . '.' : '' ?></p></div></section>
    <?php endif; ?>

    <section class="box"><div class="box-h"><h2><?= icon('box', 20) ?> Rincian Produk</h2></div>
      <?php foreach ($item as $d): ?>
        <div class="co-item"><a href="<?= url('produk.php?id=' . $d['id_produk']) ?>" tabindex="-1" aria-hidden="true"><img src="<?= e(img($d['foto'])) ?>" alt="" loading="lazy"></a>
          <span><a href="<?= url('produk.php?id=' . $d['id_produk']) ?>"><b><?= e($d['nama_produk']) ?></b></a><?php if ($d['nama_varian']): ?><em>Varian: <?= e($d['nama_varian']) ?></em><?php endif; ?></span>
          <span><?= rp($d['harga']) ?> &times; <?= (int) $d['jumlah'] ?></span><b><?= rp($d['subtotal']) ?></b>
          <?php if ($st === 'selesai'): ?><span class="rate-act"><?= isset($nilai[$d['id_produk']]) ? stars((float) $nilai[$d['id_produk']], 13) : '<button type="button" class="btn btn-sm btn-p" data-modal="ratingModal" data-fill=\'' . e(json_encode(['id_produk' => (int) $d['id_produk'], 'nama' => $d['nama_produk']])) . '\'>Nilai</button>' ?></span><?php endif; ?></div>
      <?php endforeach; ?>
      <dl class="sum right"><dt>Subtotal produk</dt><dd><?= rp($subtotal) ?></dd><dt>Ongkos kirim</dt><dd><?= $o['ongkir'] ? rp($o['ongkir']) : 'Gratis' ?></dd></dl>
      <div class="sum-total"><span>Total Pesanan</span><strong><?= rp($o['total_harga']) ?></strong></div>
    </section>

    <div class="grid2">
      <section class="box"><div class="box-h"><h2><?= icon('pin', 20) ?> Pengambilan &amp; Pembayaran</h2></div>
        <dl class="kv2"><dt>Pengambilan</dt><dd><?= e(AMBIL[$o['metode_pengambilan']]) ?></dd>
          <dt><?= $ambil ? 'Lokasi galeri' : 'Alamat kirim' ?></dt><dd><?= e($ambil ? cfg('alamat_toko') . ' (' . cfg('jam_buka') . ')' : $o['alamat_pengiriman']) ?></dd>
          <?php if (!$ambil && $o['wilayah_kirim']): ?><dt>Kecamatan</dt><dd><?= e($o['wilayah_kirim']) ?><?= $o['jarak_km'] !== null ? ' (± ' . e(rtrim(rtrim(number_format((float) $o['jarak_km'], 1, ',', ''), '0'), ',')) . ' km)' : '' ?></dd><?php endif; ?>
          <dt>Pembayaran</dt><dd><?= e(BAYAR[$o['metode_pembayaran']]) ?> &mdash; <b><?= ['menunggu' => 'Belum divalidasi', 'diterima' => 'Lunas', 'ditolak' => 'Ditolak', 'cod' => 'Bayar saat terima'][$byr['status_validasi'] ?? 'menunggu'] ?? '-' ?></b></dd>
          <?php if ($o['catatan']): ?><dt>Catatan</dt><dd><?= e($o['catatan']) ?></dd><?php endif; ?>
          <?php if (!empty($byr['bukti_transfer'])): ?><dt>Bukti bayar</dt><dd><a href="<?= e(url('bukti.php?id=' . $id)) ?>" target="_blank" rel="noopener" class="lnk">Lihat bukti</a></dd><?php endif; ?></dl>
      </section>
      <section class="box"><div class="box-h"><h2><?= icon('history', 20) ?> Riwayat Status</h2></div>
        <ul class="timeline"><?php foreach (array_reverse($his) as $r): ?>
          <li><span class="dotc sm"></span><div><b><?= e(STATUS[$r['status']] ?? $r['status']) ?></b><p><?= e($r['keterangan']) ?></p><small class="muted"><?= tgl($r['waktu'], true) ?></small></div></li><?php endforeach; ?></ul>
      </section>
    </div>

    <section class="box od-foot">
      <div class="acts"><?= aksi_pesanan($o, $belum, $layanan, true) ?>
        <?php if (bisa_batal_pelanggan($o)): ?><button type="button" class="btn btn-sm btn-d" data-modal="batalModal">Batalkan Pesanan</button><?php endif; ?>
        <a class="btn btn-sm" href="https://wa.me/6282334973337?text=<?= rawurlencode('Halo USG, saya mau tanya pesanan ' . $o['kode_pesanan']) ?>" target="_blank" rel="noopener"><?= icon('phone', 15) ?> Hubungi Penjual</a></div>
    </section>
  </div>
</div>

<?php if (bisa_batal_pelanggan($o)): ?>
<div class="modal" id="batalModal" hidden role="dialog" aria-modal="true"><form method="post" class="modal-box sm"><?= csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="batal">
  <button type="button" class="x" data-close aria-label="Tutup"><?= icon('x', 20) ?></button><h3>Batalkan Pesanan?</h3><p class="muted">Pilih alasan pembatalan. Stok akan dikembalikan dan pesanan tidak dapat dipulihkan.</p>
  <?php foreach (ALASAN_BATAL as $i => $a): ?><label class="opt tight"><input type="radio" name="alasan" value="<?= e($a) ?>" <?= $i === 0 ? 'checked' : '' ?> <?= $a === 'Lainnya' ? 'data-lain' : '' ?>><span><?= e($a) ?></span></label><?php endforeach; ?>
  <div class="fld alasan-lain" data-lain-box hidden><label for="alasanLain">Tuliskan alasan Anda</label><textarea class="input" id="alasanLain" name="alasan_lain" rows="2" minlength="5" maxlength="150" placeholder="Mis. pesanan dobel / ingin ganti metode pembayaran"></textarea></div>
  <div class="modal-act"><button type="button" class="btn" data-close>Tidak Jadi</button><button class="btn btn-d" type="submit">Ya, Batalkan</button></div></form></div>
<?php endif; ?>
<?php if ($st === 'selesai'): ?>
<div class="modal" id="ratingModal" hidden role="dialog" aria-modal="true"><form method="post" enctype="multipart/form-data" class="modal-box" id="nilai"><?= csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="nilai"><input type="hidden" name="id_produk" data-f="id_produk">
  <button type="button" class="x" data-close aria-label="Tutup"><?= icon('x', 20) ?></button><h3>Nilai Produk</h3><p class="muted" data-f="nama" data-t></p>
  <div class="starpick" role="radiogroup" aria-label="Rating"><?php for ($s = 5; $s >= 1; $s--): ?><input type="radio" name="rating" id="rt<?= $s ?>" value="<?= $s ?>"><label for="rt<?= $s ?>" title="<?= $s ?> bintang"><?= icon('star', 34, 'star') ?></label><?php endfor; ?></div>
  <div class="tags pick"><?php foreach (LABEL_ULASAN as $l): ?><label class="chip"><input type="checkbox" name="label[]" value="<?= e($l) ?>"><span><?= e($l) ?></span></label><?php endforeach; ?></div>
  <label class="fld"><span>Ulasan (opsional)</span><textarea class="input" name="ulasan" rows="3" maxlength="1000" placeholder="Ceritakan pengalaman Anda dengan produk ini"></textarea></label>
  <label class="drop sm" data-drop><input type="file" name="foto" accept="image/jpeg,image/png,image/webp" data-preview="#prevUlasan" data-maks="2"><span class="drop-t"><?= icon('camera', 22) ?><b>Tambah Foto (opsional)</b><small>JPG, PNG, atau WEBP &bull; maks. 2 MB</small></span><img id="prevUlasan" alt="Pratinjau foto" hidden></label>
  <div class="modal-act"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-p" type="submit" data-once>Kirim Penilaian</button></div></form></div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
