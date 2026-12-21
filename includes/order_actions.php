<?php
/** Tombol aksi pesanan untuk pelanggan (dipakai di daftar & detail). */
const LABEL_ULASAN = ['Kualitas bagus', 'Sesuai deskripsi', 'Pengemasan rapi', 'Pengiriman cepat', 'Harga sepadan', 'Penjual ramah'];
const ALASAN_BATAL = ['Ingin mengubah pesanan / alamat', 'Salah memilih produk atau varian', 'Berubah pikiran', 'Menemukan harga lebih murah', 'Lainnya'];

function aksi_pesanan(array $o, int $belum_nilai = 0, bool $sudah_layanan = false, bool $detail = false): string
{
    $id = (int) $o['id_pesanan']; $st = $o['status_pesanan']; $h = '';
    $form = fn(string $aksi, string $label, string $kelas, string $confirm = '') =>
        '<form method="post" action="' . url('pesanan_detail.php') . '" class="inl"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf()
        . '<input type="hidden" name="id" value="' . $id . '"><button class="btn btn-sm ' . $kelas . '" name="aksi" value="' . $aksi . '">' . $label . '</button></form>';
    if ($st === 'belum_bayar' && !$detail) $h .= '<a class="btn btn-sm btn-p" href="' . url('pesanan_detail.php?id=' . $id) . '#bayar">Bayar / Unggah Bukti</a>';
    if (in_array($st, ['dikirim', 'siap_diambil'], true)) $h .= $form('terima', 'Pesanan Diterima', 'btn-p', 'Konfirmasi bahwa pesanan sudah Anda terima? Status akan menjadi Selesai.');
    if ($st === 'selesai') {
        if ($belum_nilai) $h .= '<a class="btn btn-sm btn-p" href="' . url('pesanan_detail.php?id=' . $id . '#nilai') . '">Nilai Produk' . ($belum_nilai > 1 ? " ($belum_nilai)" : '') . '</a>';
        if (!$sudah_layanan) $h .= '<a class="btn btn-sm btn-o" href="' . url('masukan.php?pesanan=' . $id) . '">Nilai Layanan</a>';
    }
    if (in_array($st, ['selesai', 'dibatalkan'], true)) $h .= $form('beli_lagi', 'Beli Lagi', 'btn-o');
    if (!$detail) $h .= '<a class="btn btn-sm" href="' . url('pesanan_detail.php?id=' . $id) . '">Lihat Detail</a>';
    return $h;
}
function bisa_batal_pelanggan(array $o): bool
{
    return $o['status_pesanan'] === 'belum_bayar' || ($o['status_pesanan'] === 'diproses' && $o['metode_pembayaran'] === 'cod');
}
