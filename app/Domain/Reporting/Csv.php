<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** A report as a CSV download that opens straight in Excel. */
final class Csv
{
    /** @param  iterable<list<string|int|null>>  $lines */
    public static function download(iterable $lines, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($lines): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            // A byte-order mark: Excel then reads the file as UTF-8 (player names, "–").
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($lines as $line) {
                fputcsv($out, array_map(self::cell(...), $line), escape: '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * A text cell a spreadsheet would read as a formula (=, +, -, @ first) is prefixed with
     * an apostrophe, so a player name can't run anything. Numbers are left as they are.
     */
    public static function cell(string|int|null $value): string
    {
        $value = (string) $value;
        if ($value !== '' && ! is_numeric($value) && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
