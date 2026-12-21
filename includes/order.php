<?php
/**
 * Logika pesanan. Semua perubahan status melewati pindah(): UPDATE bersyarat (status asal harus cocok) sehingga
 * dua permintaan bersamaan tidak bisa menghasilkan efek ganda (stok ganda, terjual ganda, dsb.).
 */

/* ---------- notifikasi ---------- */
function notif(int $uid, string $pesan, ?int $oid = null): void
{
    q('INSERT INTO notifikasi (id_pengguna, id_pesanan, pesan, tanggal) VALUES (?,?,?,?)', [$uid, $oid, mb_substr($pesan, 0, 250), now()]);
}
function notif_admin(string $pesan, ?int $oid = null): void
{
    foreach (rows("SELECT p.id_pengguna FROM pengguna p JOIN hak_akses h ON h.id_hak_akses = p.id_hak_akses WHERE h.kode IN ('admin','superadmin') AND p.status_akun = 'aktif'") as $a)
        notif((int) $a['id_pengguna'], $pesan, $oid);
}

/* ---------- stok ---------- */
/** Ubah stok secara atomik ($delta negatif = kurangi). false bila stok tidak mencukupi. Panggil di dalam transaksi(). */
function stok_ubah(int $pid, int $vid, int $delta): bool
{
    if ($vid > 0) {
        if (!q('UPDATE varian_produk SET stok = stok + ? WHERE id_varian = ? AND id_produk = ? AND stok + ? >= 0', [$delta, $vid, $pid, $delta])->rowCount())
            return $delta > 0 && !val('SELECT COUNT(*) FROM varian_produk WHERE id_varian = ?', [$vid]);   // varian sudah dihapus admin: abaikan pengembalian
    }
    return q('UPDATE produk SET stok = stok + ? WHERE id_produk = ? AND stok + ? >= 0', [$delta, $pid, $delta])->rowCount() === 1;
}
function stok_total_varian(int $pid): void      // jaga produk.stok = jumlah stok varian
{
    if (val('SELECT COUNT(*) FROM varian_produk WHERE id_produk = ?', [$pid]))
        q('UPDATE produk SET stok = (SELECT COALESCE(SUM(stok), 0) FROM varian_produk WHERE id_produk = ?) WHERE id_produk = ?', [$pid, $pid]);
}

