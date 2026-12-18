<?php

namespace App\Services\Imports;

use DateTimeImmutable;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Zero-dependency .xlsx worksheet reader.
 * Uses `ZipArchive` when `ext-zip` is enabled and transparently falls back to a
 * pure-PHP ZIP central-directory + `gzinflate()` extractor (core `ext-zlib` + `SimpleXML`)
 * so identical code runs on Windows local PHP (without ext-zip) and Linux aaPanel PHP 8.3.
 */
class SimpleXlsxReader
{
    /** @var array<int, bool> Built-in Excel date/datetime numFmtIds */
    private const BUILTIN_DATE_NUM_FMT_IDS = [
        14 => true, 15 => true, 16 => true, 17 => true,
        18 => true, 19 => true, 20 => true, 21 => true,
        22 => true, 45 => true, 46 => true, 47 => true,
    ];

    /**
     * Read rows from the specified sheet (or first sheet when null).
     *
     * @return array{
     *     sheet_name: string,
     *     headers: list<string>,
     *     rows: list<array{excel_row: int, values: array<string, ?string>}>
     * }
     */
    public function readSheet(string $filePath, ?string $preferredSheetName = null): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException("Excel file not found or unreadable: {$filePath}");
        }

        $entries = $this->extractZipEntries($filePath);

        [$sheetName, $sheetXmlPath] = $this->resolveSheetPath($entries, $preferredSheetName);
        if (!isset($entries[$sheetXmlPath])) {
            throw new RuntimeException("Worksheet XML entry '{$sheetXmlPath}' not found in workbook.");
        }

        $sharedStrings = isset($entries['xl/sharedStrings.xml'])
            ? $this->parseSharedStrings($entries['xl/sharedStrings.xml'])
            : [];

        $dateStyleIndexes = isset($entries['xl/styles.xml'])
            ? $this->parseDateStyleIndexes($entries['xl/styles.xml'])
            : [];

        $rawRows = $this->parseWorksheetRows($entries[$sheetXmlPath], $sharedStrings, $dateStyleIndexes);
        if (empty($rawRows)) {
            return [
                'sheet_name' => $sheetName,
                'headers'    => [],
                'rows'       => [],
            ];
        }

        // First non-empty row acts as header row
        $headerRowIndex = null;
        $headerMap = [];
        foreach ($rawRows as $idx => $rowData) {
            $nonEmpty = array_filter(
                $rowData['cells'],
                static fn (?string $v): bool => $v !== null && trim($v) !== ''
            );
            if (!empty($nonEmpty)) {
                $headerRowIndex = $idx;
                foreach ($rowData['cells'] as $colIdx => $cellVal) {
                    $label = trim((string) ($cellVal ?? ''));
                    if ($label !== '') {
                        $headerMap[$colIdx] = $label;
                    }
                }
                break;
            }
        }

        if ($headerRowIndex === null || empty($headerMap)) {
            return [
                'sheet_name' => $sheetName,
                'headers'    => [],
                'rows'       => [],
            ];
        }

        $headers = array_values($headerMap);
        $rows = [];

        foreach ($rawRows as $idx => $rowData) {
            if ($idx <= $headerRowIndex) {
                continue;
            }

            $assoc = [];
            foreach ($headerMap as $colIdx => $headerName) {
                $rawVal = $rowData['cells'][$colIdx] ?? null;
                $assoc[$headerName] = $rawVal;
            }

            $rows[] = [
                'excel_row' => $rowData['excel_row'],
                'values'    => $assoc,
            ];
        }

        return [
            'sheet_name' => $sheetName,
            'headers'    => $headers,
            'rows'       => $rows,
        ];
    }

    /**
     * Convert an Excel serial date number (1900 epoch) into `Y-m-d`.
     */
    public static function excelSerialToDate(float|int|string $serial): ?string
    {
        if (!is_numeric($serial)) {
            return null;
        }

        $days = (int) floor((float) $serial);
        if ($days < 1 || $days > 100000) {
            return null;
        }

        // Excel's 1900 leap-year quirk: serial 61 = 1900-03-01, so base is 1899-12-30.
        $base = new DateTimeImmutable('1899-12-30');
        $date = $base->modify("+{$days} days");

        return $date ? $date->format('Y-m-d') : null;
    }

    /**
     * Expand scientific notation numeric strings (e.g., `2.02176172251069E+16`) cleanly
     * into exact plain integer strings without losing trailing digits.
     */
    public static function normalizeNumericXmlValue(string $rawValue): string
    {
        $trimmed = trim($rawValue);
        if ($trimmed === '') {
            return '';
        }

        if (preg_match('/^([+-]?)(\d+)(?:\.(\d+))?[eE]([+-]?\d+)$/', $trimmed, $m) === 1) {
            $sign = $m[1] === '-' ? '-' : '';
            $intPart = $m[2];
            $fracPart = $m[3] ?? '';
            $exp = (int) $m[4];

            if ($exp >= 0) {
                $digits = $intPart . $fracPart;
                $shift = $exp - strlen($fracPart);
                if ($shift >= 0) {
                    return $sign . $digits . str_repeat('0', $shift);
                }

                $pos = strlen($digits) + $shift;
                $whole = substr($digits, 0, $pos);
                $dec = rtrim(substr($digits, $pos), '0');

                return $dec === '' ? ($sign . $whole) : ($sign . $whole . '.' . $dec);
            }
        }

        // Strip harmless trailing `.0` / `.00` on integer numbers stored as floats
        if (preg_match('/^([+-]?\d+)\.0+$/', $trimmed, $m) === 1) {
            return $m[1];
        }

        return $trimmed;
    }

    /**
     * Extract all relevant XML entries from an `.xlsx` ZIP archive.
     *
     * @return array<string, string>
     */
    private function extractZipEntries(string $filePath): array
    {
        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            $opened = $zip->open($filePath);
            if ($opened !== true) {
                throw new RuntimeException("Unable to open XLSX archive (ZipArchive code {$opened}): {$filePath}");
            }

            $entries = [];
            try {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = $zip->getNameIndex($i);
                    if (!is_string($name)) {
                        continue;
                    }
                    $normalized = ltrim(str_replace('\\', '/', $name), '/');
                    if (str_contains($normalized, '../')) {
                        continue;
                    }
                    $content = $zip->getFromIndex($i);
                    if (is_string($content)) {
                        $entries[$normalized] = $content;
                    }
                }
            } finally {
                $zip->close();
            }

            return $entries;
        }

        return $this->extractZipEntriesPurePhp($filePath);
    }

    /**
     * Pure-PHP ZIP central-directory extractor using core `ext-zlib` (`gzinflate`).
     * Supports stored (method 0) and deflate (method 8) entries including data-descriptor ZIPs.
     *
     * @return array<string, string>
     */
    private function extractZipEntriesPurePhp(string $filePath): array
    {
        $binary = file_get_contents($filePath);
        if (!is_string($binary) || strlen($binary) < 22) {
            throw new RuntimeException("Invalid or empty XLSX file: {$filePath}");
        }

        $len = strlen($binary);
        $searchStart = max(0, $len - 65557);
        $eocdPos = strrpos($binary, "\x50\x4b\x05\x06", $searchStart);
        if ($eocdPos === false) {
            throw new RuntimeException("Invalid XLSX ZIP archive (missing EOCD header): {$filePath}");
        }

        $eocd = unpack('vtotalEntries/VcdSize/VcdOffset', substr($binary, $eocdPos + 10, 10));
        if (!is_array($eocd)) {
            throw new RuntimeException("Corrupt XLSX ZIP EOCD header: {$filePath}");
        }

        $entries = [];
        $offset = (int) $eocd['cdOffset'];
        $totalEntries = (int) $eocd['totalEntries'];

        for ($i = 0; $i < $totalEntries; $i++) {
            if ($offset + 46 > $len || substr($binary, $offset, 4) !== "\x50\x4b\x01\x02") {
                break;
            }

            $cd = unpack(
                'vmethod/vmodTime/vmodDate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen/vdisk/vintAttr/VextAttr/VlocalOffset',
                substr($binary, $offset + 10, 36)
            );
            if (!is_array($cd)) {
                break;
            }

            $nameLen = (int) $cd['nameLen'];
            $extraLen = (int) $cd['extraLen'];
            $commentLen = (int) $cd['commentLen'];
            $entryName = ltrim(str_replace('\\', '/', substr($binary, $offset + 46, $nameLen)), '/');
            $offset += 46 + $nameLen + $extraLen + $commentLen;

            if ($entryName === '' || str_ends_with($entryName, '/') || str_contains($entryName, '../')) {
                continue;
            }

            $localOffset = (int) $cd['localOffset'];
            if ($localOffset + 30 > $len || substr($binary, $localOffset, 4) !== "\x50\x4b\x03\x04") {
                continue;
            }

            $localMeta = unpack('vnameLen/vextraLen', substr($binary, $localOffset + 26, 4));
            if (!is_array($localMeta)) {
                continue;
            }

            $dataStart = $localOffset + 30 + (int) $localMeta['nameLen'] + (int) $localMeta['extraLen'];
            $compSize = (int) $cd['compSize'];
            if ($dataStart + $compSize > $len) {
                continue;
            }

            $compressed = substr($binary, $dataStart, $compSize);
            $method = (int) $cd['method'];

            if ($method === 0) {
                $entries[$entryName] = $compressed;
            } elseif ($method === 8) {
                $inflated = @gzinflate($compressed);
                if (is_string($inflated)) {
                    $entries[$entryName] = $inflated;
                }
            }
        }

        return $entries;
    }

    /**
     * Resolve the target worksheet name and archive path from workbook metadata.
     *
     * @param  array<string, string>  $entries
     * @return array{0: string, 1: string}
     */
    private function resolveSheetPath(array $entries, ?string $preferredSheetName): array
    {
        if (!isset($entries['xl/workbook.xml'])) {
            if (isset($entries['xl/worksheets/sheet1.xml'])) {
                return ['Sheet1', 'xl/worksheets/sheet1.xml'];
            }
            throw new RuntimeException('Invalid XLSX archive: missing xl/workbook.xml.');
        }

        $relMap = [];
        if (isset($entries['xl/_rels/workbook.xml.rels'])) {
            $relsXml = $this->loadXml($entries['xl/_rels/workbook.xml.rels']);
            foreach ($relsXml->children() as $rel) {
                $attrs = $rel->attributes();
                $id = (string) ($attrs['Id'] ?? '');
                $target = (string) ($attrs['Target'] ?? '');
                if ($id !== '' && $target !== '') {
                    $target = ltrim($target, '/');
                    if (!str_starts_with($target, 'xl/')) {
                        $target = 'xl/' . $target;
                    }
                    $relMap[$id] = $target;
                }
            }
        }

        $wbXml = $this->loadXml($entries['xl/workbook.xml']);
        $wbXml->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $sheets = $wbXml->xpath('//m:sheets/m:sheet') ?: [];

        $firstCandidate = null;
        foreach ($sheets as $sheet) {
            $attrs = $sheet->attributes();
            $rAttrs = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $name = (string) ($attrs['name'] ?? 'Sheet1');
            $rId = (string) ($rAttrs['id'] ?? '');
            $path = $relMap[$rId] ?? 'xl/worksheets/sheet1.xml';

            if ($firstCandidate === null) {
                $firstCandidate = [$name, $path];
            }

            if ($preferredSheetName !== null && strcasecmp(trim($name), trim($preferredSheetName)) === 0) {
                return [$name, $path];
            }
        }

        if ($firstCandidate !== null) {
            return $firstCandidate;
        }

        return ['Sheet1', 'xl/worksheets/sheet1.xml'];
    }

    /**
     * Parse `xl/sharedStrings.xml`, supporting both plain `<si><t>` and rich-text `<si><r><t>`.
     *
     * @return list<string>
     */
    private function parseSharedStrings(string $xmlString): array
    {
        $xml = $this->loadXml($xmlString);
        $strings = [];

        foreach ($xml->children() as $si) {
            if ($si->getName() !== 'si') {
                continue;
            }

            if (isset($si->t)) {
                $strings[] = (string) $si->t;
                continue;
            }

            $buffer = '';
            foreach ($si->children() as $child) {
                if ($child->getName() === 'r' && isset($child->t)) {
                    $buffer .= (string) $child->t;
                } elseif ($child->getName() === 't') {
                    $buffer .= (string) $child;
                }
            }
            $strings[] = $buffer;
        }

        return $strings;
    }

    /**
     * Identify style (`xf`) indexes in `xl/styles.xml` that format numeric values as dates.
     *
     * @return array<int, bool>
     */
    private function parseDateStyleIndexes(string $xmlString): array
    {
        $xml = $this->loadXml($xmlString);
        $customFormats = [];

        if (isset($xml->numFmts)) {
            foreach ($xml->numFmts->children() as $numFmt) {
                $attrs = $numFmt->attributes();
                $id = (int) ($attrs['numFmtId'] ?? 0);
                $code = (string) ($attrs['formatCode'] ?? '');
                if ($id > 0) {
                    $customFormats[$id] = $code;
                }
            }
        }

        $dateStyleIndexes = [];
        if (isset($xml->cellXfs)) {
            $idx = 0;
            foreach ($xml->cellXfs->children() as $xf) {
                $attrs = $xf->attributes();
                $numFmtId = (int) ($attrs['numFmtId'] ?? 0);
                $isDate = isset(self::BUILTIN_DATE_NUM_FMT_IDS[$numFmtId]);

                if (!$isDate && isset($customFormats[$numFmtId])) {
                    $isDate = $this->isDateFormatCode($customFormats[$numFmtId]);
                }

                if ($isDate) {
                    $dateStyleIndexes[$idx] = true;
                }
                $idx++;
            }
        }

        return $dateStyleIndexes;
    }

    private function isDateFormatCode(string $formatCode): bool
    {
        // Strip quoted literals and bracketed locale/color directives
        $cleaned = preg_replace('/"[^"]*"|\[[^\]]*\]/', '', $formatCode) ?? '';
        $cleaned = strtolower(trim($cleaned));

        if ($cleaned === '' || $cleaned === '@' || str_contains($cleaned, '#') || str_contains($cleaned, '0.0')) {
            return false;
        }

        return preg_match('/[ymd]/', $cleaned) === 1;
    }

    /**
     * Parse worksheet rows with exact 1-based Excel row numbers and 0-based column indexes.
     *
     * @param  list<string>  $sharedStrings
     * @param  array<int, bool>  $dateStyleIndexes
     * @return list<array{excel_row: int, cells: array<int, ?string>}>
     */
    private function parseWorksheetRows(string $xmlString, array $sharedStrings, array $dateStyleIndexes): array
    {
        $xml = $this->loadXml($xmlString);
        $rows = [];

        if (!isset($xml->sheetData)) {
            return $rows;
        }

        $fallbackRowNum = 0;
        foreach ($xml->sheetData->children() as $row) {
            if ($row->getName() !== 'row') {
                continue;
            }
            $fallbackRowNum++;
            $rowAttrs = $row->attributes();
            $excelRow = isset($rowAttrs['r']) ? (int) $rowAttrs['r'] : $fallbackRowNum;

            $cells = [];
            $fallbackColIdx = 0;
            foreach ($row->children() as $cell) {
                if ($cell->getName() !== 'c') {
                    continue;
                }
                $cAttrs = $cell->attributes();
                $ref = (string) ($cAttrs['r'] ?? '');
                $colIdx = $ref !== '' ? $this->columnLettersToIndex($ref) : $fallbackColIdx;
                $fallbackColIdx = $colIdx + 1;

                $type = (string) ($cAttrs['t'] ?? '');
                $styleIdx = isset($cAttrs['s']) ? (int) $cAttrs['s'] : -1;

                $value = $this->extractCellValue($cell, $type, $styleIdx, $sharedStrings, $dateStyleIndexes);
                $cells[$colIdx] = $value;
            }

            $rows[] = [
                'excel_row' => $excelRow,
                'cells'     => $cells,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<string>  $sharedStrings
     * @param  array<int, bool>  $dateStyleIndexes
     */
    private function extractCellValue(
        SimpleXMLElement $cell,
        string $type,
        int $styleIdx,
        array $sharedStrings,
        array $dateStyleIndexes
    ): ?string {
        if ($type === 's') {
            if (!isset($cell->v)) {
                return null;
            }
            $idx = (int) (string) $cell->v;
            return $sharedStrings[$idx] ?? null;
        }

        if ($type === 'inlineStr') {
            if (!isset($cell->is)) {
                return null;
            }
            if (isset($cell->is->t)) {
                return (string) $cell->is->t;
            }
            $buf = '';
            foreach ($cell->is->children() as $child) {
                if ($child->getName() === 'r' && isset($child->t)) {
                    $buf .= (string) $child->t;
                } elseif ($child->getName() === 't') {
                    $buf .= (string) $child;
                }
            }
            return $buf;
        }

        if ($type === 'str' || $type === 'b' || $type === 'e') {
            return isset($cell->v) ? (string) $cell->v : null;
        }

        if (!isset($cell->v)) {
            return null;
        }

        $rawV = (string) $cell->v;
        if ($rawV === '') {
            return null;
        }

        if ($styleIdx >= 0 && isset($dateStyleIndexes[$styleIdx]) && is_numeric($rawV)) {
            $converted = self::excelSerialToDate($rawV);
            if ($converted !== null) {
                return $converted;
            }
        }

        return self::normalizeNumericXmlValue($rawV);
    }

    private function columnLettersToIndex(string $cellRef): int
    {
        if (preg_match('/^([A-Za-z]+)/', $cellRef, $m) !== 1) {
            return 0;
        }

        $letters = strtoupper($m[1]);
        $index = 0;
        $length = strlen($letters);
        for ($i = 0; $i < $length; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }

    private function loadXml(string $xmlString): SimpleXMLElement
    {
        $prev = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($xmlString, SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET);
            if ($xml === false) {
                throw new RuntimeException('Failed to parse XLSX XML entry.');
            }

            return $xml;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }
}
