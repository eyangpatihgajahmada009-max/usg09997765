<?php
/** Penulis XLSX minimal tanpa pustaka luar (ZipArchive + string inline). Cukup untuk laporan: banyak lembar, judul, header hijau, angka & rupiah. */

const XLSX_GAYA = ['judul' => 1, 'kepala' => 2, 'angka' => 3, 'rp' => 4, 'desimal' => 5, 'teks' => 6, 'tebal' => 7, 'rp_tebal' => 8];

function xlsx_esc(string $s): string
{
    return htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $s) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
}
function xlsx_kol(int $i): string { $s = ''; for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s; return $s; }

/**
 * $lembar = [['nama' => 'Ringkasan', 'lebar' => [30, 18], 'baris' => [[sel, sel], ...]], ...]
 * sel = nilai polos (string|int|float|null) atau [nilai, 'gaya'] (kunci XLSX_GAYA).
 */
function xlsx_bytes(array $lembar): string
{
    if (!class_exists('ZipArchive')) throw new RuntimeException('Ekstensi PHP "zip" belum aktif di server, sehingga file Excel tidak dapat dibuat. Gunakan unduhan PDF atau aktifkan ekstensi zip.');
    $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $sheets = $ct = $rel = '';
    $zip = new ZipArchive();
    $tmp = tempnam(sys_get_temp_dir(), 'usgx');
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('File sementara tidak dapat dibuat.');
    foreach ($lembar as $i => $l) {
        $n = $i + 1; $data = '';
        foreach ($l['baris'] as $r => $baris) {
            $data .= '<row r="' . ($r + 1) . '">';
            foreach ($baris as $c => $sel) {
                [$v, $g] = is_array($sel) ? [$sel[0], XLSX_GAYA[$sel[1]] ?? 0] : [$sel, 0];
                $ref = xlsx_kol($c) . ($r + 1);
                if ($v === null || $v === '') $data .= '<c r="' . $ref . '" s="' . $g . '"/>';
                elseif (is_int($v) || is_float($v)) $data .= '<c r="' . $ref . '" s="' . $g . '"><v>' . $v . '</v></c>';
                else $data .= '<c r="' . $ref . '" s="' . $g . '" t="inlineStr"><is><t xml:space="preserve">' . xlsx_esc((string) $v) . '</t></is></c>';
            }
            $data .= '</row>';
        }
        $cols = '';
        foreach ($l['lebar'] as $c => $w) $cols .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . $w . '" customWidth="1"/>';
        $zip->addFromString("xl/worksheets/sheet$n.xml", $xml . "<worksheet $ns><sheetViews><sheetView workbookViewId=\"0\" showGridLines=\"0\"/></sheetViews><sheetFormatPr defaultRowHeight=\"15\"/><cols>$cols</cols><sheetData>$data</sheetData><pageMargins left=\"0.5\" right=\"0.5\" top=\"0.6\" bottom=\"0.6\" header=\"0.3\" footer=\"0.3\"/></worksheet>");
        $sheets .= '<sheet name="' . xlsx_esc(mb_substr($l['nama'], 0, 31)) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
        $rel .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
        $ct .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }
    $s = count($lembar) + 1;
    $zip->addFromString('[Content_Types].xml', $xml . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $ct . '</Types>');
    $zip->addFromString('_rels/.rels', $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml', $xml . "<workbook $ns xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\"><sheets>$sheets</sheets></workbook>");
    $zip->addFromString('xl/_rels/workbook.xml.rels', $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rel . '<Relationship Id="rId' . $s . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $b = '<border><left style="thin"><color rgb="FFD9D9D9"/></left><right style="thin"><color rgb="FFD9D9D9"/></right><top style="thin"><color rgb="FFD9D9D9"/></top><bottom style="thin"><color rgb="FFD9D9D9"/></bottom><diagonal/></border>';
    $zip->addFromString('xl/styles.xml', $xml . "<styleSheet $ns><numFmts count=\"1\"><numFmt numFmtId=\"164\" formatCode=\"&quot;Rp&quot;#,##0\"/></numFmts>"
        . '<fonts count="4"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="15"/><color rgb="FF0B5F33"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
        . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0B5F33"/><bgColor indexed="64"/></patternFill></fill></fills>'
        . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>' . $b . '</borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="9"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="3" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/><xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
        . '<xf numFmtId="2" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/><xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="3" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1"/><xf numFmtId="164" fontId="3" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
    $zip->close();
    $bytes = file_get_contents($tmp);
    @unlink($tmp);
    return $bytes;
}

/** Susun lembar-lembar laporan operasional dari hasil data_laporan(). */
function xlsx_laporan(array $d, string $nama_toko, string $dibuat): string
{
    $k = $d['ringkas']; $n = $d['nilai']; $kep = fn($t) => [$t, 'kepala'];
    $per = tgl($d['awal']) . ' s.d. ' . tgl($d['akhir']);
    $ring = [[['Laporan Operasional ' . $nama_toko, 'judul']], ['Periode: ' . $per], ['Dibuat: ' . $dibuat], [], [$kep('Indikator'), $kep('Nilai')],
        ['Pesanan dihitung (sudah dibayar / diproses)', [$k['pesanan'], 'angka']], ['Total pendapatan', [$k['pendapatan'], 'rp_tebal']], ['Rata-rata nilai pesanan', [$k['rata'], 'rp']],
        ['Pelanggan unik', [$k['pelanggan'], 'angka']], ['Produk terjual (unit)', [$k['terjual'], 'angka']], ['Pesanan dibatalkan', [$k['batal'], 'angka']], ['Total seluruh pesanan masuk', [$k['semua'], 'angka']],
        ['Rata-rata penilaian produk (1-5)', [$n['produk']['rata'] ?? '-', 'desimal']], ['Jumlah ulasan produk', [$n['produk']['n'], 'angka']],
        ['Rata-rata kepuasan layanan (1-5)', [$n['layanan']['rata'] ?? '-', 'desimal']], ['   - Kecepatan proses', [$n['layanan']['kecepatan'] ?? '-', 'desimal']],
        ['   - Keramahan pelayanan', [$n['layanan']['keramahan'] ?? '-', 'desimal']], ['   - Kemasan', [$n['layanan']['kemasan'] ?? '-', 'desimal']], ['Jumlah masukan layanan', [$n['layanan']['n'], 'angka']]];
    $seri = [[$kep($d['seri']['mode'] === 'bulan' ? 'Bulan' : 'Tanggal'), $kep('Pesanan'), $kep('Pendapatan')]];
    foreach ($d['seri']['label'] as $i => $l) $seri[] = [[$l, 'teks'], [$d['seri']['pesanan'][$i], 'angka'], [$d['seri']['pendapatan'][$i], 'rp']];
    $prod = [[$kep('No'), $kep('Produk'), $kep('Terjual'), $kep('Omzet')]];
    foreach ($d['produk'] as $i => $p) $prod[] = [[$i + 1, 'angka'], [$p['nama'], 'teks'], [$p['qty'], 'angka'], [$p['omzet'], 'rp']];
    $st = [[$kep('Status Pesanan'), $kep('Jumlah')]];
    foreach (STATUS as $c => $t) $st[] = [[$t, 'teks'], [$d['status'][$c] ?? 0, 'angka']];
    $st[] = []; $st[] = [$kep('Metode Pembayaran'), $kep('Pesanan'), $kep('Pendapatan')];
    foreach (BAYAR as $c => $t) $st[] = [[$t, 'teks'], [$d['bayar'][$c]['n'] ?? 0, 'angka'], [$d['bayar'][$c]['total'] ?? 0, 'rp']];
    $np = [[$kep('Produk'), $kep('Rata-rata'), $kep('Ulasan')]];
    foreach ($d['nilai_produk'] as $p) $np[] = [[$p['nama'], 'teks'], [$p['rata'], 'desimal'], [$p['n'], 'angka']];
    return xlsx_bytes([
        ['nama' => 'Ringkasan', 'lebar' => [46, 22], 'baris' => $ring],
        ['nama' => 'Per Periode', 'lebar' => [18, 12, 20], 'baris' => $seri],
        ['nama' => 'Produk Terlaris', 'lebar' => [6, 44, 12, 20], 'baris' => $prod],
        ['nama' => 'Status & Pembayaran', 'lebar' => [30, 14, 20], 'baris' => $st],
        ['nama' => 'Penilaian Produk', 'lebar' => [44, 12, 12], 'baris' => $np],
    ]);
}
