<?php
/** Unggah gambar aman: validasi isi file, perbaiki orientasi, perkecil, simpan ulang sebagai JPEG (metadata & muatan tersembunyi terbuang). */

const FOLDER_UPLOAD = ['produk', 'bukti', 'profil', 'ulasan'];

function simpan_gambar(string $field, string $dir, int $maks = 1200, int $kualitas = 84): ?string
{
    $f = $_FILES[$field] ?? null;
    if (!$f || is_array($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if (!in_array($dir, FOLDER_UPLOAD, true)) throw new LogicException('Folder upload tidak valid.');
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE)
        salah('Ukuran gambar melebihi batas server (' . ini_get('upload_max_filesize') . '). Perkecil ukuran foto lalu coba lagi.');
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) salah('Gambar gagal diunggah. Silakan coba lagi.');
    if ($f['size'] > 8 * 1024 * 1024) salah('Ukuran gambar maksimal 8 MB.');

    $info = @getimagesize($f['tmp_name']);
    $mime = $info['mime'] ?? '';
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || ($info[0] ?? 0) < 1 || ($info[1] ?? 0) < 1)
        salah('File harus berupa gambar JPG, PNG, atau WEBP yang valid.');
    if ($info[0] * $info[1] > 25_000_000) salah('Resolusi gambar terlalu besar (maksimal 25 megapiksel). Perkecil dimensi foto lalu coba lagi.');   // batas memori GD
    if (class_exists('finfo') && !in_array((new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']), ['image/jpeg', 'image/png', 'image/webp'], true))
        salah('File harus berupa gambar JPG, PNG, atau WEBP yang valid.');

    $folder = ROOT . "/uploads/$dir";
    if (!is_dir($folder) && !@mkdir($folder, 0755, true)) throw new RuntimeException('Folder uploads tidak dapat dibuat. Periksa izin tulis folder uploads/.');
    $nama = "$dir/" . date('ym') . bin2hex(random_bytes(8)) . '.jpg';
    $tujuan = ROOT . '/uploads/' . $nama;

    if (!function_exists('imagecreatetruecolor')) {              // GD tidak aktif: simpan apa adanya (folder uploads tidak mengeksekusi PHP)
        if (!move_uploaded_file($f['tmp_name'], $tujuan)) throw new RuntimeException('Gambar tidak dapat disimpan.');
        return $nama;
    }
    @ini_set('memory_limit', '256M');
    $src = match ($mime) { 'image/jpeg' => @imagecreatefromjpeg($f['tmp_name']), 'image/png' => @imagecreatefrompng($f['tmp_name']), default => @imagecreatefromwebp($f['tmp_name']) };
    if (!$src) salah('Gambar rusak atau tidak dapat dibaca.');
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {            // putar sesuai orientasi kamera
        $rot = [3 => 180, 6 => -90, 8 => 90][(int) (@exif_read_data($f['tmp_name'])['Orientation'] ?? 1)] ?? 0;
        if ($rot && ($r = imagerotate($src, $rot, 0))) $src = $r;
    }
    [$w, $h] = [imagesx($src), imagesy($src)];
    $skala = min(1, $maks / max($w, $h));
    [$nw, $nh] = [max(1, (int) round($w * $skala)), max(1, (int) round($h * $skala))];
    $dst = imagecreatetruecolor($nw, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));              // latar putih untuk PNG transparan
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imageinterlace($dst, true);
    $ok = imagejpeg($dst, $tujuan, $kualitas);
    if (!$ok) throw new RuntimeException('Gambar tidak dapat disimpan. Periksa izin tulis folder uploads/.');
    @chmod($tujuan, 0644);
    return $nama;
}

/** Hapus file hanya bila masih berada di folder uploads dan tidak dipakai baris lain (mis. foto contoh bersama). */
function hapus_gambar(?string $rel): void
{
    if (!$rel || !preg_match('#^(' . implode('|', FOLDER_UPLOAD) . ')/[A-Za-z0-9._-]+$#', $rel)) return;
    foreach ([['produk', 'foto'], ['pembayaran', 'bukti_transfer'], ['penilaian_produk', 'foto'], ['pengguna', 'foto']] as [$t, $c])
        if (val("SELECT COUNT(*) FROM $t WHERE $c = ?", [$rel]) > 0) return;
    @unlink(ROOT . '/uploads/' . $rel);
}
