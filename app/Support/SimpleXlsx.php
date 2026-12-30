<?php

namespace App\Support;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * A small Excel (.xlsx) writer and reader for the order upload template (round 24).
 * No spreadsheet library is installed (the app deploys to shared hosting), and the
 * template is one simple sheet: label, value, instructions and a hidden key per row.
 *
 * Writer rows: ['cells' => [A, B, C, D], 'style' => 'title'|'section'|'field'|'required'|'note'|'header', 'list' => 'yesno'|'packages'|list<string>|null]
 * A list given as an array of options becomes a drop-down too (kept on the hidden Lists sheet).
 */
final class SimpleXlsx
{
    private const STYLES = ['default' => 0, 'title' => 1, 'section' => 2, 'field' => 3, 'input' => 4, 'note' => 5, 'header' => 6, 'required' => 7];

    /**
     * @param  list<array{cells: array<int, string|null>, style?: string, list?: string|null}>  $rows
     * @param  list<string>  $packages  Names offered in the Package drop-down (kept on a hidden sheet).
     */
    public static function write(array $rows, array $packages, string $sheetName = 'Order'): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the Excel file.');
        }

        $x = fn ($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            .'<sheetViews><sheetView workbookViewId="0" showGridLines="0"><pane ySplit="3" topLeftCell="A4" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="18"/>'
            .'<cols><col min="1" max="1" width="34" customWidth="1"/><col min="2" max="2" width="42" customWidth="1"/><col min="3" max="3" width="70" customWidth="1"/><col min="4" max="4" width="20" hidden="1" customWidth="1"/></cols>'
            .'<sheetData>';
        $validations = [];
        $merges = [];
        $columns = [array_values($packages)]; // Lists sheet: column A = packages, then one column per other list
        $listColumn = function (array $options) use (&$columns): string {
            $i = array_search(array_values($options), $columns, true);
            if ($i === false) {
                $columns[] = array_values($options);
                $i = count($columns) - 1;
            }
            $col = chr(65 + $i);

            return 'Lists!$'.$col.'$1:$'.$col.'$'.count($options);
        };
        foreach (array_values($rows) as $i => $row) {
            $r = $i + 1;
            $style = $row['style'] ?? 'default';
            if (in_array($style, ['title', 'note', 'section'], true)) {
                $merges[] = '<mergeCell ref="A'.$r.':C'.$r.'"/>'; // headings and notes span the three columns
            }
            $sheet .= '<row r="'.$r.'"'.match ($style) {
                'title' => ' ht="28" customHeight="1"', 'note' => ' ht="32" customHeight="1"', default => ''
            }.'>';
            foreach (['A', 'B', 'C', 'D'] as $c => $col) {
                $value = $row['cells'][$c] ?? null;
                $s = match (true) {
                    $col === 'A' && in_array($style, ['field', 'required'], true) => self::STYLES[$style],
                    $col === 'B' && in_array($style, ['field', 'required'], true) => self::STYLES['input'],
                    $col === 'C' && in_array($style, ['field', 'required'], true) => self::STYLES['note'],
                    in_array($style, ['title', 'section', 'note', 'header'], true) => self::STYLES[$style],
                    default => 0,
                };
                if ($value === null || $value === '') {
                    $sheet .= $s ? '<c r="'.$col.$r.'" s="'.$s.'"/>' : '';

                    continue;
                }
                $sheet .= '<c r="'.$col.$r.'" t="inlineStr" s="'.$s.'"><is><t xml:space="preserve">'.$x($value).'</t></is></c>';
            }
            $sheet .= '</row>';
            if (($row['list'] ?? null) === 'yesno') {
                $validations[] = '<dataValidation type="list" allowBlank="1" showErrorMessage="1" errorTitle="Yes or No" error="Choose Yes or No." sqref="B'.$r.'"><formula1>"Yes,No"</formula1></dataValidation>';
            } elseif (($row['list'] ?? null) === 'packages' && $packages) {
                $validations[] = '<dataValidation type="list" allowBlank="1" showErrorMessage="1" errorTitle="Package" error="Choose one of your packages, or leave it empty." sqref="B'.$r.'"><formula1>Lists!$A$1:$A$'.count($packages).'</formula1></dataValidation>';
            } elseif (is_array($row['list'] ?? null) && $row['list']) {
                $validations[] = '<dataValidation type="list" allowBlank="1" showErrorMessage="1" errorTitle="Choose from the list" error="Choose one of the options in the list." sqref="B'.$r.'"><formula1>'.$x($listColumn($row['list'])).'</formula1></dataValidation>';
            }
        }
        $sheet .= '</sheetData>';
        if ($merges) {
            $sheet .= '<mergeCells count="'.count($merges).'">'.implode('', $merges).'</mergeCells>';
        }
        if ($validations) {
            $sheet .= '<dataValidations count="'.count($validations).'">'.implode('', $validations).'</dataValidations>';
        }
        $sheet .= '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/><pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>';

        $lists = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        $height = max(array_map('count', $columns) ?: [0]);
        for ($i = 0; $i < $height; $i++) {
            $lists .= '<row r="'.($i + 1).'">';
            foreach ($columns as $c => $options) {
                if (isset($options[$i])) {
                    $lists .= '<c r="'.chr(65 + $c).($i + 1).'" t="inlineStr"><is><t xml:space="preserve">'.$x($options[$i]).'</t></is></c>';
                }
            }
            $lists .= '</row>';
        }
        $lists .= '</sheetData></worksheet>';

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.$x($sheetName).'" sheetId="1" r:id="rId1"/><sheet name="Lists" sheetId="2" state="hidden" r:id="rId2"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->addFromString('xl/worksheets/sheet2.xml', $lists);
        $zip->addFromString('xl/styles.xml', self::styles());
        $zip->close();

        $bytes = file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }

    /** Fonts, fills and borders for the template (brand pink accents, light input cells). */
    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="5"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="16"/><color rgb="FFD4418E"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="12"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><i/><sz val="10"/><color rgb="FF555555"/><name val="Calibri"/></font></fonts>'
            .'<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFD4418E"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFFF5FA"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left style="thin"><color rgb="FFE3B5CB"/></left><right style="thin"><color rgb="FFE3B5CB"/></right><top style="thin"><color rgb="FFE3B5CB"/></top><bottom style="thin"><color rgb="FFE3B5CB"/></bottom><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="8">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="49" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1" applyProtection="1"><alignment vertical="center" wrapText="1"/><protection locked="0"/></xf>'
            .'<xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyFont="1"><alignment vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"><alignment vertical="center"/></xf>'
            .'</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    /**
     * Read the first sheet: [rowNumber => ['A' => value, 'B' => value, ...]] as text.
     *
     * @return array<int, array<string, string>>
     */
    public static function read(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('This is not an Excel (.xlsx) file.');
        }
        $shared = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $doc = self::xml($xml);
            foreach ($doc->si as $si) {
                $shared[] = isset($si->t) ? (string) $si->t : implode('', array_map(fn ($r) => (string) $r->t, iterator_to_array($si->r, false)));
            }
        }
        $sheetPath = self::firstSheetPath($zip);
        $xml = $zip->getFromName($sheetPath);
        $zip->close();
        if ($xml === false) {
            throw new RuntimeException('The workbook has no sheet to read.');
        }

        $rows = [];
        foreach (self::xml($xml)->sheetData->row as $row) {
            foreach ($row->c as $cell) {
                $ref = (string) $cell['r'];
                if (! preg_match('/^([A-Z]+)(\d+)$/', $ref, $m)) {
                    continue;
                }
                $type = (string) $cell['t'];
                $value = match ($type) {
                    's' => $shared[(int) $cell->v] ?? '',
                    'inlineStr' => isset($cell->is->t) ? (string) $cell->is->t : implode('', array_map(fn ($r) => (string) $r->t, iterator_to_array($cell->is->r, false))),
                    'b' => ((string) $cell->v) === '1' ? 'TRUE' : 'FALSE',
                    default => self::number((string) $cell->v),
                };
                $rows[(int) $m[2]][$m[1]] = trim($value);
            }
        }

        return $rows;
    }

    private static function firstSheetPath(ZipArchive $zip): string
    {
        $workbook = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($workbook === false || $rels === false) {
            return 'xl/worksheets/sheet1.xml';
        }
        $wb = self::xml($workbook);
        $first = $wb->sheets->sheet[0] ?? null;
        $rid = $first ? (string) $first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] : '';
        foreach (self::xml($rels)->Relationship as $rel) {
            if ((string) $rel['Id'] === $rid) {
                $target = ltrim((string) $rel['Target'], '/');

                return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /** Whole numbers come back without ".0" or exponent (phone numbers typed as numbers). */
    private static function number(string $v): string
    {
        if ($v !== '' && is_numeric($v) && (float) $v == floor((float) $v) && abs((float) $v) < 1e15) {
            return number_format((float) $v, 0, '', '');
        }

        return $v;
    }

    private static function xml(string $xml): SimpleXMLElement
    {
        $doc = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if ($doc === false) {
            throw new RuntimeException('The Excel file could not be read.');
        }

        return $doc;
    }
}
