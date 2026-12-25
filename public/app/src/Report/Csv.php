<?php
declare(strict_types=1);

namespace Tto\Report;

defined('TTO_PUBLIC') || exit;

/**
 * Writes a file for a spreadsheet: UTF-8 with its mark, so Excel reads ₱ and é, and commas between the cells.
 * Every cell goes through cell(), so no text can start a formula, whoever typed it.
 */
final class Csv
{
    /** How many rows of figures: without headings, totals and notes. */
    public int $rows = 0;

    /** @var resource */
    private $file;

    public function __construct()
    {
        $this->file = fopen('php://temp', 'w+') ?: throw new \RuntimeException('No room for the file.');
        fwrite($this->file, "\u{FEFF}");
    }

    /** One row of figures. @param list<string|int> $cells */
    public function row(array $cells): void
    {
        $this->rows++;
        $this->line($cells);
    }

    /** A heading, a total, a note, or an empty line. @param list<string|int> $cells */
    public function line(array $cells = []): void
    {
        if (fputcsv($this->file, array_map(self::cell(...), $cells ?: ['']), ',', '"', '', "\r\n") === false) {
            throw new \RuntimeException('The file could not be written.');
        }
    }

    public function body(): string
    {
        $body = stream_get_contents($this->file, null, 0);
        return $body === false ? throw new \RuntimeException('The file could not be read.') : $body;
    }

    /**
     * Text as a spreadsheet should show it. A formula starts with =, +, - or @, so such text gets an apostrophe in
     * front, also after a semicolon, which separates cells in some countries. A plain number, like -100.00, stays one.
     */
    public static function cell(string|int $value): string
    {
        $text = (string) $value;
        if (preg_match('/^-?\d+(\.\d+)?$/D', $text)) {
            return $text;
        }
        $text = (string) preg_replace('/\p{C}+/u', ' ', $text); // tabs, line breaks and invisible characters
        return (string) preg_replace('/(^|;)(?=[\s\p{Z}"\']*[=+\-@＝＋－＠])/u', "$1'", $text);
    }

    /** Centavos as pesos with two decimals, without a sign for the currency: "-100.00". */
    public static function pesos(int $centavos): string
    {
        return ($centavos < 0 ? '-' : '') . intdiv(abs($centavos), 100) . '.' . str_pad((string) (abs($centavos) % 100), 2, '0', STR_PAD_LEFT);
    }
}
