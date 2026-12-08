<?php

namespace App\Support;

use DOMDocument;
use InvalidArgumentException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Dependency-free spreadsheet reader (.xlsx, .xls, .csv) with strict XXE protection (LIBXML_NONET)
 * and flexible case-insensitive column mapping for Tele-Sales supervisor bulk lead imports.
 */
class SpreadsheetLeadReader
{
    private const HEADER_ALIASES = [
        'consumer_name' => ['consumer_name', 'name', 'customer_name', 'client_name', 'full_name', 'consumer'],
        'phone' => ['phone', 'mobile', 'phone_number', 'mobile_number', 'contact', 'contact_no', 'phone_no', 'mobile_no'],
        'address' => ['address', 'site_address', 'full_address', 'location', 'street_address'],
        'pincode' => ['pincode', 'pin_code', 'pin', 'postal_code', 'zip', 'zipcode'],
        'capacity_kw' => ['capacity_kw', 'capacity', 'kw', 'system_capacity', 'solar_capacity', 'capacity_in_kw'],
        'panel_capacity_wp' => ['panel_capacity_wp', 'panel_wp', 'wp', 'module_wp', 'panel_wattage', 'watt_peak'],
        'connection_type' => ['connection_type', 'conn_type', 'connection', 'category', 'meter_type'],
        'whatsapp_location_link' => [
            'whatsapp_location_link',
            'location_link',
            'map_link',
            'google_maps_link',
            'gps_link',
            'whatsapp_location',
        ],
        'remark' => ['remark', 'remarks', 'notes', 'note', 'comment', 'comments'],
    ];

    /**
     * Parse raw rows (including header row) from an uploaded .xlsx, .xls, or .csv file.
     *
     * @return list<list<string>>
     */
    public function readRows(string $filePath, string $extension): array
    {
        $ext = strtolower(trim($extension));

        return match ($ext) {
            'csv', 'txt' => $this->readCsv($filePath),
            'xlsx' => $this->readXlsx($filePath),
            'xls' => $this->readXls($filePath),
            default => throw new InvalidArgumentException("Unsupported spreadsheet format: .{$ext}"),
        };
    }

    /**
     * Map parsed spreadsheet rows using flexible case-insensitive header detection.
     *
     * @param  list<list<string>>  $rawRows
     * @return array{
     *     headers_found: array<string, int>,
     *     rows: list<array{row_number: int, data: array<string, string|null>}>
     * }
     */
    public function mapLeadRows(array $rawRows): array
    {
        if (empty($rawRows)) {
            throw new InvalidArgumentException('Uploaded spreadsheet is empty.');
        }

        $headerRowIndex = null;
        $headerMap = [];

        foreach ($rawRows as $idx => $row) {
            $nonEmpty = array_filter($row, static fn ($v): bool => trim((string) $v) !== '');
            if (empty($nonEmpty)) {
                continue;
            }
            $headerRowIndex = $idx;
            $headerMap = $this->resolveHeaderMap($row);
            break;
        }

        if ($headerRowIndex === null || empty($headerMap)) {
            throw new InvalidArgumentException('Could not detect valid header columns in the uploaded spreadsheet.');
        }

        if (!isset($headerMap['consumer_name']) && !isset($headerMap['phone'])) {
            throw new InvalidArgumentException(
                'Spreadsheet header must include at least Consumer Name (consumer_name/name) and Phone (phone/mobile) columns.'
            );
        }

        $mapped = [];
        $count = count($rawRows);
        for ($i = $headerRowIndex + 1; $i < $count; $i++) {
            $row = $rawRows[$i];
            $allEmpty = true;
            foreach ($row as $cell) {
                if (trim((string) $cell) !== '') {
                    $allEmpty = false;
                    break;
                }
            }
            if ($allEmpty) {
                continue;
            }

            $record = [];
            foreach (array_keys(self::HEADER_ALIASES) as $canonical) {
                if (isset($headerMap[$canonical])) {
                    $colIdx = $headerMap[$canonical];
                    $val = trim((string) ($row[$colIdx] ?? ''));
                    $record[$canonical] = $val !== '' ? $val : null;
                } else {
                    $record[$canonical] = null;
                }
            }

            $mapped[] = [
                'row_number' => $i + 1, // 1-based spreadsheet row index
                'data' => $record,
            ];
        }

        return [
            'headers_found' => $headerMap,
            'rows' => $mapped,
        ];
    }

