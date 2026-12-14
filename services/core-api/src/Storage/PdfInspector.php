<?php

declare(strict_types=1);

namespace App\Storage;

/**
 * Checks that an upload really is a harmless PDF before it is stored, whatever
 * its extension or declared Content-Type (both are chosen by the client).
 *
 * Limits: markers hidden inside compressed object streams are not seen. In
 * production this check is a first filter, to be combined with an antivirus
 * scan (e.g. ClamAV) — see docs/SECURITY.md.
 */
final class PdfInspector
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    /** PDF features that run code or carry hidden payloads: refused in a CV. */
    private const DANGEROUS_MARKERS = ['/JavaScript', '/JS', '/Launch', '/EmbeddedFile', '/OpenAction', '/RichMedia', '/XFA'];

    /** @return list<string> problems, empty when the file is acceptable */
    public static function inspect(string $path): array
    {
        $size = @filesize($path);
        if (false === $size || 0 === $size) {
            return ['The file is empty.'];
        }
        if ($size > self::MAX_BYTES) {
            return ['The file exceeds 5 MB.'];
        }
        $content = (string) file_get_contents($path);
        if (!str_starts_with($content, '%PDF-')) {
            return ['The file is not a PDF.'];
        }
        $finfo = new \finfo(\FILEINFO_MIME_TYPE);
        if ('application/pdf' !== $finfo->file($path)) {
            return ['The file is not a PDF.'];
        }
        if (!str_contains(substr($content, -2048), '%%EOF')) {
            return ['The PDF is truncated or malformed.'];
        }
        // PDF names may hex-escape characters ("/J#61vaScript"): decode before scanning.
        $normalized = (string) preg_replace_callback('/#([0-9A-Fa-f]{2})/', static fn (array $m) => \chr((int) hexdec($m[1])), $content);
        foreach (self::DANGEROUS_MARKERS as $marker) {
            // Match the name token itself (followed by a delimiter), e.g. "/JS" but not "/JSomething".
            if (preg_match('#'.preg_quote($marker, '#').'(?![A-Za-z0-9])#', $normalized)) {
                return ['The PDF contains active content (scripts, embedded files or automatic actions).'];
            }
        }

        return [];
    }
}
