<?php

declare(strict_types=1);

namespace App\Http;

/**
 * CSV for Excel (French locale: ";" separator, UTF-8 BOM) with protection
 * against CSV/formula injection (OWASP): a candidate named "=HYPERLINK(...)"
 * must not become a live formula when a recruiter opens the export.
 */
final class CsvWriter
{
    private const FORMULA_START = ['=', '+', '-', '@', "\t", "\r"];

    public static function cell(string|int|float|null $value): string
    {
        $text = (string) ($value ?? '');
        if ('' !== $text && \in_array($text[0], self::FORMULA_START, true)) {
            $text = "'".$text;
        }

        return '"'.str_replace('"', '""', $text).'"';
    }

    /**
     * @param list<string>                         $header
     * @param iterable<list<string|int|float|null>> $rows
     */
    public static function document(array $header, iterable $rows): string
    {
        $lines = [implode(';', array_map(self::cell(...), $header))];
        foreach ($rows as $row) {
            $lines[] = implode(';', array_map(self::cell(...), $row));
        }

        return "\u{FEFF}".implode("\r\n", $lines)."\r\n";
    }
}