/* ---------- keranjang ---------- */
function keranjang(int $uid): array
{
    $r = rows('SELECT k.id_keranjang, k.id_produk, k.id_varian, k.jumlah, p.nama_produk, p.harga, p.foto, p.status,
                      (SELECT COUNT(*) FROM varian_produk x WHERE x.id_produk = p.id_produk) AS n_varian,
                      v.nama AS varian, CASE WHEN k.id_varian > 0 THEN COALESCE(v.stok, 0) ELSE p.stok END AS stok
               FROM keranjang k JOIN produk p ON p.id_produk = k.id_produk LEFT JOIN varian_produk v ON v.id_varian = k.id_varian
               WHERE k.id_pengguna = ? ORDER BY k.id_keranjang DESC', [$uid]);
    foreach ($r as &$b) {
        if ($b['n_varian'] > 0 && !$b['id_varian']) $b['stok'] = 0;          // varian ditambahkan setelah item masuk keranjang
        $b['ok'] = $b['status'] === 'aktif' && $b['stok'] > 0;
        $b['subtotal'] = $b['harga'] * $b['jumlah'];
    }
    return $r;
}
function hitung_ongkir(int $subtotal, string $ambil): int
{
    $min = (int) cfg('gratis_ongkir_min');
    return $ambil !== 'dikirim' || ($min > 0 && $subtotal >= $min) ? 0 : (int) cfg('ongkir', '10000');
}

/* ---------- query pesanan ---------- */
function pesanan_milik(int $id, int $uid): ?array { return row('SELECT * FROM pesanan WHERE id_pesanan = ? AND id_pengguna = ?', [$id, $uid]); }
function item_pesanan(int $id): array
{
    return rows('SELECT d.*, p.foto FROM detail_pesanan d JOIN produk p ON p.id_produk = d.id_produk WHERE d.id_pesanan = ? ORDER BY d.id_detail', [$id]);
}
function riwayat(int $id): array { return rows('SELECT r.*, u.nama FROM riwayat_pesanan r LEFT JOIN pengguna u ON u.id_pengguna = r.id_pengguna WHERE r.id_pesanan = ? ORDER BY r.waktu, r.id_riwayat', [$id]); }
function catat_riwayat(int $id, string $status, string $ket, ?int $oleh): void
{
    q('INSERT INTO riwayat_pesanan (id_pesanan, status, keterangan, id_pengguna, waktu) VALUES (?,?,?,?,?)', [$id, $status, mb_substr($ket, 0, 250), $oleh, now()]);
}

/** Klaim transisi status secara atomik. true hanya bila status saat ini salah satu dari $dari. */
function pindah(int $id, array $dari, string $ke, string $ket, ?int $oleh = null, array $set = []): bool
{
    $kolom = 'status_pesanan = ?'; $par = [$ke];
    foreach ($set as $k => $v) { $kolom .= ", $k = ?"; $par[] = $v; }        // nama kolom berasal dari kode, bukan input
    $n = q("UPDATE pesanan SET $kolom WHERE id_pesanan = ? AND status_pesanan IN (" . marks($dari) . ')', [...$par, $id, ...$dari])->rowCount();
    if ($n !== 1) return false;
    catat_riwayat($id, $ke, $ket, $oleh);
    return true;
}

/* ---------- pembuatan pesanan ---------- */
function kode_pesanan(): string
{
    do {
        $k = 'USG' . date('ymd');
        for ($i = 0; $i < 5; $i++) $k .= 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0, 31)];
    } while (val('SELECT COUNT(*) FROM pesanan WHERE kode_pesanan = ?', [$k]));
    return $k;
}

