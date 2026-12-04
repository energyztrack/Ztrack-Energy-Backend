<?php

namespace App\Support;

final class SimpleXlsxWriter
{
    /**
     * Build a binary OOXML (.xlsx) workbook from header + rows.
     *
     * @param  list<string>  $headers
     * @param  list<list<int|float|string|null>>  $rows
     * @param  string  $sheetName
     */
    public static function build(array $headers, array $rows, string $sheetName = 'Website Data'): string
    {
        $cleanSheetName = preg_replace('/[\\\\\\/?*\\[\\]:]/', ' ', $sheetName) ?: 'Sheet1';
        $cleanSheetName = mb_substr(trim($cleanSheetName), 0, 31) ?: 'Sheet1';

        $files = [
            '[Content_Types].xml' => self::contentTypesXml(),
            '_rels/.rels' => self::rootRelsXml(),
            'xl/workbook.xml' => self::workbookXml($cleanSheetName),
            'xl/_rels/workbook.xml.rels' => self::workbookRelsXml(),
            'xl/styles.xml' => self::stylesXml(),
            'xl/worksheets/sheet1.xml' => self::worksheetXml($headers, $rows),
        ];

        if (class_exists(\ZipArchive::class)) {
            $tmpPath = tempnam(sys_get_temp_dir(), 'ztrack_xlsx_');
            if ($tmpPath !== false) {
                $zip = new \ZipArchive();
                if ($zip->open($tmpPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                    foreach ($files as $name => $content) {
                        $zip->addFromString($name, $content);
                    }
                    $zip->close();
                    $binary = file_get_contents($tmpPath);
                    @unlink($tmpPath);
                    if ($binary !== false) {
                        return $binary;
                    }
                }
                @unlink($tmpPath);
            }
        }

        return self::buildZipFallback($files);
    }

    /**
     * Build a UTF-8 BOM CSV string with formula-injection protection.
     *
     * @param  list<string>  $headers
     * @param  list<list<int|float|string|null>>  $rows
     */
    public static function buildCsv(array $headers, array $rows): string
    {
        $fp = fopen('php://temp', 'r+');
        fwrite($fp, "\xEF\xBB\xBF");
        fputcsv($fp, $headers);
        foreach ($rows as $row) {
            $safeRow = array_map(static function ($cell) {
                if ($cell === null) {
                    return '';
                }
                if (is_int($cell) || is_float($cell)) {
                    return $cell;
                }
                $text = (string) $cell;
                if ($text !== '' && preg_match('/^[=+\-@\t\r]/', $text) === 1) {
                    return "'" . $text;
                }

                return $text;
            }, $row);
            fputcsv($fp, $safeRow);
        }
        rewind($fp);
        $csv = stream_get_contents($fp) ?: '';
        fclose($fp);

        return $csv;
    }

    private static function columnLetters(int $index): string
    {
        $letters = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letters = chr(65 + $rem) . $letters;
            $n = intdiv($n - 1, 26);
        }

        return $letters;
    }

    private static function escapeXml(string $value): string
    {
        $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';

        return htmlspecialchars($cleaned, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<int|float|string|null>>  $rows
     */
    private static function worksheetXml(array $headers, array $rows): string
    {
        $colCount = count($headers);
        $widths = [];
        for ($c = 0; $c < $colCount; $c++) {
            $widths[$c] = max(12, mb_strlen((string) $headers[$c]) + 4);
        }
        foreach ($rows as $r) {
            foreach ($r as $c => $val) {
                if ($c < $colCount && $val !== null) {
                    $len = mb_strlen((string) $val) + 3;
                    if ($len > $widths[$c]) {
                        $widths[$c] = min(48, $len);
                    }
                }
            }
        }

        $colsXml = '<cols>';
        for ($c = 0; $c < $colCount; $c++) {
            $colNum = $c + 1;
            $w = number_format((float) $widths[$c], 2, '.', '');
            $colsXml .= "<col min=\"{$colNum}\" max=\"{$colNum}\" width=\"{$w}\" customWidth=\"1\"/>";
        }
        $colsXml .= '</cols>';

        $sheetRows = [];

        // Header row (style s="1" bold)
        $headerCells = '';
        foreach ($headers as $c => $h) {
            $ref = self::columnLetters($c) . '1';
            $text = self::escapeXml((string) $h);
            $headerCells .= "<c r=\"{$ref}\" t=\"inlineStr\" s=\"1\"><is><t>{$text}</t></is></c>";
        }
        $sheetRows[] = "<row r=\"1\">{$headerCells}</row>";

        // Data rows
        foreach ($rows as $rowIdx => $row) {
            $rowNum = $rowIdx + 2;
            $cells = '';
            for ($c = 0; $c < $colCount; $c++) {
                $val = $row[$c] ?? '';
                $ref = self::columnLetters($c) . $rowNum;
                if (is_int($val) || is_float($val)) {
                    $num = (string) $val;
                    $cells .= "<c r=\"{$ref}\" t=\"n\"><v>{$num}</v></c>";
                } else {
                    $text = self::escapeXml((string) $val);
                    $cells .= "<c r=\"{$ref}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">{$text}</t></is></c>";
                }
            }
            $sheetRows[] = "<row r=\"{$rowNum}\">{$cells}</row>";
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . $colsXml
            . '<sheetData>' . implode('', $sheetRows) . '</sheetData>'
            . '</worksheet>';
    }

    private static function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private static function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbookXml(string $sheetName): string
    {
        $escaped = self::escapeXml($sheetName);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $escaped . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private static function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private static function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF0F172A"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '</cellXfs>'
            . '</styleSheet>';
    }

    /**
     * Pure-PHP ZIP fallback (used only if ext-zip is not loaded).
     *
     * @param  array<string, string>  $files
     */
    private static function buildZipFallback(array $files): string
    {
        $dataStream = '';
        $centralDir = '';
        $offset = 0;
        $count = 0;

        foreach ($files as $name => $uncompressed) {
            $crc = crc32($uncompressed);
            $uncLen = strlen($uncompressed);
            $compressed = function_exists('gzdeflate') ? gzdeflate($uncompressed, 6) : false;
            $method = $compressed !== false ? 8 : 0;
            $body = $compressed !== false ? $compressed : $uncompressed;
            $compLen = strlen($body);
            $nameLen = strlen($name);

            $localHeader = pack(
                'VvvvvvVVVvv',
                0x04034B50,
                20,
                0,
                $method,
                0,
                0,
                $crc,
                $compLen,
                $uncLen,
                $nameLen,
                0
            ) . $name;

            $dataStream .= $localHeader . $body;

            $centralDir .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014B50,
                20,
                20,
                0,
                $method,
                0,
                0,
                $crc,
                $compLen,
                $uncLen,
                $nameLen,
                0,
                0,
                0,
                0,
                0,
                $offset
            ) . $name;

            $offset += strlen($localHeader) + $compLen;
            $count++;
        }

        $eocd = pack(
            'VvvvvVVv',
            0x06054B50,
            0,
            0,
            $count,
            $count,
            strlen($centralDir),
            $offset,
            0
        );

        return $dataStream . $centralDir . $eocd;
    }
}
