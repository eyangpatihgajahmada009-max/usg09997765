<?php
/** Penulis PDF minimal tanpa pustaka luar: A4, font inti Helvetica (WinAnsi), teks, kotak, garis, tabel berhalaman, grafik batang, nomor halaman. */
final class Pdf
{
    const W = 595.28, H = 841.89, M = 40.0;
    const LEBAR = ['r' => '278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,0,556,0,222,556,333,1000,556,556,333,1000,667,333,1000,0,611,0,0,222,222,333,333,350,556,1000,333,1000,500,333,944,0,500,667,0,333,556,556,556,556,260,556,333,737,370,556,584,0,737,333,400,584,0,0,333,556,537,278,333,0,365,556,834,834,834,611,667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,584,611,556,556,556,556,500,556,500',
                   'b' => '278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584,0,556,0,278,556,500,1000,556,556,333,1000,667,333,1000,0,611,0,0,278,278,500,500,350,556,1000,333,1000,556,333,944,0,500,667,0,333,556,556,556,556,280,556,333,737,370,556,584,0,737,333,400,584,0,0,333,611,556,278,333,0,365,556,834,834,834,611,722,722,722,722,722,722,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,556,556,556,556,556,278,278,278,278,611,611,611,611,611,611,611,584,611,611,611,611,611,556,611,556'];
    private static array $tab = [];
    private array $hal = [];
    private string $s = '';
    public float $y = 40.0;

    public function __construct(private string $judul, private string $kaki = '') {}

