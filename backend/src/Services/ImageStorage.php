<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\HttpException;

/**
 * Prijenos slika. Provjerava se veličina, stvarni MIME tip (finfo, ne ono što šalje preglednik)
 * i da je datoteka zaista slika (getimagesize). Datoteke se spremaju IZVAN javnog direktorija
 * pod nasumičnim imenom i poslužuju kroz MediaController s fiksnim Content-Type – nikad se ne izvršavaju.
 */
final class ImageStorage
{
    public const ALLOWED = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    /** @return array spremljeni zapis iz tablice images */
    public function store(array $file, ?int $userId, string $field = 'image'): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw HttpException::validation([$field => 'Datoteka je prevelika.']);
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            throw HttpException::validation([$field => 'Datoteka nije ispravno prenesena.']);
        }
        $max = (int) Config::get('uploads.max_bytes', 5 * 1024 * 1024);
        $size = (int) filesize($file['tmp_name']);
        if ($size <= 0 || $size > $max) {
            throw HttpException::validation([$field => 'Slika smije imati najviše ' . round($max / 1024 / 1024) . ' MB.']);
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
        if (!isset(self::ALLOWED[$mime])) {
            throw HttpException::validation([$field => 'Dopušteni su samo JPG, PNG i WebP formati.']);
        }
        $info = @getimagesize($file['tmp_name']);
        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] > 12000 || $info[1] > 12000) {
            throw HttpException::validation([$field => 'Datoteka nije ispravna slika.']);
        }

        $storedName = bin2hex(random_bytes(16)) . '.' . self::ALLOWED[$mime];
        $dir = self::dir();
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('Upload direktorij nije dostupan.');
        }
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $storedName)) {
            throw new \RuntimeException('Spremanje slike nije uspjelo.');
        }

        $original = mb_substr(basename((string) ($file['name'] ?? 'slika')), 0, 255);
        $id = Database::get()->insert(
            'INSERT INTO images (stored_name, original_name, mime_type, size_bytes, width, height, uploaded_by)
             VALUES (:s, :o, :m, :sz, :w, :h, :u)',
            ['s' => $storedName, 'o' => $original, 'm' => $mime, 'sz' => $size, 'w' => min($info[0], 65535), 'h' => min($info[1], 65535), 'u' => $userId]
        );
        return ['id' => $id, 'stored_name' => $storedName, 'mime_type' => $mime, 'width' => $info[0], 'height' => $info[1]];
    }

    /** Briše zapis i datoteku. */
    public function delete(int $imageId): void
    {
        $db = Database::get();
        $row = $db->fetch('SELECT stored_name FROM images WHERE id = :id', ['id' => $imageId]);
        if ($row === null) {
            return;
        }
        $db->execute('DELETE FROM images WHERE id = :id', ['id' => $imageId]);
        $path = self::dir() . '/' . $row['stored_name'];
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public static function dir(): string
    {
        return rtrim((string) Config::get('uploads.dir'), '/\\');
    }

    public static function url(?string $storedName): ?string
    {
        return $storedName === null ? null : '/media/' . $storedName;
    }
}