    public static function normalizeConnectionType(?string $raw): string
    {
        $val = strtolower(trim((string) $raw));
        if ($val === '') {
            return 'residential';
        }
        $slug = preg_replace('/[^a-z0-9]+/', '_', $val);
        $slug = trim((string) $slug, '_');

        if ($slug === 'commercial' || str_contains($slug, 'comm') || $slug === 'business' || $slug === 'industrial') {
            return 'commercial';
        }
        if ($slug === 'rwa_society' || $slug === 'rwa' || str_contains($slug, 'rwa') || str_contains($slug, 'society') || str_contains($slug, 'apartment')) {
            return 'rwa_society';
        }

        return 'residential';
    }

    public static function resolvePaymentMode(float $capacityKw): string
    {
        return $capacityKw <= 3.00 ? 'post_connection' : 'pre_payment';
    }

    /**
     * @param  list<string>  $headerRow
     * @return array<string, int>
     */
    private function resolveHeaderMap(array $headerRow): array
    {
        $map = [];
        foreach ($headerRow as $colIndex => $rawHeader) {
            $normalized = strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $rawHeader)));
            $normalized = trim((string) preg_replace('/[^a-z0-9]+/i', '_', $normalized), '_');
            if ($normalized === '') {
                continue;
            }

            foreach (self::HEADER_ALIASES as $canonical => $aliases) {
                if (!isset($map[$canonical]) && in_array($normalized, $aliases, true)) {
                    $map[$canonical] = $colIndex;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * @return list<list<string>>
     */
    private function readCsv(string $filePath): array
    {
        $rawContent = file_get_contents($filePath);
        if ($rawContent === false) {
            throw new InvalidArgumentException('Unable to read uploaded CSV file.');
        }

        $rawContent = preg_replace('/^\xEF\xBB\xBF/', '', $rawContent) ?? $rawContent;
        $lines = preg_split("/\r\n|\n|\r/", $rawContent) ?: [];

        $delimiter = ',';
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            if (substr_count($line, ';') > substr_count($line, ',') && str_contains($line, ';')) {
                $delimiter = ';';
            } elseif (substr_count($line, "\t") > substr_count($line, ',') && str_contains($line, "\t")) {
                $delimiter = "\t";
            }
            break;
        }

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new InvalidArgumentException('Failed to initialize CSV stream.');
        }

        try {
            fwrite($handle, $rawContent);
            rewind($handle);
            $rows = [];
            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                $rows[] = array_map(static fn ($cell): string => trim((string) ($cell ?? '')), $row);
            }
            return $rows;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return list<list<string>>
     */
    private function readXlsx(string $filePath): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new InvalidArgumentException('ZIP extension is required to parse .xlsx files.');
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new InvalidArgumentException('Invalid or corrupted .xlsx spreadsheet.');
        }

        try {
            // Zip Slip / XML bomb guard
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = (string) ($stat['name'] ?? '');
                if (str_contains($name, '..') || str_starts_with($name, '/')) {
                    throw new InvalidArgumentException('Unsafe archive entry detected in .xlsx upload.');
                }
                if (($stat['size'] ?? 0) > 25 * 1024 * 1024) {
                    throw new InvalidArgumentException('Spreadsheet XML entry exceeds safe size limit.');
                }
            }

            $sharedStrings = $this->parseXlsxSharedStrings($zip);
            $sheetPath = $this->resolveFirstWorksheetPath($zip);
            $sheetXmlStr = $zip->getFromName($sheetPath);
            if ($sheetXmlStr === false) {
                throw new InvalidArgumentException('Could not locate worksheet data inside .xlsx file.');
            }

            $sheetXml = $this->safeLoadXml($sheetXmlStr);
            $sheetXml->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

            $rows = [];
            $rowNodes = $sheetXml->xpath('//s:sheetData/s:row') ?: $sheetXml->sheetData->row ?? [];
            foreach ($rowNodes as $rowNode) {
                $rowCells = [];
                $maxCol = -1;
                $colCursor = 0;

                foreach ($rowNode->c as $cell) {
                    $ref = (string) ($cell['r'] ?? '');
                    if ($ref !== '' && preg_match('/^([A-Z]+)/i', $ref, $m)) {
                        $colIdx = $this->columnLettersToIndex($m[1]);
                        $colCursor = $colIdx + 1;
                    } else {
                        $colIdx = $colCursor++;
                    }
                    if ($colIdx > $maxCol) {
                        $maxCol = $colIdx;
                    }

                    $type = (string) ($cell['t'] ?? '');
                    $value = '';

                    if ($type === 's') {
                        $ssIdx = (int) ((string) ($cell->v ?? 0));
                        $value = $sharedStrings[$ssIdx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        $value = $this->extractXmlText($cell->is);
                    } elseif ($type === 'b') {
                        $value = ((string) ($cell->v ?? '')) === '1' ? 'TRUE' : 'FALSE';
                    } else {
                        $value = (string) ($cell->v ?? '');
                    }

                    $rowCells[$colIdx] = trim($value);
                }

                if ($maxCol >= 0) {
                    $denseRow = [];
                    for ($c = 0; $c <= $maxCol; $c++) {
                        $denseRow[] = $rowCells[$c] ?? '';
                    }
                    $rows[] = $denseRow;
                }
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    /**
     * Support .xls saved as XML SpreadsheetML 2003, HTML table export, CSV fallback, or OOXML misnamed as .xls.
     *
     * @return list<list<string>>
     */
    private function readXls(string $filePath): array
    {
        $head = (string) file_get_contents($filePath, false, null, 0, 2048);

        // If an .xlsx archive was renamed to .xls
        if (str_starts_with($head, "PK\x03\x04")) {
            return $this->readXlsx($filePath);
        }

        // Legacy BIFF8 / OLE2 binary .xls
        if (str_starts_with($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
            return $this->readBiff8Xls($filePath);
        }

        $trimmed = ltrim($head);
        $lower = strtolower($trimmed);

        // SpreadsheetML 2003 XML
        if (str_contains($lower, '<workbook') || str_contains($lower, 'schemas-microsoft-com:office:spreadsheet')) {
            $content = file_get_contents($filePath);
            if ($content === false) {
                throw new InvalidArgumentException('Unable to read .xls XML file.');
            }
            $xml = $this->safeLoadXml($content);
            $xml->registerXPathNamespace('ss', 'urn:schemas-microsoft-com:office:spreadsheet');
            $rowNodes = $xml->xpath('//ss:Worksheet[1]//ss:Table/ss:Row') ?: $xml->xpath('//*[local-name()="Row"]') ?: [];
            $rows = [];
            foreach ($rowNodes as $rowNode) {
                $rowArr = [];
                $colCursor = 0;
                foreach ($rowNode->children('urn:schemas-microsoft-com:office:spreadsheet')->Cell ?? $rowNode->children() as $cell) {
                    $attrs = $cell->attributes('urn:schemas-microsoft-com:office:spreadsheet');
                    $idxAttr = (string) ($attrs['Index'] ?? '');
                    if ($idxAttr !== '' && ctype_digit($idxAttr)) {
                        $targetIdx = max(0, ((int) $idxAttr) - 1);
                        while ($colCursor < $targetIdx) {
                            $rowArr[] = '';
                            $colCursor++;
                        }
                    }
                    $dataText = '';
                    $dataNode = $cell->children('urn:schemas-microsoft-com:office:spreadsheet')->Data ?? $cell->Data ?? null;
                    if ($dataNode !== null) {
                        $dataText = trim((string) $dataNode);
                    } else {
                        $dataText = trim((string) $cell);
                    }
                    $rowArr[] = $dataText;
                    $colCursor++;
                }
                if (!empty($rowArr)) {
                    $rows[] = $rowArr;
                }
            }
            return $rows;
        }

        // HTML table exported as .xls
        if (str_contains($lower, '<html') || str_contains($lower, '<table')) {
            $content = file_get_contents($filePath);
            if ($content === false) {
                throw new InvalidArgumentException('Unable to read HTML .xls file.');
            }
            $dom = new DOMDocument();
            $prevErrors = libxml_use_internal_errors(true);
            try {
                // Reject DOCTYPE / ENTITY definitions to block XXE even in HTML mode
                if (preg_match('/<!\s*(DOCTYPE|ENTITY)/i', $content)) {
                    throw new InvalidArgumentException('Disallowed XML/DOCTYPE declaration in spreadsheet.');
                }
                $dom->loadHTML($content, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($prevErrors);
            }

            $rows = [];
            foreach ($dom->getElementsByTagName('tr') as $tr) {
                $rowArr = [];
                foreach ($tr->childNodes as $cell) {
                    if ($cell instanceof \DOMElement && in_array(strtolower($cell->tagName), ['th', 'td'], true)) {
                        $rowArr[] = trim(preg_replace('/\s+/', ' ', $cell->textContent) ?? '');
                    }
                }
                if (!empty($rowArr)) {
                    $rows[] = $rowArr;
                }
            }
            return $rows;
        }

        // Plain CSV/TSV saved with .xls extension
        return $this->readCsv($filePath);
    }

    /**
     * Minimal OLE2 + BIFF8 (.xls) reader extracting shared strings and cell values from first worksheet.
     *
     * @return list<list<string>>
     */
    private function readBiff8Xls(string $filePath): array
    {
        $data = file_get_contents($filePath);
        if ($data === false || strlen($data) < 512) {
            throw new InvalidArgumentException('Invalid binary .xls file.');
        }

        $sectorSize = 1 << unpack('v', substr($data, 30, 2))[1];
        $miniSectorSize = 1 << unpack('v', substr($data, 32, 2))[1];
        $fatSectorsCount = unpack('V', substr($data, 44, 4))[1];
        $firstDirSector = unpack('V', substr($data, 48, 4))[1];
        $miniStreamCutoff = unpack('V', substr($data, 56, 4))[1];
        $firstMiniFatSector = unpack('V', substr($data, 60, 4))[1];
        $difatCount = unpack('V', substr($data, 72, 4))[1];

        $fatSectorIds = [];
        for ($i = 0; $i < min(109, $fatSectorsCount); $i++) {
            $id = unpack('V', substr($data, 76 + ($i * 4), 4))[1];
            if ($id < 0xFFFFFFFC) {
                $fatSectorIds[] = $id;
            }
        }
        $nextDifat = unpack('V', substr($data, 68, 4))[1];
        for ($d = 0; $d < $difatCount && $nextDifat < 0xFFFFFFFC; $d++) {
            $sec = $this->oleReadSector($data, $nextDifat, $sectorSize);
            $entries = intdiv($sectorSize, 4) - 1;
            for ($i = 0; $i < $entries && count($fatSectorIds) < $fatSectorsCount; $i++) {
                $id = unpack('V', substr($sec, $i * 4, 4))[1];
                if ($id < 0xFFFFFFFC) {
                    $fatSectorIds[] = $id;
                }
            }
            $nextDifat = unpack('V', substr($sec, $entries * 4, 4))[1];
        }

        $fat = [];
        foreach ($fatSectorIds as $sid) {
            $sec = $this->oleReadSector($data, $sid, $sectorSize);
            $cnt = intdiv(strlen($sec), 4);
            for ($i = 0; $i < $cnt; $i++) {
                $fat[] = unpack('V', substr($sec, $i * 4, 4))[1];
            }
        }

        $dirStream = $this->oleReadChain($data, $fat, $firstDirSector, $sectorSize);
        $workbookEntry = null;
        $rootEntry = null;
        $dirCount = intdiv(strlen($dirStream), 128);
        for ($i = 0; $i < $dirCount; $i++) {
            $entry = substr($dirStream, $i * 128, 128);
            $nameLen = unpack('v', substr($entry, 64, 2))[1];
            $type = ord($entry[66]);
            if ($type === 0 || $nameLen < 2) {
                continue;
            }
            $rawName = substr($entry, 0, max(0, $nameLen - 2));
            $name = str_replace("\0", '', $rawName);
            $startSector = unpack('V', substr($entry, 116, 4))[1];
            $streamSize = unpack('V', substr($entry, 120, 4))[1];
            if ($type === 5) {
                $rootEntry = ['start' => $startSector, 'size' => $streamSize];
            } elseif (in_array(strtolower($name), ['workbook', 'book'], true)) {
                $workbookEntry = ['start' => $startSector, 'size' => $streamSize];
            }
        }

        if ($workbookEntry === null) {
            throw new InvalidArgumentException('Could not locate Workbook stream inside .xls file.');
        }

        if ($workbookEntry['size'] < $miniStreamCutoff && $rootEntry !== null && $firstMiniFatSector < 0xFFFFFFFC) {
            $miniContainer = $this->oleReadChain($data, $fat, $rootEntry['start'], $sectorSize, $rootEntry['size']);
            $miniFatRaw = $this->oleReadChain($data, $fat, $firstMiniFatSector, $sectorSize);
            $miniFat = [];
            for ($i = 0; $i < intdiv(strlen($miniFatRaw), 4); $i++) {
                $miniFat[] = unpack('V', substr($miniFatRaw, $i * 4, 4))[1];
            }
            $workbookData = $this->oleReadMiniChain($miniContainer, $miniFat, $workbookEntry['start'], $miniSectorSize, $workbookEntry['size']);
        } else {
            $workbookData = $this->oleReadChain($data, $fat, $workbookEntry['start'], $sectorSize, $workbookEntry['size']);
        }

        return $this->parseBiff8Workbook($workbookData);
    }

    private function oleReadSector(string $data, int $sectorId, int $sectorSize): string
    {
        $offset = ($sectorId + 1) * $sectorSize;
        return substr($data, $offset, $sectorSize);
    }

    /**
     * @param  list<int>  $fat
     */
    private function oleReadChain(string $data, array $fat, int $startSector, int $sectorSize, ?int $limit = null): string
    {
        $out = '';
        $cur = $startSector;
        $visited = 0;
        while ($cur < 0xFFFFFFFC && isset($fat[$cur]) && $visited < 65536) {
            $out .= $this->oleReadSector($data, $cur, $sectorSize);
            $cur = $fat[$cur];
            $visited++;
        }
        return $limit !== null ? substr($out, 0, $limit) : $out;
    }

    /**
     * @param  list<int>  $miniFat
     */
    private function oleReadMiniChain(string $container, array $miniFat, int $startSector, int $miniSectorSize, int $limit): string
    {
        $out = '';
        $cur = $startSector;
        $visited = 0;
        while ($cur < 0xFFFFFFFC && isset($miniFat[$cur]) && $visited < 65536) {
            $out .= substr($container, $cur * $miniSectorSize, $miniSectorSize);
            $cur = $miniFat[$cur];
            $visited++;
        }
        return substr($out, 0, $limit);
    }

    /**
     * @return list<list<string>>
     */
    private function parseBiff8Workbook(string $wb): array
    {
        $len = strlen($wb);
        $pos = 0;
        $records = [];

        while ($pos + 4 <= $len) {
            $code = unpack('v', substr($wb, $pos, 2))[1];
            $rlen = unpack('v', substr($wb, $pos + 2, 2))[1];
            $pos += 4;
            $payload = substr($wb, $pos, $rlen);
            $pos += $rlen;
            $records[] = [$code, $payload];
        }

        // Parse SST + Continue records
        $sstStrings = [];
        $boundSheetOffsets = [];
        for ($i = 0, $n = count($records); $i < $n; $i++) {
            [$code, $payload] = $records[$i];
            if ($code === 0x0085 && strlen($payload) >= 4) {
                $boundSheetOffsets[] = unpack('V', substr($payload, 0, 4))[1];
            } elseif ($code === 0x00FC && strlen($payload) >= 8) {
                $sstStrings = $this->parseBiff8Sst($records, $i);
            }
        }

        $firstSheetOffset = $boundSheetOffsets[0] ?? 0;
        $pos = $firstSheetOffset;
        $cells = [];
        $started = false;

        while ($pos + 4 <= $len) {
            $code = unpack('v', substr($wb, $pos, 2))[1];
            $rlen = unpack('v', substr($wb, $pos + 2, 2))[1];
            $pos += 4;
            $payload = substr($wb, $pos, $rlen);
            $pos += $rlen;

            if ($code === 0x0809) {
                $started = true;
                continue;
            }
            if (!$started) {
                continue;
            }
            if ($code === 0x000A) { // EOF
                break;
            }

            if ($code === 0x00FD && strlen($payload) >= 10) { // LABELSST
                $row = unpack('v', substr($payload, 0, 2))[1];
                $col = unpack('v', substr($payload, 2, 2))[1];
                $sstIdx = unpack('V', substr($payload, 6, 4))[1];
                $cells[$row][$col] = trim((string) ($sstStrings[$sstIdx] ?? ''));
            } elseif ($code === 0x0203 && strlen($payload) >= 14) { // NUMBER
                $row = unpack('v', substr($payload, 0, 2))[1];
                $col = unpack('v', substr($payload, 2, 2))[1];
                $num = unpack('e', substr($payload, 6, 8))[1];
                $cells[$row][$col] = $this->formatBiffNumber($num);
            } elseif ($code === 0x027E && strlen($payload) >= 10) { // RK
                $row = unpack('v', substr($payload, 0, 2))[1];
                $col = unpack('v', substr($payload, 2, 2))[1];
                $rk = unpack('V', substr($payload, 6, 4))[1];
                $cells[$row][$col] = $this->formatBiffNumber($this->decodeRk($rk));
            } elseif ($code === 0x00BD && strlen($payload) >= 6) { // MULRK
                $row = unpack('v', substr($payload, 0, 2))[1];
                $firstCol = unpack('v', substr($payload, 2, 2))[1];
                $countRk = intdiv(strlen($payload) - 6, 6);
                for ($c = 0; $c < $countRk; $c++) {
                    $rk = unpack('V', substr($payload, 4 + ($c * 6) + 2, 4))[1];
                    $cells[$row][$firstCol + $c] = $this->formatBiffNumber($this->decodeRk($rk));
                }
            } elseif ($code === 0x0204 && strlen($payload) >= 8) { // LABEL
                $row = unpack('v', substr($payload, 0, 2))[1];
                $col = unpack('v', substr($payload, 2, 2))[1];
                [$str] = $this->readBiff8String($payload, 6, 2);
                $cells[$row][$col] = trim($str);
            }
        }

        if (empty($cells)) {
            throw new InvalidArgumentException('Could not extract rows from binary .xls file. Please re-save as .xlsx or .csv.');
        }

        ksort($cells);
        $maxRow = max(array_keys($cells));
        $rows = [];
        for ($r = 0; $r <= $maxRow; $r++) {
            if (!isset($cells[$r])) {
                continue;
            }
            $maxCol = max(array_keys($cells[$r]));
            $dense = [];
            for ($c = 0; $c <= $maxCol; $c++) {
                $dense[] = $cells[$r][$c] ?? '';
            }
            $rows[] = $dense;
        }

        return $rows;
    }

    /**
     * @param  list<array{0: int, 1: string}>  $records
     * @return list<string>
     */
    private function parseBiff8Sst(array $records, int $sstIndex): array
    {
        $chunks = [$records[$sstIndex][1]];
        $j = $sstIndex + 1;
        while (isset($records[$j]) && $records[$j][0] === 0x003C) {
            $chunks[] = $records[$j][1];
            $j++;
        }

        $totalUnique = unpack('V', substr($chunks[0], 4, 4))[1];
        $chunkIdx = 0;
        $offset = 8;
        $strings = [];

        for ($s = 0; $s < $totalUnique; $s++) {
            if ($offset >= strlen($chunks[$chunkIdx])) {
                $chunkIdx++;
                if (!isset($chunks[$chunkIdx])) {
                    break;
                }
                $offset = 0;
            }

            $buf = $chunks[$chunkIdx];
            if ($offset + 3 > strlen($buf)) {
                break;
            }
            $charCount = unpack('v', substr($buf, $offset, 2))[1];
            $flags = ord($buf[$offset + 2]);
            $offset += 3;

            $rtRuns = ($flags & 0x08) ? unpack('v', substr($buf, $offset, 2))[1] : 0;
            $offset += ($flags & 0x08) ? 2 : 0;
            $extSize = ($flags & 0x04) ? unpack('V', substr($buf, $offset, 4))[1] : 0;
            $offset += ($flags & 0x04) ? 4 : 0;

            $isUtf16 = ($flags & 0x01) !== 0;
            $collected = '';
            $remaining = $charCount;

            while ($remaining > 0 && isset($chunks[$chunkIdx])) {
                $buf = $chunks[$chunkIdx];
                $avail = strlen($buf) - $offset;
                if ($avail <= 0) {
                    $chunkIdx++;
                    if (!isset($chunks[$chunkIdx])) {
                        break;
                    }
                    $isUtf16 = (ord($chunks[$chunkIdx][0]) & 0x01) !== 0;
                    $offset = 1;
                    continue;
                }
                $bytesPerChar = $isUtf16 ? 2 : 1;
                $takeChars = min($remaining, intdiv($avail, $bytesPerChar));
                if ($takeChars <= 0) {
                    break;
                }
                $slice = substr($buf, $offset, $takeChars * $bytesPerChar);
                $offset += $takeChars * $bytesPerChar;
                $remaining -= $takeChars;
                $collected .= $isUtf16
                    ? (function_exists('mb_convert_encoding') ? mb_convert_encoding($slice, 'UTF-8', 'UTF-16LE') : $slice)
                    : $slice;
            }

            // Skip formatting runs & phonetic ext bytes across chunk boundaries
            $skipBytes = ($rtRuns * 4) + $extSize;
            while ($skipBytes > 0 && isset($chunks[$chunkIdx])) {
                $avail = strlen($chunks[$chunkIdx]) - $offset;
                if ($avail >= $skipBytes) {
                    $offset += $skipBytes;
                    $skipBytes = 0;
                } else {
                    $skipBytes -= $avail;
                    $chunkIdx++;
                    $offset = 0;
                }
            }

            $strings[] = $collected;
        }

        return $strings;
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function readBiff8String(string $buf, int $offset, int $lenBytes): array
    {
        $charCount = $lenBytes === 2 ? unpack('v', substr($buf, $offset, 2))[1] : ord($buf[$offset]);
        $flags = ord($buf[$offset + $lenBytes]);
        $isUtf16 = ($flags & 0x01) !== 0;
        $byteLen = $charCount * ($isUtf16 ? 2 : 1);
        $raw = substr($buf, $offset + $lenBytes + 1, $byteLen);
        $str = $isUtf16 && function_exists('mb_convert_encoding')
            ? mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE')
            : $raw;
        return [$str, $offset + $lenBytes + 1 + $byteLen];
    }

    private function decodeRk(int $rk): float
    {
        if (($rk & 0x02) !== 0) {
            $intVal = $rk >> 2;
            if ($intVal & 0x20000000) {
                $intVal |= ~0x3FFFFFFF;
            }
            $val = (float) $intVal;
        } else {
            $packed = pack('VV', 0, $rk & 0xFFFFFFFC);
            $val = (float) unpack('e', $packed)[1];
        }
        return ($rk & 0x01) !== 0 ? $val / 100.0 : $val;
    }

    private function formatBiffNumber(float $num): string
    {
        if (abs($num - round($num)) < 1e-9 && abs($num) < 1e15) {
            return number_format($num, 0, '', '');
        }
        return rtrim(rtrim(sprintf('%.6F', $num), '0'), '.');
    }

    /**
     * @return list<string>
     */
    private function parseXlsxSharedStrings(ZipArchive $zip): array
    {
        $raw = $zip->getFromName('xl/sharedStrings.xml');
        if ($raw === false) {
            return [];
        }

        $xml = $this->safeLoadXml($raw);
        $strings = [];
        foreach ($xml->si as $si) {
            $strings[] = $this->extractXmlText($si);
        }
        return $strings;
    }

    private function resolveFirstWorksheetPath(ZipArchive $zip): string
    {
        $workbookRaw = $zip->getFromName('xl/workbook.xml');
        $relsRaw = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbookRaw !== false && $relsRaw !== false) {
            $wb = $this->safeLoadXml($workbookRaw);
            $rels = $this->safeLoadXml($relsRaw);

            $relMap = [];
            foreach ($rels->Relationship as $rel) {
                $relMap[(string) $rel['Id']] = (string) $rel['Target'];
            }

            $wb->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $sheets = $wb->xpath('//s:sheets/s:sheet') ?: [];
            if (!empty($sheets)) {
                $rAttrs = $sheets[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                $rid = (string) ($rAttrs['id'] ?? '');
                if ($rid !== '' && isset($relMap[$rid])) {
                    $target = ltrim($relMap[$rid], '/');
                    return str_starts_with($target, 'xl/') ? $target : ('xl/' . $target);
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private function safeLoadXml(string $xmlContent): SimpleXMLElement
    {
        if (preg_match('/<!\s*(DOCTYPE|ENTITY)/i', $xmlContent)) {
            throw new InvalidArgumentException('Disallowed XML DOCTYPE or ENTITY declaration.');
        }

        if (function_exists('libxml_set_external_entity_loader')) {
            libxml_set_external_entity_loader(static fn () => null);
        }
        $prevErrors = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_string($xmlContent, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
            if ($xml === false) {
                throw new InvalidArgumentException('Invalid or malformed spreadsheet XML structure.');
            }
            return $xml;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);
            if (function_exists('libxml_set_external_entity_loader')) {
                libxml_set_external_entity_loader(null);
            }
        }
    }

    private function extractXmlText(?SimpleXMLElement $node): string
    {
        if ($node === null) {
            return '';
        }
        if (isset($node->t)) {
            return (string) $node->t;
        }
        $text = '';
        foreach ($node->r as $run) {
            if (isset($run->t)) {
                $text .= (string) $run->t;
            }
        }
        return $text;
    }

    private function columnLettersToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }
        return max(0, $index - 1);
    }
}
