<?php

namespace App\Support\Export;

class Csv
{
    /**
     * Escape formula injection per PRD 14.4.
     */
    public static function escape(mixed $value): string
    {
        $text = (string) $value;

        // Spreadsheet importers may ignore leading whitespace before a formula.
        if (preg_match('/^[\x00-\x20]*[=+@-]|^[\t\r\n]/', $text) === 1) {
            return "'".$text;
        }

        return $text;
    }

    public static function stream(array $headers, iterable $rows, string $filename)
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map([self::class, 'escape'], $headers));

            foreach ($rows as $row) {
                fputcsv($out, array_map([self::class, 'escape'], $row));
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
