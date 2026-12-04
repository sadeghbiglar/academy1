<?php

namespace App\Support;

use ZipArchive;

/**
 * نوشتن فایل Excel (xlsx) بدون هیچ وابستگی خارجی.
 *
 * چرا دست‌نویس و نه یک پکیج: هیچ کتابخانهٔ Excel/PDF در این پروژه نیست و
 * افزودن پکیج یعنی دست‌زدن به composer.json که بخشی از کار نیست. ساختار
 * xlsx یک zip با چند فایل XML است؛ همان را همین کلاس می‌سازد.
 *
 * سه قاعده که رعایتشان الزامی است:
 *  - متن‌ها inlineStr می‌شوند تا Excel آن‌ها را رشته بخواند و «۱۴۰۳/۰۵/۱۲»
 *    را به تاریخِ اشتباه تبدیل نکند.
 *  - اعداد عددی می‌مانند تا جمع و فرمول روی‌شان کار کند.
 *  - شیت راست‌به‌چپ است، وگرنه ستون اول سمت چپ می‌ایستد و جدولِ فارسی
 *    برعکس خوانده می‌شود.
 */
class XlsxWriter
{
    /**
     * فایل را در مسیر داده‌شده می‌سازد.
     *
     * @param  array<int, string>  $headers  نام ستون‌ها، فارسی
     * @param  iterable<int, array<int, mixed>>  $rows  سلول‌ها به ترتیب ستون‌ها
     */
    public function write(string $path, array $headers, iterable $rows, bool $rightToLeft = true): void
    {
        $directory = dirname($path);

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new \RuntimeException("پوشهٔ خروجی ساخته نشد: {$directory}");
        }

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("فایل Excel ساخته نشد: {$path}");
        }

        foreach ($this->parts($headers, $rows, $rightToLeft) as $name => $xml) {
            $zip->addFromString($name, $xml);
        }

        if (! $zip->close()) {
            throw new \RuntimeException("فایل Excel ناتمام ماند: {$path}");
        }
    }

    /**
     * بخش‌های داخل فایل zip.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     * @return array<string, string>
     */
    private function parts(array $headers, iterable $rows, bool $rightToLeft): array
    {
        $rows = $this->collect($rows);
        $widths = $this->widths($headers, $rows);

        return [
            '[Content_Types].xml' => $this->contentTypes(),
            '_rels/.rels' => $this->packageRels(),
            'docProps/core.xml' => $this->coreProperties(),
            'docProps/app.xml' => $this->appProperties(),
            'xl/workbook.xml' => $this->workbook(),
            'xl/_rels/workbook.xml.rels' => $this->workbookRels(),
            'xl/styles.xml' => $this->styles(),
            'xl/worksheets/sheet1.xml' => $this->sheet($headers, $rows, $widths, $rightToLeft),
        ];
    }

    /** @return array<int, array<int, mixed>> */
    private function collect(iterable $rows): array
    {
        $out = [];

        foreach ($rows as $row) {
            $out[] = array_values(is_array($row) ? $row : iterator_to_array($row));
        }

        return $out;
    }

    /**
     * عرض ستون‌ها از خود داده درمی‌آید؛ ستون‌های خالی هم عرض معقول می‌گیرند.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     * @return array<int, float>
     */
    private function widths(array $headers, array $rows): array
    {
        $widths = [];

        foreach ($headers as $column => $header) {
            $longest = mb_strlen((string) $header);

            foreach ($rows as $row) {
                $value = $row[$column] ?? null;

                if ($value !== null && ! is_bool($value)) {
                    $longest = max($longest, mb_strlen((string) $value));
                }
            }

            // ستون‌های عددی جا برای جداکنندهٔ هزارگان می‌خواهند
            $widths[$column] = max(10, min(45, $longest * 1.5 + 4));
        }

        return $widths;
    }

    /** @param  array<int, string>  $headers */
    private function sheet(array $headers, array $rows, array $widths, bool $rightToLeft): string
    {
        $lastColumn = $this->column(max(0, count($headers) - 1));
        $lastRow = count($rows) + 1;

        $columns = '';

        foreach ($widths as $index => $width) {
            $columns .= sprintf(
                '<col min="%d" max="%d" width="%.2f" customWidth="1"/>',
                $index + 1,
                $index + 1,
                $width,
            );
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $xml .= '<dimension ref="A1:'.$lastColumn.$lastRow.'"/>';
        $xml .= '<sheetViews><sheetView workbookViewId="0"'.($rightToLeft ? ' rightToLeft="1"' : '').'>'
            .'<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
            .'</sheetView></sheetViews>';
        $xml .= '<sheetFormatPr defaultRowHeight="16"/>';
        $xml .= '<cols>'.$columns.'</cols>';
        $xml .= '<sheetData>';

        $xml .= $this->row(1, $headers, 1);

        foreach ($rows as $index => $row) {
            $xml .= $this->row($index + 2, $row, 2);
        }

        $xml .= '</sheetData>';
        $xml .= '</worksheet>';

        return $xml;
    }

    /**
     * @param  array<int, mixed>  $cells
     */
    private function row(int $number, array $cells, int $style): string
    {
        $xml = '<row r="'.$number.'">';

        foreach ($cells as $index => $value) {
            $reference = $this->column($index).$number;

            if (is_int($value) || is_float($value)) {
                $xml .= '<c r="'.$reference.'" s="'.$style.'"><v>'.$value.'</v></c>';

                continue;
            }

            if (is_bool($value)) {
                $xml .= '<c r="'.$reference.'" s="'.$style.'" t="b"><v>'.($value ? 1 : 0).'</v></c>';

                continue;
            }

            $xml .= '<c r="'.$reference.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'
                .$this->escape((string) $value)
                .'</t></is></c>';
        }

        return $xml.'</row>';
    }

    /** شمارهٔ ستون به نام ستون: 0 → A، 25 → Z، 26 → AA */
    private function column(int $index): string
    {
        $name = '';

        while ($index >= 0) {
            $name = chr(65 + ($index % 26)).$name;
            $index = intdiv($index, 26) - 1;
        }

        return $name;
    }

    /** کاراکترهای کنترلی در XML ممنوع‌اند و کل فایل را باز نمی‌کنند. */
    private function escape(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '';

        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            .'<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            .'</Types>';
    }

    private function packageRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            .'</Relationships>';
    }

    private function coreProperties(): string
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<cp:core-properties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
            .'xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" '
            .'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:creator>academy1</dc:creator><cp:lastModifiedBy>academy1</cp:lastModifiedBy>'
            .'<dcterms:created xsi:type="dcterms:W3CDTF">'.$now.'</dcterms:created>'
            .'<dcterms:modified xsi:type="dcterms:W3CDTF">'.$now.'</dcterms:modified>'
            .'</cp:core-properties>';
    }

    private function appProperties(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" '
            .'xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            .'<Application>academy1</Application>'
            .'</Properties>';
    }

    private function workbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="گزارش" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    private function workbookRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    /** استایل‌ها: 0 پیش‌فرض، 1 سرستون، 2 سلول جدول. */
    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Tahoma"/></font>'
            .'<font><b/><sz val="11"/><name val="Tahoma"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFEDEDED"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFBFBFBF"/></left>'
            .'<right style="thin"><color rgb="FFBFBFBF"/></right>'
            .'<top style="thin"><color rgb="FFBFBFBF"/></top>'
            .'<bottom style="thin"><color rgb="FFBFBFBF"/></bottom>'
            .'<diagonal/>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
            .'<alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1">'
            .'<alignment vertical="center" wrapText="1"/></xf>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }
}
