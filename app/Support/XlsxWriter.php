<?php

namespace App\Support;

use ZipArchive;

// Small .xlsx (Excel) writer: one sheet per table, first row bold headers. Needs only PHP's zip extension.
// Every text is written as text (never a formula), numbers as numbers.
class XlsxWriter
{
    private array $sheets = [];

    // $rows: list of lists of cell values; first row is the header
    public function sheet(string $name, array $rows): static
    {
        $name = trim(preg_replace('#[\\\\/?*:\[\]]#', ' ', $name)) ?: 'Sheet';
        $name = mb_substr($name, 0, 31);
        $base = $name;
        for ($i = 2; in_array($name, array_column($this->sheets, 'name'), true); $i++) {
            $name = mb_substr($base, 0, 28).' '.$i;
        }
        $this->sheets[] = ['name' => $name, 'rows' => $rows];
        return $this;
    }

    // Writes the workbook to a temporary file and gives its path
    public function save(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Could not create the Excel file.');
        }
        if (!$this->sheets) {
            $this->sheet('Sheet1', [[]]);
        }
        $n = count($this->sheets);

        $types = '';
        $rels = '';
        $list = '';
        foreach ($this->sheets as $i => $s) {
            $k = $i + 1;
            $types .= '<Override PartName="/xl/worksheets/sheet'.$k.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $rels .= '<Relationship Id="rId'.$k.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$k.'.xml"/>';
            $list .= '<sheet name="'.$this->x($s['name']).'" sheetId="'.$k.'" r:id="rId'.$k.'"/>';
            $zip->addFromString('xl/worksheets/sheet'.$k.'.xml', $this->sheetXml($s['rows']));
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$types.'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$list.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels
            .'<Relationship Id="rId'.($n + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        // style 0 = normal, style 1 = bold header with light fill
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE9EFFF"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>'
            .'</styleSheet>');
        $zip->close();
        return $path;
    }

    private function sheetXml(array $rows): string
    {
        $widths = [];
        $data = '';
        foreach (array_values($rows) as $r => $row) {
            $data .= '<row r="'.($r + 1).'">';
            foreach (array_values($row) as $c => $v) {
                $ref = $this->col($c).($r + 1);
                $style = $r === 0 ? ' s="1"' : '';
                $text = is_bool($v) ? ($v ? 'Yes' : 'No') : (is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string) $v);
                $widths[$c] = max($widths[$c] ?? 8, min(60, mb_strlen($text) + 2));
                if ($r > 0 && (is_int($v) || is_float($v)) && is_finite((float) $v)) {
                    $data .= '<c r="'.$ref.'"'.$style.'><v>'.$v.'</v></c>';
                } elseif ($text !== '') {
                    $data .= '<c r="'.$ref.'"'.$style.' t="inlineStr"><is><t xml:space="preserve">'.$this->x($text).'</t></is></c>';
                }
            }
            $data .= '</row>';
        }
        $cols = '';
        foreach ($widths as $c => $w) {
            $cols .= '<col min="'.($c + 1).'" max="'.($c + 1).'" width="'.$w.'" customWidth="1"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .($cols ? '<cols>'.$cols.'</cols>' : '')
            .'<sheetData>'.$data.'</sheetData></worksheet>';
    }

    private function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }
        return $s;
    }

    // XML text; characters XML does not allow are dropped
    private function x(string $s): string
    {
        $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s) ?? '';
        return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