/** $baris = hasil keranjang() yang dipilih. Mengembalikan [id_pesanan, kode]. Melempar RuntimeException berisi pesan untuk pelanggan. */
function buat_pesanan(int $uid, array $baris, string $ambil, string $alamat, string $bayar, string $catatan): array
{
    if (!$baris) salah('Pilih minimal satu produk untuk di-checkout.');
    if (!isset(AMBIL[$ambil]) || !isset(BAYAR[$bayar])) salah('Metode pengambilan atau pembayaran tidak valid.');
    if ($ambil === 'dikirim' && mb_strlen($alamat) < 10) salah('Alamat pengiriman wajib diisi lengkap (minimal 10 karakter).');

    usort($baris, fn($a, $b) => [(int) $a['id_produk'], (int) $a['id_varian']] <=> [(int) $b['id_produk'], (int) $b['id_varian']]);   // urutan kunci baris stok yang sama di semua transaksi = bebas deadlock
    return transaksi(function () use ($uid, $baris, $ambil, $alamat, $bayar, $catatan) {
        // klaim baris keranjang lebih dulu: bila dua permintaan bersamaan (klik ganda), hanya satu yang berhasil
        if (q('DELETE FROM keranjang WHERE id_pengguna = ? AND id_keranjang IN (' . marks($baris) . ')', [$uid, ...array_column($baris, 'id_keranjang')])->rowCount() !== count($baris))
            salah('Keranjang Anda sudah berubah atau pesanan ini sudah diproses. Silakan periksa menu Pesanan Saya.');
        $sub = 0; $detail = [];
        foreach ($baris as $b) {
            $p = row('SELECT nama_produk, harga, status FROM produk WHERE id_produk = ?', [$b['id_produk']]);
            $nama = $p['nama_produk'] ?? 'Produk';
            if (!$p || $p['status'] !== 'aktif') salah("\"$nama\" sudah tidak tersedia. Hapus dari keranjang lalu coba lagi.");
            $nv = (int) val('SELECT COUNT(*) FROM varian_produk WHERE id_produk = ?', [$b['id_produk']]);
            $v = $b['id_varian'] ? row('SELECT nama FROM varian_produk WHERE id_varian = ? AND id_produk = ?', [$b['id_varian'], $b['id_produk']]) : null;
            if ($nv && !$v) salah("Pilih varian untuk \"$nama\" terlebih dahulu.");
            if (!$nv) $b['id_varian'] = 0;
            if (!stok_ubah((int) $b['id_produk'], (int) $b['id_varian'], -(int) $b['jumlah']))
                salah("Stok \"$nama" . ($v ? " ({$v['nama']})" : '') . '" tidak mencukupi. Kurangi jumlahnya atau pilih produk lain.');
            $sub += $p['harga'] * $b['jumlah'];
            $detail[] = [$b['id_produk'], $b['id_varian'], $nama, $v['nama'] ?? null, $p['harga'], $b['jumlah'], $p['harga'] * $b['jumlah']];
        }
        if ($sub > 1_500_000_000) salah('Nilai pesanan terlalu besar. Kurangi jumlah barang lalu coba lagi.');
        $ongkir = hitung_ongkir($sub, $ambil);
        $cod = $bayar === 'cod';
        $kode = kode_pesanan();
        q('INSERT INTO pesanan (kode_pesanan, id_pengguna, tanggal_pesan, metode_pengambilan, alamat_pengiriman, metode_pembayaran, ongkir, total_harga, status_pesanan, catatan, batas_bayar)
           VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$kode, $uid, now(), $ambil, $ambil === 'dikirim' ? $alamat : null, $bayar, $ongkir, $sub + $ongkir,
            $cod ? 'diproses' : 'belum_bayar', $catatan !== '' ? mb_substr($catatan, 0, 250) : null,
            $cod ? null : date('Y-m-d H:i:s', time() + max(1, (int) cfg('batas_bayar_jam', '24')) * 3600)]);
        $id = (int) db()->lastInsertId();
        foreach ($detail as $d) q('INSERT INTO detail_pesanan (id_pesanan, id_produk, id_varian, nama_produk, nama_varian, harga, jumlah, subtotal) VALUES (?,?,?,?,?,?,?,?)', [$id, ...$d]);
        q('INSERT INTO pembayaran (id_pesanan, metode, status_validasi) VALUES (?,?,?)', [$id, $bayar, $cod ? 'cod' : 'menunggu']);
        catat_riwayat($id, $cod ? 'diproses' : 'belum_bayar', $cod ? 'Pesanan dibuat. Bayar di tempat (COD), pesanan langsung diproses.' : 'Pesanan dibuat. Menunggu pembayaran.', $uid);
        notif($uid, $cod ? "Pesanan $kode dibuat dan sedang diproses. Siapkan pembayaran tunai saat barang diterima." : "Pesanan $kode dibuat. Segera unggah bukti pembayaran sebelum batas waktu.", $id);
        notif_admin($cod ? "Pesanan COD baru $kode perlu diproses." : "Pesanan baru $kode menunggu pembayaran pelanggan.", $id);
        return [$id, $kode];
    });
}

