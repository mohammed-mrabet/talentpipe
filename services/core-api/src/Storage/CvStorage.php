<?php

declare(strict_types=1);

namespace App\Storage;

use App\Entity\StoredFile;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Stores CVs outside the web root under random names.
 *
 * - the storage key is generated here (never derived from user input), so no
 *   path traversal is possible;
 * - files are written with 0600 permissions;
 * - reads re-validate the key format before touching the disk.
 */
class CvStorage
{
    private const KEY_PATTERN = '/^[a-f0-9]{2}\/[a-f0-9]{48}\.pdf$/';

    public function __construct(private readonly string $directory)
    {
    }

    public function store(UploadedFile $file): StoredFile
    {
        $random = bin2hex(random_bytes(24));
        $key = substr($random, 0, 2).'/'.$random.'.pdf';
        $target = $this->path($key);
        $dir = \dirname($target);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create storage directory');
        }
        $source = $file->getRealPath();
        if (false === $source || !copy($source, $target)) {
            throw new \RuntimeException('Cannot store the uploaded file');
        }
        chmod($target, 0600);

        return new StoredFile(
            storageKey: $key,
            originalName: self::safeDisplayName($file->getClientOriginalName()),
            mimeType: 'application/pdf',
            size: (int) filesize($target),
            sha256: (string) hash_file('sha256', $target),
        );
    }

    public function path(string $key): string
    {
        if (!preg_match(self::KEY_PATTERN, $key)) {
            throw new \InvalidArgumentException('Invalid storage key');
        }

        return rtrim($this->directory, '/').'/'.$key;
    }

    public function exists(string $key): bool
    {
        return is_file($this->path($key));
    }

    public function delete(string $key): void
    {
        $path = $this->path($key);
        if (is_file($path)) {
            unlink($path);
        }
    }

    /** Keeps letters, digits, dots, dashes, underscores and spaces; never a path. */
    public static function safeDisplayName(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $clean = (string) preg_replace('/[^\p{L}\p{N}._\- ]+/u', '_', $base);
        $clean = mb_substr(trim($clean, '. '), 0, 150);

        return '' === $clean ? 'cv.pdf' : $clean;
    }
}
