<?php
/** Perhitungan Laporan Operasional. Yang dihitung sebagai penjualan: pesanan berstatus STATUS_PENDAPATAN (sudah dibayar/COD diproses, bukan batal). */

function rentang_valid(string $awal, string $akhir): bool
{
    $a = strtotime($awal); $b = strtotime($akhir);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $awal) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $akhir) && $a && $b && $a <= $b && ($b - $a) / 86400 <= 1100;
}

function data_laporan(string $awal, string $akhir): array
{
    $a = "$awal 00:00:00"; $b = date('Y-m-d', strtotime("$akhir +1 day")) . ' 00:00:00';
    $rt = 'o.tanggal_pesan >= ? AND o.tanggal_pesan < ?';
    $valid = 'o.status_pesanan IN (' . marks(STATUS_PENDAPATAN) . ')';
    $pv = [$a, $b, ...STATUS_PENDAPATAN];

    $r = row("SELECT COUNT(*) AS n, COALESCE(SUM(o.total_harga), 0) AS total, COALESCE(SUM(o.ongkir), 0) AS ongkir, COUNT(DISTINCT o.id_pengguna) AS pel FROM pesanan o WHERE $rt AND $valid", $pv);
    $terjual = (int) val("SELECT COALESCE(SUM(d.jumlah), 0) FROM detail_pesanan d JOIN pesanan o ON o.id_pesanan = d.id_pesanan WHERE $rt AND $valid", $pv);
    $status = array_fill_keys(array_keys(STATUS), 0);
    foreach (rows("SELECT o.status_pesanan AS s, COUNT(*) AS n FROM pesanan o WHERE $rt GROUP BY o.status_pesanan", [$a, $b]) as $x) $status[$x['s']] = (int) $x['n'];
    $bayar = [];
    foreach (rows("SELECT o.metode_pembayaran AS m, COUNT(*) AS n, SUM(o.total_harga) AS t FROM pesanan o WHERE $rt AND $valid GROUP BY o.metode_pembayaran", $pv) as $x) $bayar[$x['m']] = ['n' => (int) $x['n'], 'total' => (int) $x['t']];

    $hari = (int) round((strtotime($akhir) - strtotime($awal)) / 86400) + 1;
    $pjg = $hari > 62 ? 7 : 10;                       // kunci 'YYYY-MM' (bulanan) atau 'YYYY-MM-DD' (harian)
    $seri = [];
    for ($d = new DateTimeImmutable($awal), $e = new DateTimeImmutable($akhir); $d <= $e; $d = $d->modify('+1 day')) $seri[substr($d->format('Y-m-d'), 0, $pjg)] ??= [0, 0];
    foreach (rows("SELECT substr(o.tanggal_pesan, 1, $pjg) AS k, COUNT(*) AS n, SUM(o.total_harga) AS t FROM pesanan o WHERE $rt AND $valid GROUP BY k", $pv) as $x) $seri[$x['k']] = [(int) $x['n'], (int) $x['t']];
    $label = [];
    foreach (array_keys($seri) as $k) $label[] = $pjg === 7 ? BULAN[(int) substr($k, 5, 2)] . ' ' . substr($k, 2, 2) : (int) substr($k, 8, 2) . ' ' . BULAN[(int) substr($k, 5, 2)];

    $produk = rows("SELECT d.nama_produk AS nama, SUM(d.jumlah) AS qty, SUM(d.subtotal) AS omzet FROM detail_pesanan d JOIN pesanan o ON o.id_pesanan = d.id_pesanan
                    WHERE $rt AND $valid GROUP BY d.id_produk, d.nama_produk ORDER BY qty DESC, omzet DESC LIMIT 10", $pv);
    $t = [$a, $b];
    $np = row('SELECT COUNT(*) AS n, AVG(rating) AS r FROM penilaian_produk WHERE tanggal >= ? AND tanggal < ?', $t);
    $nl = row('SELECT COUNT(*) AS n, AVG(rating) AS r, AVG(r_kecepatan) AS k, AVG(r_keramahan) AS h, AVG(r_kemasan) AS m FROM penilaian_layanan WHERE tanggal >= ? AND tanggal < ?', $t);
    $np_top = rows('SELECT p.nama_produk AS nama, AVG(r.rating) AS rata, COUNT(*) AS n FROM penilaian_produk r JOIN produk p ON p.id_produk = r.id_produk
                    WHERE r.tanggal >= ? AND r.tanggal < ? GROUP BY p.id_produk, p.nama_produk ORDER BY rata DESC, n DESC LIMIT 10', $t);
    $f = fn($v) => $v === null ? null : round((float) $v, 2);
    return [
        'awal' => $awal, 'akhir' => $akhir,
        'ringkas' => ['pesanan' => (int) $r['n'], 'pendapatan' => (int) $r['total'], 'ongkir' => (int) $r['ongkir'], 'pelanggan' => (int) $r['pel'], 'terjual' => $terjual,
                      'rata' => $r['n'] ? (int) round($r['total'] / $r['n']) : 0, 'batal' => $status['dibatalkan'], 'semua' => array_sum($status)],
        'status' => $status, 'bayar' => $bayar,
        'seri' => ['mode' => $pjg === 7 ? 'bulan' : 'hari', 'label' => $label, 'pesanan' => array_column($seri, 0), 'pendapatan' => array_column($seri, 1)],
        'produk' => array_map(fn($x) => ['nama' => $x['nama'], 'qty' => (int) $x['qty'], 'omzet' => (int) $x['omzet']], $produk),
        'nilai' => ['produk' => ['n' => (int) $np['n'], 'rata' => $f($np['r'])],
                    'layanan' => ['n' => (int) $nl['n'], 'rata' => $f($nl['r']), 'kecepatan' => $f($nl['k']), 'keramahan' => $f($nl['h']), 'kemasan' => $f($nl['m'])]],
        'nilai_produk' => array_map(fn($x) => ['nama' => $x['nama'], 'rata' => $f($x['rata']), 'n' => (int) $x['n']], $np_top),
    ];
}

/** Simpan snapshot laporan ke tabel laporan; mengembalikan id. */
function simpan_laporan(string $awal, string $akhir, int $admin, string $catatan): int
{
    $d = data_laporan($awal, $akhir);
    q('INSERT INTO laporan (id_admin, periode_awal, periode_akhir, total_pesanan, total_pendapatan, rata_rata_penilaian, rata_rata_layanan, catatan, rincian, dibuat) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$admin, $awal, $akhir, $d['ringkas']['pesanan'], $d['ringkas']['pendapatan'], $d['nilai']['produk']['rata'], $d['nilai']['layanan']['rata'],
         $catatan !== '' ? mb_substr($catatan, 0, 250) : null, json_encode($d, JSON_UNESCAPED_UNICODE), now()]);
    return (int) db()->lastInsertId();
}
