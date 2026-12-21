<?php
require dirname(__DIR__) . '/includes/init.php';
need_izin('pengaturan');
/** kunci => [label, jenis, batas/hint]. Jenis: t = teks, n = angka (min, maks), e = email, w = no. HP */
const BIDANG = [
    'Informasi Toko' => [
        'nama_toko' => ['Nama Toko', 't', [3, 80]], 'alamat_toko' => ['Alamat', 't', [0, 200]], 'jam_buka' => ['Jam Operasional', 't', [0, 100]],
        'whatsapp' => ['WhatsApp / Telepon', 'w', null], 'email_toko' => ['Email Toko', 'e', null],
        'pengumuman' => ['Teks Pengumuman Beranda <small>(pisahkan dengan tanda | )</small>', 't', [0, 250]]],
    'Pengiriman &amp; Pesanan' => [
        'ongkir' => ['Ongkos Kirim (Rp)', 'n', [0, 500000]], 'gratis_ongkir_min' => ['Gratis Ongkir Mulai Belanja (Rp) <small>(0 = nonaktif)</small>', 'n', [0, 100000000]],
        'batas_bayar_jam' => ['Batas Waktu Pembayaran (jam)', 'n', [1, 168]], 'selesai_otomatis_hari' => ['Pesanan Selesai Otomatis Setelah (hari)', 'n', [1, 30]]],
    'Rekening Pembayaran' => [
        'bank_nama' => ['Nama Bank', 't', [0, 40]], 'bank_no' => ['Nomor Rekening', 't', [0, 30]], 'bank_an' => ['Atas Nama Rekening', 't', [0, 60]],
        'ewallet_nama' => ['E-Wallet / QRIS', 't', [0, 40]], 'ewallet_no' => ['Nomor E-Wallet', 't', [0, 30]], 'ewallet_an' => ['Atas Nama E-Wallet', 't', [0, 60]]],
    'Tampilan' => [
        'tema' => ['Tema Tampilan <small>(warna seluruh situs, termasuk panel admin)</small>', 's', null],
        'animasi_latar' => ['Animasi Latar <small>(pilih &ldquo;Selalu hidup&rdquo; bila gradasi tampak diam karena animasi di Windows/HP dimatikan)</small>', 's', null]],
];
/* Pilihan tetap untuk jenis 's' (daftar putih: nilai di luar daftar ditolak) */
$PILIH = ['tema' => array_map(fn($t) => $t[0], TEMA), 'animasi_latar' => ['1' => 'Hidup (ikuti pengaturan gerak perangkat)', '2' => 'Selalu hidup (abaikan pengaturan perangkat)', '0' => 'Mati (latar diam)']];

if (posted()) {
    need_izin('pengaturan', 'ubah');
    try {
        $baru = [];
        foreach (BIDANG as $grup) foreach ($grup as $k => [$label, $jenis, $batas]) {
            $v = post($k); $l = strip_tags($label);
            if ($jenis === 'n') { if (!preg_match('/^\d{1,9}$/', $v) || (int) $v < $batas[0] || (int) $v > $batas[1]) salah("$l harus berupa angka $batas[0] - " . number_format($batas[1], 0, ',', '.') . '.'); $v = (string) (int) $v; }
            elseif ($jenis === 'e') { if ($v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) salah("$l tidak valid."); }
            elseif ($jenis === 's') { if (!isset($PILIH[$k][$v])) salah("$l tidak valid."); }
            elseif ($jenis === 'w') { if ($v !== '' && !preg_match('/^[+\d][\d\s\-()]{5,19}$/', $v)) salah("$l tidak valid. Contoh: 081234567890."); }
            elseif (mb_strlen($v) < $batas[0] || mb_strlen($v) > $batas[1]) salah("$l harus " . ($batas[0] ? "$batas[0] - " : 'maksimal ') . "$batas[1] karakter.");
            $baru[$k] = $v;
        }
        transaksi(function () use ($baru) { foreach ($baru as $k => $v) cfg_simpan($k, $v); });
        catat('pengaturan_ubah', implode(', ', array_keys($baru)));
        flash('Pengaturan toko berhasil disimpan.');
        back();
    } catch (RuntimeException $x) { $err = $x->getMessage(); $f = $_POST; }
}
$judul = 'Pengaturan Toko'; $menu_aktif = 'pengaturan';
require __DIR__ . '/_header.php';
$ubah = can('pengaturan', 'ubah');
?>
<?= field_error($err ?? null) ?>
<form method="post" data-once autocomplete="off"><?= csrf() ?>
<?php foreach (BIDANG as $grup => $bidang): ?>
  <section class="card form-card"><div class="card-h"><h2><?= $grup ?></h2></div>
    <div class="fgrid2"><?php foreach ($bidang as $k => [$label, $jenis, $batas]): $v = $f[$k] ?? cfg($k); ?>
      <div class="fld <?= in_array($k, ['alamat_toko', 'pengumuman', 'tema'], true) ? 'wide' : '' ?>"><label <?= $k === 'tema' ? '' : 'for="s_' . $k . '"' ?> id="l_<?= $k ?>"><?= $label ?></label>
        <?php if ($k === 'tema'): $v = isset(TEMA[$v]) ? $v : 'hijau'; ?>
        <div class="tema-pick" role="radiogroup" aria-labelledby="l_<?= $k ?>"><?php foreach (TEMA as $tk => [$tn]): ?>
          <label class="tema-opt"><input type="radio" name="tema" value="<?= e($tk) ?>" <?= $v === $tk ? 'checked' : '' ?> <?= $ubah ? '' : 'disabled' ?>>
            <span class="tema-sw" data-tema="<?= e($tk) ?>"><i></i><i></i><i></i></span><b><?= e($tn) ?></b></label>
        <?php endforeach; ?></div>
        <?php elseif ($jenis === 's'): $v = isset($PILIH[$k][$v]) ? $v : '1'; ?>
        <select class="input" id="s_<?= $k ?>" name="<?= $k ?>" <?= $ubah ? '' : 'disabled' ?>><?php foreach ($PILIH[$k] as $ok => $on): ?><option value="<?= e($ok) ?>" <?= (string) $v === (string) $ok ? 'selected' : '' ?>><?= e($on) ?></option><?php endforeach; ?></select>
        <?php else: ?>
        <input class="input" id="s_<?= $k ?>" name="<?= $k ?>" value="<?= e($v) ?>" <?= $jenis === 'n' ? 'inputmode="numeric"' : ($jenis === 'e' ? 'type="email"' : '') ?> <?= $jenis === 'n' || $k === 'nama_toko' ? 'required' : '' ?> <?= $ubah ? '' : 'disabled' ?>>
        <?php endif; ?></div>
    <?php endforeach; ?></div></section>
<?php endforeach; ?>
  <?php if ($ubah): ?><div class="form-act sticky"><button class="btn btn-p btn-lg" type="submit"><?= icon('check', 16) ?> Simpan Pengaturan</button></div><?php endif; ?>
</form>
<?php require __DIR__ . '/_footer.php'; ?>
