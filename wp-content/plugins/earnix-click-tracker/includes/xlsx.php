<?php
namespace Earnix\ClickTracker;

use RuntimeException;
use ZipStream\CompressionMethod;
use ZipStream\ZipStream;

defined('ABSPATH') || exit;

final class Xlsx {
    private const XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const PACKAGE_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';
    private const CONTENT = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
    private const MAX_ROWS = 1048576;

    private static function autoload(string $class): void {
        $prefix = 'ZipStream\\';
        if (str_starts_with($class, $prefix)) {
            $file = __DIR__ . '/../vendor/zipstream/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
        }
    }

    /** @return resource */
    public static function build(Query $query, int $snapshot, array $summary) {
        spl_autoload_register([self::class, 'autoload']);
        $output = self::temporary_file();
        try {
            $compression = function_exists('deflate_init') && function_exists('deflate_add')
                ? CompressionMethod::DEFLATE
                : CompressionMethod::STORE;
            $zip = new ZipStream(outputStream: $output, defaultCompressionMethod: $compression, sendHttpHeaders: false);
            $sheets = ['خلاصه'];
            $total = $summary['total'];
            $members = $summary['kinds']['member']['clicks'];
            $guests = $summary['kinds']['guest']['clicks'];
            $anonymous = $summary['kinds']['anonymous']['clicks'];

            $sheet = self::sheet(['شاخص', 'تعداد کلیک', 'سهم از کل'], [32, 19, 19]);
            try {
                $summary_rows = [
                    ['مجموع کلیک‌ها', $total],
                    ['اعضا', $members],
                    ['غیراعضا', $guests + $anonymous],
                    ['مهمان ثبت‌شده', $guests],
                    ['ناشناس', $anonymous],
                ];
                foreach (Catalog::CATEGORIES as $key => $label) {
                    $summary_rows[] = [$label, $summary['categories'][$key]];
                }
                foreach ($summary_rows as $index => [$label, $count]) {
                    self::row($sheet, $index + 2, [$label, $count, $total ? $count / $total : 0.0], [2]);
                }
                self::add_sheet($zip, $sheet, 1);
            } finally {
                fclose($sheet);
            }

            $logs = ['نام', 'موبایل', 'نوع کاربر', 'دسته', 'آیتم', 'لینک مقصد', 'صفحه مبدأ', 'تاریخ شمسی', 'ساعت تهران', 'دستگاه'];
            $widths = [25, 18, 22, 29, 28, 52, 47, 17, 16, 17];
            $sheet = self::sheet($logs, $widths);
            try {
                $sheets[] = 'لاگ کلیک‌ها';
                $line = 2;
                foreach ($query->export_rows($snapshot) as $entry) {
                    if ($line > self::MAX_ROWS) {
                        self::add_sheet($zip, $sheet, count($sheets));
                        fclose($sheet);
                        $sheet = self::sheet($logs, $widths);
                        $sheets[] = 'لاگ کلیک‌ها ' . count($sheets);
                        $line = 2;
                    }
                    self::row($sheet, $line++, [
                        $entry['name'], $entry['mobile'], $entry['kind'], $entry['category'], $entry['item'],
                        $entry['destination'], $entry['source'], $entry['date'], $entry['time'], $entry['device'],
                    ]);
                }
                self::add_sheet($zip, $sheet, count($sheets));
            } finally {
                if (is_resource($sheet)) {
                    fclose($sheet);
                }
            }

            self::package($zip, $sheets);
            $zip->finish();
            rewind($output);
            return $output;
        } catch (\Throwable $error) {
            fclose($output);
            throw $error;
        } finally {
            spl_autoload_unregister([self::class, 'autoload']);
        }
    }

    /** @return resource */
    private static function temporary_file() {
        $file = tmpfile();
        if ($file === false) {
            throw new RuntimeException('فضای موقت برای خروجی اکسل در دسترس نیست.');
        }
        return $file;
    }