/* ---------- transisi status ---------- */
function batalkan(int $id, string $alasan, ?int $oleh, bool $oleh_pelanggan = false): bool
{
    $dari = $oleh_pelanggan ? ['belum_bayar', 'diproses'] : ['belum_bayar', 'menunggu_validasi', 'diproses', 'dikirim', 'siap_diambil'];
    return transaksi(function () use ($id, $alasan, $oleh, $dari, $oleh_pelanggan) {
        $o = row('SELECT id_pengguna, kode_pesanan, metode_pembayaran, status_pesanan FROM pesanan WHERE id_pesanan = ?', [$id]);
        if (!$o || ($oleh_pelanggan && $o['status_pesanan'] === 'diproses' && $o['metode_pembayaran'] !== 'cod')) return false;   // pesanan transfer yang sudah dibayar hanya bisa dibatalkan admin
        if (!pindah($id, $dari, 'dibatalkan', $alasan, $oleh, ['alasan_batal' => mb_substr($alasan, 0, 250)])) return false;
        foreach (rows('SELECT id_produk, id_varian, jumlah FROM detail_pesanan WHERE id_pesanan = ? ORDER BY id_produk, id_varian', [$id]) as $d)
            stok_ubah((int) $d['id_produk'], (int) $d['id_varian'], (int) $d['jumlah']);
        $sudah_bayar = in_array($o['status_pesanan'], ['menunggu_validasi', 'diproses', 'dikirim', 'siap_diambil'], true) && $o['metode_pembayaran'] !== 'cod';
        notif((int) $o['id_pengguna'], "Pesanan {$o['kode_pesanan']} dibatalkan. $alasan" . ($sudah_bayar ? ' Hubungi admin untuk pengembalian dana.' : ''), $id);
        return true;
    });
}
function selesaikan(int $id, ?int $oleh, bool $otomatis = false): bool
{
    return transaksi(function () use ($id, $oleh, $otomatis) {
        $o = row('SELECT id_pengguna, kode_pesanan, metode_pembayaran FROM pesanan WHERE id_pesanan = ?', [$id]);
        if (!$o || !pindah($id, ['dikirim', 'siap_diambil'], 'selesai', $otomatis ? 'Selesai otomatis karena pesanan tidak dikonfirmasi pelanggan dalam batas waktu.' : 'Pesanan diterima pelanggan.', $oleh, ['tanggal_selesai' => now()])) return false;
        foreach (rows('SELECT id_produk, jumlah FROM detail_pesanan WHERE id_pesanan = ? ORDER BY id_produk', [$id]) as $d)
            q('UPDATE produk SET terjual = terjual + ? WHERE id_produk = ?', [$d['jumlah'], $d['id_produk']]);
        if ($o['metode_pembayaran'] === 'cod') q("UPDATE pembayaran SET status_validasi = 'diterima', tanggal_bayar = ? WHERE id_pesanan = ?", [now(), $id]);
        notif((int) $o['id_pengguna'], "Pesanan {$o['kode_pesanan']} selesai. Yuk beri penilaian untuk produk dan layanan kami!", $id);
        return true;
    });
}
function kirim_pesanan(int $id, int $admin): bool    // diproses -> dikirim / siap_diambil (sesuai metode pengambilan)
{
    return transaksi(function () use ($id, $admin) {
        $o = row('SELECT id_pengguna, kode_pesanan, metode_pengambilan FROM pesanan WHERE id_pesanan = ?', [$id]);
        if (!$o) return false;
        $ke = $o['metode_pengambilan'] === 'ambil' ? 'siap_diambil' : 'dikirim';
        if (!pindah($id, ['diproses'], $ke, $ke === 'dikirim' ? 'Pesanan dikirim ke alamat pelanggan.' : 'Pesanan siap diambil di galeri USG.', $admin)) return false;
        notif((int) $o['id_pengguna'], $ke === 'dikirim' ? "Pesanan {$o['kode_pesanan']} sedang dikirim. Tekan Pesanan Diterima jika barang sudah sampai." : "Pesanan {$o['kode_pesanan']} siap diambil di galeri USG. Tekan Pesanan Diterima setelah Anda mengambilnya.", $id);
        return true;
    });
}
function unggah_bukti(int $id, int $uid, string $file): bool
{
    return transaksi(function () use ($id, $uid, $file) {
        $o = row('SELECT kode_pesanan, batas_bayar FROM pesanan WHERE id_pesanan = ? AND id_pengguna = ?', [$id, $uid]);
        if (!$o || ($o['batas_bayar'] && $o['batas_bayar'] < now())) return false;
        if (!pindah($id, ['belum_bayar'], 'menunggu_validasi', 'Bukti pembayaran diunggah.', $uid)) return false;
        q("UPDATE pembayaran SET bukti_transfer = ?, tanggal_bayar = ?, status_validasi = 'menunggu', catatan_admin = NULL WHERE id_pesanan = ?", [$file, now(), $id]);
        notif($uid, "Bukti pembayaran {$o['kode_pesanan']} berhasil diunggah dan menunggu validasi admin.", $id);
        notif_admin("Bukti pembayaran {$o['kode_pesanan']} menunggu validasi.", $id);
        return true;
    });
}
function validasi_bayar(int $id, bool $terima, int $admin, string $catatan): bool
{
    return transaksi(function () use ($id, $terima, $admin, $catatan) {
        $o = row('SELECT id_pengguna, kode_pesanan FROM pesanan WHERE id_pesanan = ?', [$id]);
        if (!$o) return false;
        $alasan = $catatan === '' ? '.' : ': ' . (preg_match('/[.!?]$/u', $catatan) ? $catatan : "$catatan.");
        $ok = $terima
            ? pindah($id, ['menunggu_validasi'], 'diproses', 'Pembayaran diterima oleh admin.', $admin)
            : pindah($id, ['menunggu_validasi'], 'belum_bayar', "Bukti pembayaran ditolak$alasan Silakan unggah ulang.", $admin,
                ['batas_bayar' => date('Y-m-d H:i:s', time() + max(1, (int) cfg('batas_bayar_jam', '24')) * 3600)]);
        if (!$ok) return false;
        q('UPDATE pembayaran SET id_admin = ?, status_validasi = ?, catatan_admin = ? WHERE id_pesanan = ?', [$admin, $terima ? 'diterima' : 'ditolak', $catatan !== '' ? mb_substr($catatan, 0, 250) : null, $id]);
        notif((int) $o['id_pengguna'], $terima ? "Pembayaran pesanan {$o['kode_pesanan']} diterima. Pesanan sedang diproses." : "Bukti pembayaran {$o['kode_pesanan']} ditolak$alasan Silakan unggah ulang bukti yang benar.", $id);
        return true;
    });
}