    private function cp(string $s): string { return mb_convert_encoding($s, 'Windows-1252', 'UTF-8'); }
    private function esc(string $s): string { return strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => ' ', "\n" => ' ']); }
    private function warna(array $c, bool $isi): string { return sprintf('%.3F %.3F %.3F %s', $c[0] / 255, $c[1] / 255, $c[2] / 255, $isi ? 'rg' : 'RG'); }

    public function lebar(string $s, float $u, bool $b = false): float
    {
        $k = $b ? 'b' : 'r';
        $t = self::$tab[$k] ??= array_map('intval', explode(',', self::LEBAR[$k]));
        $w = 0;
        foreach (str_split($this->cp($s)) as $c) $w += ord($c) >= 32 ? ($t[ord($c) - 32] ?: 556) : 0;
        return $w * $u / 1000;
    }
    public function halamanBaru(): void { $this->hal[] = $this->s; $this->s = ''; $this->y = self::M; }
    public function pastikan(float $tinggi): void { if ($this->y + $tinggi > self::H - 56) $this->halamanBaru(); }

    public function teks(float $x, float $y, string $s, float $u = 10, bool $b = false, array $c = [33, 37, 41], string $rata = 'l'): void
    {
        if ($s === '') return;
        $w = $this->lebar($s, $u, $b);
        if ($rata === 'r') $x -= $w; elseif ($rata === 'c') $x -= $w / 2;
        $this->s .= sprintf("%s BT /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $this->warna($c, true), $b ? 'F2' : 'F1', $u, $x, self::H - $y - $u * 0.82, $this->esc($this->cp($s)));
    }
    public function kotak(float $x, float $y, float $w, float $h, ?array $isi = null, ?array $garis = null): void
    {
        $this->s .= ($isi ? $this->warna($isi, true) . ' ' : '') . ($garis ? $this->warna($garis, false) . ' 0.6 w ' : '')
            . sprintf("%.2F %.2F %.2F %.2F re %s\n", $x, self::H - $y - $h, $w, $h, $isi && $garis ? 'B' : ($isi ? 'f' : 'S'));
    }
    public function garis(float $x1, float $y1, float $x2, float $y2, array $c = [220, 224, 228], float $tebal = 0.6): void
    {
        $this->s .= sprintf("%s %.2F w %.2F %.2F m %.2F %.2F l S\n", $this->warna($c, false), $tebal, $x1, self::H - $y1, $x2, self::H - $y2);
    }
    /** Pecah teks menjadi baris-baris selebar $lebar (pemenggalan per kata). */
    public function bungkus(string $s, float $lebar, float $u, bool $b = false): array
    {
        $baris = []; $cur = '';
        foreach (preg_split('/\s+/u', trim($s)) as $kata) {
            while ($this->lebar($kata, $u, $b) > $lebar && mb_strlen($kata) > 1) {      // kata terlalu panjang: potong
                $n = mb_strlen($kata); while ($n > 1 && $this->lebar(mb_substr($kata, 0, $n), $u, $b) > $lebar) $n--;
                if ($cur !== '') { $baris[] = $cur; $cur = ''; }
                $baris[] = mb_substr($kata, 0, $n); $kata = mb_substr($kata, $n);
            }
            $coba = $cur === '' ? $kata : "$cur $kata";
            if ($this->lebar($coba, $u, $b) <= $lebar) $cur = $coba; else { $baris[] = $cur; $cur = $kata; }
        }
        if ($cur !== '' || !$baris) $baris[] = $cur;
        return $baris;
    }
    public function bagian(string $judul): void
    {
        $this->pastikan(60);
        $this->teks(self::M, $this->y, $judul, 12.5, true, [11, 95, 51]);
        $this->garis(self::M, $this->y + 19, self::W - self::M, $this->y + 19, [11, 95, 51], 1);
        $this->y += 28;
    }
    /** $kolom = [[judul, lebar, 'l'|'r'|'c'], ...]; $baris = [[sel, ...], ...]; baris terakhir dapat ditebalkan dengan $totalTebal. */
    public function tabel(array $kolom, array $baris, bool $totalTebal = false): void
    {
        $u = 9; $pad = 5;
        $kepala = function () use ($kolom, $u, $pad) {
            $this->kotak(self::M, $this->y, array_sum(array_column($kolom, 1)), 20, [11, 95, 51]);
            $x = self::M;
            foreach ($kolom as [$j, $w, $r]) { $this->teks($r === 'r' ? $x + $w - $pad : ($r === 'c' ? $x + $w / 2 : $x + $pad), $this->y + 5.5, $j, $u, true, [255, 255, 255], $r); $x += $w; }
            $this->y += 20;
        };
        $this->pastikan(60); $kepala();
        if (!$baris) { $this->teks(self::M + $pad, $this->y + 6, 'Tidak ada data pada periode ini.', $u, false, [120, 120, 120]); $this->y += 24; return; }
        foreach ($baris as $i => $sel) {
            $isi = []; $tinggi = 1;
            foreach ($kolom as $k => [, $w]) { $isi[$k] = $this->bungkus((string) ($sel[$k] ?? ''), $w - 2 * $pad, $u, $totalTebal && $i === count($baris) - 1); $tinggi = max($tinggi, count($isi[$k])); }
            $h = $tinggi * 12 + 8;
            if ($this->y + $h > self::H - 56) { $this->halamanBaru(); $kepala(); }
            if ($i % 2 === 1) $this->kotak(self::M, $this->y, array_sum(array_column($kolom, 1)), $h, [244, 248, 246]);
            $x = self::M; $tb = $totalTebal && $i === count($baris) - 1;
            foreach ($kolom as $k => [, $w, $r]) {
                foreach ($isi[$k] as $n => $t) $this->teks($r === 'r' ? $x + $w - $pad : ($r === 'c' ? $x + $w / 2 : $x + $pad), $this->y + 4 + $n * 12, $t, $u, $tb, [33, 37, 41], $r);
                $x += $w;
            }
            $this->garis(self::M, $this->y + $h, self::M + array_sum(array_column($kolom, 1)), $this->y + $h);
            $this->y += $h;
        }
        $this->y += 10;
    }
    /** Grafik batang sederhana. $fmt(nilai) -> teks sumbu-y. */
    public function batang(array $label, array $nilai, float $h, callable $fmt): void
    {
        $this->pastikan($h + 20);
        [$x0, $w] = [self::M + 46, self::W - 2 * self::M - 46]; $atas = $this->y + 6; $dasar = $this->y + $h - 18; $tinggi = $dasar - $atas;
        $maks = max(1, ...($nilai ?: [1])); $langkah = 1;
        foreach ([1, 2, 5] as $m) for ($e = 0; $e < 12; $e++) if ($m * 10 ** $e * 4 >= $maks) { $langkah = $m * 10 ** $e; break 2; }
        for ($i = 0; $i <= 4; $i++) {
            $gy = $dasar - $tinggi * $i / 4;
            $this->garis($x0, $gy, $x0 + $w, $gy, $i ? [230, 233, 236] : [150, 155, 160]);
            $this->teks($x0 - 6, $gy - 4, $fmt($langkah * $i), 7.5, false, [110, 115, 120], 'r');
        }
        $n = max(1, count($nilai)); $sl = $w / $n; $tiap = (int) max(1, ceil($n / max(1, floor($w / 40))));
        foreach ($nilai as $i => $v) {
            $bh = $tinggi * min(1, $v / ($langkah * 4));
            if ($bh > 0.3) $this->kotak($x0 + $i * $sl + $sl * 0.18, $dasar - $bh, $sl * 0.64, $bh, [11, 125, 66]);
            if ($i % $tiap === 0) $this->teks($x0 + $i * $sl + $sl / 2, $dasar + 4, (string) $label[$i], 7.5, false, [90, 95, 100], 'c');
        }
        $this->y += $h + 8;
    }
    public function output(): string
    {
        $hal = [...$this->hal, $this->s]; $n = count($hal);
        $o = [1 => '<< /Type /Catalog /Pages 2 0 R >>',
              3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
              4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
              5 => '<< /Title (' . $this->esc($this->cp($this->judul)) . ') /Producer (SIM Unusa Souvenir Gallery) /CreationDate (D:' . date('YmdHis') . "+07'00'" . ') >>'];
        $kids = [];
        foreach ($hal as $i => $isi) {
            $this->s = $isi;
            $this->garis(self::M, self::H - 38, self::W - self::M, self::H - 38, [200, 205, 210]);
            $this->teks(self::M, self::H - 32, $this->kaki, 8, false, [120, 125, 130]);
            $this->teks(self::W - self::M, self::H - 32, 'Halaman ' . ($i + 1) . ' dari ' . $n, 8, false, [120, 125, 130], 'r');
            $z = function_exists('gzcompress') ? gzcompress($this->s, 6) : false;
            $data = $z !== false ? $z : $this->s;
            [$pid, $cid] = [6 + $i * 2, 7 + $i * 2];
            $o[$pid] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::W . ' ' . self::H . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $cid . ' 0 R >>';
            $o[$cid] = '<< /Length ' . strlen($data) . ($z !== false ? ' /Filter /FlateDecode' : '') . " >>\nstream\n" . $data . "\nendstream";
            $kids[] = "$pid 0 R";
        }
        $o[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $n . ' >>';
        ksort($o);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $off = [];
        foreach ($o as $id => $b) { $off[$id] = strlen($pdf); $pdf .= "$id 0 obj\n$b\nendobj\n"; }
        $mx = max(array_keys($o)); $xr = strlen($pdf);
        $pdf .= "xref\n0 " . ($mx + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $mx; $i++) $pdf .= sprintf("%010d 00000 n \n", $off[$i]);
        return $pdf . 'trailer' . "\n<< /Size " . ($mx + 1) . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n$xr\n%%EOF\n";
    }
}

/** Laporan operasional dalam PDF (hasil data_laporan()). */
function pdf_laporan(array $d, string $toko, string $dibuat, string $oleh, string $catatan = ''): string
{
    $k = $d['ringkas']; $n = $d['nilai'];
    $p = new Pdf('Laporan Operasional ' . $toko, '© ' . date('Y') . ' ' . $toko . ' - Universitas Nahdlatul Ulama Surabaya');
    $p->kotak(0, 0, Pdf::W, 96, [11, 95, 51]);
    $p->teks(40, 24, 'LAPORAN OPERASIONAL', 19, true, [255, 255, 255]);
    $p->teks(40, 50, $toko, 11, false, [214, 238, 224]);
    $p->teks(40, 69, 'Periode: ' . tgl($d['awal']) . ' s.d. ' . tgl($d['akhir']), 10, true, [255, 255, 255]);
    $p->teks(Pdf::W - 40, 69, 'Dibuat ' . $dibuat . ($oleh !== '' ? ' oleh ' . $oleh : ''), 8.5, false, [214, 238, 224], 'r');
    $p->y = 114;
    $kartu = [['Pesanan Dihitung', number_format($k['pesanan'], 0, ',', '.')], ['Total Pendapatan', rp($k['pendapatan'])], ['Rata-rata / Pesanan', rp($k['rata'])], ['Produk Terjual', number_format($k['terjual'], 0, ',', '.') . ' unit'],
               ['Pelanggan Unik', (string) $k['pelanggan']], ['Pesanan Dibatalkan', (string) $k['batal']], ['Penilaian Produk', ($n['produk']['rata'] ?? '-') . ' (' . $n['produk']['n'] . ' ulasan)'], ['Kepuasan Layanan', ($n['layanan']['rata'] ?? '-') . ' (' . $n['layanan']['n'] . ' masukan)']];
    $lw = (Pdf::W - 80 - 30) / 4;
    foreach ($kartu as $i => [$l, $v]) {
        [$x, $y] = [40 + ($i % 4) * ($lw + 10), $p->y + intdiv($i, 4) * 56];
        $p->kotak($x, $y, $lw, 48, [244, 248, 246], [214, 226, 219]);
        $p->teks($x + 9, $y + 9, $l, 8, false, [100, 110, 105]);
        $p->teks($x + 9, $y + 24, $v, $i === 1 ? 11.5 : 12.5, true, [11, 95, 51]);
    }
    $p->y += 124;
    if ($catatan !== '') { foreach ($p->bungkus('Catatan: ' . $catatan, 515, 9) as $b) { $p->teks(40, $p->y, $b, 9, false, [90, 95, 100]); $p->y += 12; } $p->y += 6; }
    $p->bagian($d['seri']['mode'] === 'bulan' ? 'Tren Pendapatan per Bulan' : 'Tren Pendapatan per Hari');
    $p->batang($d['seri']['label'], $d['seri']['pendapatan'], 150, fn($v) => $v >= 1000000 ? round($v / 1000000, 1) . ' jt' : ($v >= 1000 ? round($v / 1000) . ' rb' : (string) $v));
    $p->bagian('Produk Terlaris');
    $rows = []; foreach ($d['produk'] as $i => $x) $rows[] = [$i + 1, $x['nama'], number_format($x['qty'], 0, ',', '.'), rp($x['omzet'])];
    $p->tabel([['No', 34, 'c'], ['Produk', 301, 'l'], ['Terjual', 70, 'r'], ['Omzet', 110, 'r']], $rows);
    $p->bagian('Status Pesanan');
    $rows = []; foreach (STATUS as $c => $t) $rows[] = [$t, (string) ($d['status'][$c] ?? 0)];
    $rows[] = ['Total pesanan masuk', (string) $k['semua']];
    $p->tabel([['Status', 405, 'l'], ['Jumlah', 110, 'r']], $rows, true);
    $p->bagian('Metode Pembayaran');
    $rows = []; foreach (BAYAR as $c => $t) $rows[] = [$t, (string) ($d['bayar'][$c]['n'] ?? 0), rp($d['bayar'][$c]['total'] ?? 0)];
    $p->tabel([['Metode', 295, 'l'], ['Pesanan', 100, 'r'], ['Pendapatan', 120, 'r']], $rows);
    $p->bagian('Rekap Penilaian');
    $l = $n['layanan'];
    $p->tabel([['Aspek Layanan', 405, 'l'], ['Rata-rata (1-5)', 110, 'r']], [['Kepuasan keseluruhan (' . $l['n'] . ' masukan)', (string) ($l['rata'] ?? '-')], ['Kecepatan proses', (string) ($l['kecepatan'] ?? '-')], ['Keramahan pelayanan', (string) ($l['keramahan'] ?? '-')], ['Kemasan', (string) ($l['kemasan'] ?? '-')]]);
    $rows = []; foreach ($d['nilai_produk'] as $x) $rows[] = [$x['nama'], (string) $x['rata'], (string) $x['n']];
    $p->tabel([['Penilaian Produk', 305, 'l'], ['Rata-rata (1-5)', 110, 'r'], ['Ulasan', 100, 'r']], $rows);
    return $p->output();
}
