<?php
declare(strict_types=1);

namespace Tto\Menu;

defined('TTO_PUBLIC') || exit;

/**
 * Menu photo uploads: images only (checked by content with fileinfo, not by name), at most 8 MB,
 * resized to fit 900×900 with GD and saved as a new JPEG under public/uploads/menu/ with a random
 * name. The original upload is never served.
 */
final class Photo
{
    public const MAX_BYTES = 8 * 1024 * 1024;
    public const MAX_SIDE = 900;
    public const THUMB_WIDTH = 320;
    private const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * @param array<string,mixed>|null $file an entry from $_FILES
     * @return array{path?: string, error?: string} path relative to public/, or an error for the person
     */
    public static function store(?array $file, bool $requireUploadedFile = true): array
    {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [];
        }
        $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            return ['error' => 'That photo is too large. Use one under 8 MB.'];
        }
        if ($err !== UPLOAD_ERR_OK) {
            return ['error' => "The photo didn't upload. Try again."];
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp) || ($requireUploadedFile && !is_uploaded_file($tmp))) {
            return ['error' => "The photo didn't upload. Try again."];
        }
        if (filesize($tmp) > self::MAX_BYTES) {
            return ['error' => 'That photo is too large. Use one under 8 MB.'];
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        if (!in_array($mime, self::TYPES, true)) {
            return ['error' => 'Only photos can be uploaded: JPEG, PNG or WebP.'];
        }
        $size = @getimagesize($tmp);
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > 40_000_000) {
            return ['error' => "That file isn't a photo we can use. Try a JPEG, PNG or WebP."];
        }
        // An opened photo needs 4 bytes for each dot, and a PNG as much again while it's read. Running out of memory would show an empty page instead of a message.
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($limit > 0 && memory_get_usage() + $size[0] * $size[1] * ($mime === 'image/png' ? 8.2 : 4.2) + 12_000_000 > $limit) {
            return ['error' => 'That photo has too many pixels for this website. Make it smaller, like 2000 pixels wide, then try again.'];
        }
        $src = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($tmp),
            'image/png' => @imagecreatefrompng($tmp),
            'image/webp' => @imagecreatefromwebp($tmp),
        };
        if (!$src) {
            return ['error' => "That file isn't a photo we can use. Try a JPEG, PNG or WebP."];
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // transparent PNGs get a white background
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        $dir = TTO_PUBLIC . '/uploads/menu';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['error' => "The photo couldn't be saved. Please tell CONSTNTDEV."];
        }
        $name = bin2hex(random_bytes(12)) . '.jpg';
        $ok = imagejpeg($dst, $dir . '/' . $name, 82);
        // Small copy for the round thumbnails on the menu and editor (keeps phones fast).
        $tw = min(self::THUMB_WIDTH, $nw);
        $th = max(1, (int) round($nh * $tw / $nw));
        $thumb = imagecreatetruecolor($tw, $th);
        imagecopyresampled($thumb, $dst, 0, 0, 0, 0, $tw, $th, $nw, $nh);
        if ($ok && (is_dir($dir . '/thumb') || mkdir($dir . '/thumb', 0755, true))) {
            imagejpeg($thumb, $dir . '/thumb/' . $name, 78);
        }
        imagedestroy($thumb);
        imagedestroy($src);
        imagedestroy($dst);
        if (!$ok) {
            return ['error' => "The photo couldn't be saved. Please tell CONSTNTDEV."];
        }
        return ['path' => 'uploads/menu/' . $name];
    }

    /** Deletes a previously uploaded photo (never the bundled seed photos). */
    public static function deleteUploaded(?string $path): void
    {
        if ($path !== null && preg_match('#^uploads/menu/[0-9a-f]{24}\.jpg$#', $path)) {
            @unlink(TTO_PUBLIC . '/' . $path);
            @unlink(TTO_PUBLIC . '/uploads/menu/thumb/' . basename($path));
        }
    }
}
