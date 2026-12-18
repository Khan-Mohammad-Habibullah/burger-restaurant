<?php
/**
 * Safe photo uploads for menu items.
 * Every image is checked, decoded and re-encoded with GD (which drops metadata and any hidden payload),
 * resized, and saved under a random name. The original file is never stored.
 */
declare(strict_types=1);
defined('APP') || exit;

const UPLOAD_MAX_BYTES = 6 * 1024 * 1024;
const UPLOAD_MAX_PIXELS = 40_000_000;
const UPLOAD_TARGET_WIDTH = 1200;

function uploads_supported(): bool
{
    return function_exists('imagecreatefromstring') && (function_exists('imagewebp') || function_exists('imagejpeg'));
}

/**
 * Returns ['file' => ?string, 'error' => ?string]. 'file' is null when no photo was sent.
 */
function save_uploaded_image(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!$f || !is_array($f) || is_array($f['error'] ?? null) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['file' => null, 'error' => null];
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        return ['file' => null, 'error' => 'The photo could not be uploaded. Use a JPG, PNG or WebP image under 6 MB.'];
    }
    if (!uploads_supported()) {
        return ['file' => null, 'error' => 'Photo uploads need the PHP "GD" extension. Turn it on in your hosting control panel, then try again.'];
    }
    $tmp = (string)$f['tmp_name'];
    if (!is_uploaded_file($tmp) || filesize($tmp) > UPLOAD_MAX_BYTES || filesize($tmp) === 0) {
        return ['file' => null, 'error' => 'The photo is too large. Use an image under 6 MB.'];
    }
    $mime = '';
    if (class_exists('finfo')) {
        $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    }
    $info = @getimagesize($tmp);
    if (!$info) {
        return ['file' => null, 'error' => "That file isn't a photo we can read. Use a JPG, PNG or WebP image."];
    }
    $mime = $mime ?: (string)$info['mime'];
    $allowed = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($mime, $allowed, true) || !in_array($info['mime'], $allowed, true)) {
        return ['file' => null, 'error' => 'Only JPG, PNG and WebP photos are allowed.'];
    }
    [$w, $h] = $info;
    if ($w < 50 || $h < 50 || $w * $h > UPLOAD_MAX_PIXELS) {
        return ['file' => null, 'error' => 'The photo must be between 50×50 and about 40 megapixels.'];
    }
    $src = match ($info['mime']) {
        'image/jpeg' => @imagecreatefromjpeg($tmp),
        'image/png' => @imagecreatefrompng($tmp),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false,
        default => false,
    };
    if (!$src) {
        return ['file' => null, 'error' => 'The photo could not be read. Try saving it again as a JPG.'];
    }
    // Phone photos: respect the rotation stored in the camera data, then drop that data.
    if ($info['mime'] === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($tmp);
        $rot = [3 => 180, 6 => -90, 8 => 90][(int)($exif['Orientation'] ?? 1)] ?? 0;
        if ($rot !== 0) {
            $rotated = imagerotate($src, $rot, 0);
            if ($rotated) {
                imagedestroy($src);
                $src = $rotated;
                [$w, $h] = [imagesx($src), imagesy($src)];
            }
        }
    }
    $tw = min(UPLOAD_TARGET_WIDTH, $w);
    $th = (int)round($h * $tw / $w);
    $dst = imagecreatetruecolor($tw, $th);
    $bg = imagecolorallocate($dst, 251, 237, 232); // paper colour behind transparent PNGs
    imagefill($dst, 0, 0, $bg);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
    imagedestroy($src);

    $useWebp = function_exists('imagewebp');
    $name = random_token(16) . ($useWebp ? '.webp' : '.jpg');
    $path = APP_ROOT . '/uploads/' . $name;
    $ok = $useWebp ? imagewebp($dst, $path, 82) : imagejpeg($dst, $path, 84);
    imagedestroy($dst);
    if (!$ok) {
        return ['file' => null, 'error' => 'The photo could not be saved. Check that the uploads folder is writable.'];
    }
    @chmod($path, 0644);
    return ['file' => $name, 'error' => null];
}

function delete_image(?string $file): void
{
    if ($file && preg_match('/^[a-f0-9]{32}\.(jpg|webp)$/', $file)) {
        $path = APP_ROOT . '/uploads/' . $file;
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
