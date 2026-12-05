<?php

namespace App\Support;

use Phar;
use PharData;
use RecursiveIteratorIterator;
use RuntimeException;
use SimpleXMLElement;

class SpreadsheetReader
{
    /**
     * Read a CSV or XLSX file into rows.
     *
     * @return array<int, array<int, string>>
     */
    public static function rows(string $path, string $extension): array
    {
        return strtolower($extension) === 'xlsx'
            ? self::xlsxRows($path)
            : self::csvRows($path);
    }

    /**
     * @return array<int, array<int, string>>
     */
    private static function csvRows(string $path): array
    {
        $handle = fopen($path, 'r');

        if ($handle === false) {
            throw new RuntimeException('Unable to read the uploaded file.');
        }

        $firstLine = (string) fgets($handle);
        $delimiter = ',';
        $best = 0;

        foreach ([',' => ',', ';' => ';', "\t" => "\t"] as $candidate) {
            $count = substr_count($firstLine, $candidate);
            if ($count > $best) {
                $best = $count;
                $delimiter = $candidate;
            }
        }

        rewind($handle);

        $rows = [];
        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rows[] = array_map(static fn ($value) => self::clean($value), $row);
        }

        fclose($handle);

        if ($rows && isset($rows[0][0])) {
            $rows[0][0] = (string) preg_replace('/^\xEF\xBB\xBF/', '', $rows[0][0]);
        }

        return $rows;
    }

    /**
     * Minimal XLSX reader built on PharData + SimpleXML so no extra
     * spreadsheet dependency (or zip extension) is required.
     *
     * @return array<int, array<int, string>>
     */
    private static function xlsxRows(string $path): array
    {
        $temp = tempnam(sys_get_temp_dir(), 'xlsx_');

        if ($temp === false) {
            throw new RuntimeException('Unable to read the uploaded file.');
        }

        $archivePath = $temp.'.zip';
        @unlink($temp);

        if (! @copy($path, $archivePath)) {
            throw new RuntimeException('Unable to read the uploaded file.');
        }

        try {
            $archive = new PharData($archivePath, 0, null, Phar::ZIP);
        } catch (\Throwable $exception) {
            @unlink($archivePath);

            throw new RuntimeException('Unable to read this Excel file. Save it as CSV and try again.');
        }

        try {
            $shared = self::sharedStrings($archive);
            $sheet = self::worksheet($archive);

            $rows = [];
            $rowNodes = $sheet->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [];

            foreach ($rowNodes as $rowNode) {
                $cells = [];
                $maxColumn = -1;

                foreach ($rowNode->xpath('./*[local-name()="c"]') ?: [] as $cell) {
                    $column = self::columnIndex((string) $cell['r']);
                    $maxColumn = max($maxColumn, $column);
                    $type = (string) $cell['t'];

                    if ($type === 'inlineStr') {
                        $texts = $cell->xpath('./*[local-name()="is"]//*[local-name()="t"]') ?: [];
                        $value = implode('', array_map(static fn ($node) => (string) $node, $texts));
                    } else {
                        $valueNode = $cell->xpath('./*[local-name()="v"]');
                        $raw = $valueNode ? (string) $valueNode[0] : '';
                        $value = $type === 's' ? ($shared[(int) $raw] ?? '') : $raw;
                    }

                    $cells[$column] = self::clean($value);
                }

                $row = [];
                for ($column = 0; $column <= $maxColumn; $column++) {
                    $row[] = $cells[$column] ?? '';
                }

                $rows[] = $row;
            }

            return $rows;
        } finally {
            @unlink($archivePath);
        }
    }

    /**
     * @return array<int, string>
     */
    private static function sharedStrings(PharData $archive): array
    {
        if (! isset($archive['xl/sharedStrings.xml'])) {
            return [];
        }

        $xml = simplexml_load_string($archive['xl/sharedStrings.xml']->getContent());

        if (! $xml instanceof SimpleXMLElement) {
            return [];
        }

        $strings = [];

        foreach ($xml->xpath('//*[local-name()="si"]') ?: [] as $node) {
            $texts = $node->xpath('.//*[local-name()="t"]') ?: [];
            $strings[] = implode('', array_map(static fn ($text) => (string) $text, $texts));
        }

        return $strings;
    }

    private static function worksheet(PharData $archive): SimpleXMLElement
    {
        $entry = 'xl/worksheets/sheet1.xml';

        if (! isset($archive[$entry])) {
            foreach (new RecursiveIteratorIterator($archive) as $file) {
                $name = str_replace('\\', '/', $file->getPathname());
                if (preg_match('#/xl/worksheets/[^/]+\.xml$#', $name)) {
                    $entry = substr($name, strpos($name, 'xl/'));
                    break;
                }
            }
        }

        if (! isset($archive[$entry])) {
            throw new RuntimeException('The Excel file does not contain a worksheet.');
        }

        $xml = simplexml_load_string($archive[$entry]->getContent());

        if (! $xml instanceof SimpleXMLElement) {
            throw new RuntimeException('Unable to parse the Excel worksheet.');
        }

        return $xml;
    }

    private static function columnIndex(string $reference): int
    {
        if (! preg_match('/^([A-Za-z]+)/', $reference, $matches)) {
            return 0;
        }

        $letters = strtoupper($matches[1]);
        $index = 0;

        for ($i = 0; $i < strlen($letters); $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }

        return $index - 1;
    }

    private static function clean(mixed $value): string
    {
        return trim((string) $value);
    }
}
