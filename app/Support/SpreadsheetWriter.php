<?php

namespace App\Support;

use Phar;
use PharData;
use RuntimeException;

class SpreadsheetWriter
{
    /**
     * Build a minimal XLSX file (inline strings) without extra dependencies.
     *
     * @param  array<int, array<int, mixed>>  $rows
     */
    public static function xlsx(array $rows): string
    {
        $temp = tempnam(sys_get_temp_dir(), 'xlsx_out_');

        if ($temp === false) {
            throw new RuntimeException('Unable to create the export file.');
        }

        $archivePath = $temp.'.xlsx';
        @unlink($temp);

        try {
            $archive = new PharData($archivePath, 0, null, Phar::ZIP);

            $archive->addFromString('[Content_Types].xml', self::contentTypes());
            $archive->addFromString('_rels/.rels', self::rootRelationships());
            $archive->addFromString('xl/workbook.xml', self::workbook());
            $archive->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelationships());
            $archive->addFromString('xl/worksheets/sheet1.xml', self::worksheet($rows));

            unset($archive);

            $content = file_get_contents($archivePath);

            if ($content === false) {
                throw new RuntimeException('Unable to read the export file.');
            }

            return $content;
        } finally {
            @unlink($archivePath);
        }
    }

    private static function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'</Types>';
    }

    private static function rootRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private static function workbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Inventory" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    private static function workbookRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'</Relationships>';
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    private static function worksheet(array $rows): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';

        foreach (array_values($rows) as $rowIndex => $row) {
            $rowNumber = $rowIndex + 1;
            $xml .= '<row r="'.$rowNumber.'">';

            foreach (array_values($row) as $columnIndex => $value) {
                $reference = self::columnName($columnIndex).$rowNumber;

                if (is_int($value) || is_float($value)) {
                    $xml .= '<c r="'.$reference.'"><v>'.$value.'</v></c>';

                    continue;
                }

                $xml .= '<c r="'.$reference.'" t="inlineStr"><is><t xml:space="preserve">'
                    .self::escape((string) $value)
                    .'</t></is></c>';
            }

            $xml .= '</row>';
        }

        return $xml.'</sheetData></worksheet>';
    }

    private static function columnName(int $index): string
    {
        $name = '';

        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $name = chr(65 + (($index - 1) % 26)).$name;
        }

        return $name;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