/* ---------- pembersihan berkala (dipanggil dari init.php; berjalan paling sering sekali per 5 menit) ---------- */
function bersih(): void
{
    $skr = now();
    if (q("UPDATE pengaturan SET nilai = ? WHERE kunci = 'bersih_terakhir' AND nilai < ?", [$skr, date('Y-m-d H:i:s', time() - 300)])->rowCount() !== 1) return;
    foreach (rows("SELECT id_pesanan FROM pesanan WHERE status_pesanan = 'belum_bayar' AND batas_bayar IS NOT NULL AND batas_bayar < ?", [$skr]) as $o)
        batalkan((int) $o['id_pesanan'], 'Dibatalkan otomatis karena batas waktu pembayaran terlewati.', null);
    $hari = max(1, (int) cfg('selesai_otomatis_hari', '7'));
    foreach (rows("SELECT p.id_pesanan FROM pesanan p WHERE p.status_pesanan IN ('dikirim','siap_diambil')
                   AND (SELECT MAX(r.waktu) FROM riwayat_pesanan r WHERE r.id_pesanan = p.id_pesanan AND r.status = p.status_pesanan) < ?", [date('Y-m-d H:i:s', time() - $hari * 86400)]) as $o)
        selesaikan((int) $o['id_pesanan'], null, true);
    q('DELETE FROM percobaan WHERE waktu < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    q('DELETE FROM reset_sandi WHERE kadaluarsa < ?', [$skr]);
    q('DELETE FROM notifikasi WHERE status_baca = 1 AND tanggal < ?', [date('Y-m-d H:i:s', time() - 90 * 86400)]);
}