    private static function write($file, string $data): void {
        if (fwrite($file, $data) !== strlen($data)) {
            throw new RuntimeException('نوشتن فایل موقت اکسل ناموفق بود.');
        }
    }

    private static function escape(string $value): string {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', '', $value) ?? '';
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @return resource */
    private static function sheet(array $headers, array $widths) {
        $file = self::temporary_file();
        try {
            $cols = '';
            foreach ($widths as $index => $width) {
                $number = $index + 1;
                $cols .= '<col min="' . $number . '" max="' . $number . '" width="' . $width . '" customWidth="1"/>';
            }
            self::write($file, self::XML . '<worksheet xmlns="' . self::MAIN . '">'
                . '<sheetViews><sheetView workbookViewId="0" rightToLeft="1"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
                . '<selection pane="bottomLeft" activeCell="A2" sqref="A2"/></sheetView></sheetViews>'
                . '<cols>' . $cols . '</cols><sheetData>');
            self::row($file, 1, $headers);
            return $file;
        } catch (\Throwable $error) {
            fclose($file);
            throw $error;
        }
    }

    private static function row($file, int $index, array $cells, array $percent = []): void {
        $xml = '<row r="' . $index . '">';
        foreach ($cells as $column => $value) {
            $cell = chr(65 + $column) . $index;
            if (is_int($value) || is_float($value)) {
                $style = in_array($column, $percent, true) ? ' s="2"' : '';
                $xml .= '<c r="' . $cell . '"' . $style . '><v>' . $value . '</v></c>';
            } else {
                // Explicit inline strings preserve leading zeros and prevent Excel formula injection.
                $style = $index === 1 ? ' s="1"' : '';
                $xml .= '<c r="' . $cell . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">'
                    . self::escape($value) . '</t></is></c>';
            }
        }
        self::write($file, $xml . '</row>');
    }

    private static function add_sheet(ZipStream $zip, $sheet, int $number): void {
        self::write($sheet, '</sheetData></worksheet>');
        rewind($sheet);
        $zip->addFileFromStream(fileName: 'xl/worksheets/sheet' . $number . '.xml', stream: $sheet);
    }

    private static function package(ZipStream $zip, array $names): void {
        $overrides = '';
        $sheets = '';
        $relationships = '';
        foreach ($names as $index => $name) {
            $id = $index + 1;
            $file = 'worksheets/sheet' . $id . '.xml';
            $overrides .= '<Override PartName="/xl/' . $file . '" ContentType="' . self::CONTENT . '.worksheet+xml"/>';
            $relationships .= '<Relationship Id="rId' . $id . '" Type="' . self::REL . '/worksheet" Target="' . $file . '"/>';
            $sheets .= '<sheet name="' . self::escape($name) . '" sheetId="' . $id . '" r:id="rId' . $id . '"/>';
        }
        $zip->addFile('[Content_Types].xml', self::XML
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="' . self::CONTENT . '.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="' . self::CONTENT . '.styles+xml"/>' . $overrides . '</Types>');
        $zip->addFile('_rels/.rels', self::XML . '<Relationships xmlns="' . self::PACKAGE_REL . '">'
            . '<Relationship Id="rId1" Type="' . self::REL . '/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFile('xl/workbook.xml', self::XML . '<workbook xmlns="' . self::MAIN . '" xmlns:r="' . self::REL . '">'
            . '<bookViews><workbookView/></bookViews><sheets>' . $sheets . '</sheets></workbook>');
        $zip->addFile('xl/_rels/workbook.xml.rels', self::XML . '<Relationships xmlns="' . self::PACKAGE_REL . '">'
            . $relationships . '<Relationship Id="rIdStyles" Type="' . self::REL . '/styles" Target="styles.xml"/></Relationships>');
        $zip->addFile('xl/styles.xml', self::XML . '<styleSheet xmlns="' . self::MAIN . '">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF132C4B"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="10" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
    }
}
