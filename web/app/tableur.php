<?php
declare(strict_types=1);
/* Lecture CSV / XLSX et écriture CSV / XLSX, sans dépendance (extension zip). */

const JARD_LIGNES_MAX = 20000;

/** Lit un fichier en lignes de cellules texte. $nom sert à reconnaître le format. */
function lire_tableur(string $chemin, string $nom): array
{
    if (preg_match('/\.(xlsx|xlsm)$/i', $nom)) return lire_xlsx($chemin);
    $t = (string)file_get_contents($chemin, false, null, 0, 8_000_000);
    if (str_starts_with($t, "\xEF\xBB\xBF")) $t = substr($t, 3);
    if (!mb_check_encoding($t, 'UTF-8')) $t = mb_convert_encoding($t, 'UTF-8', 'Windows-1252');
    $premiere = strtok($t, "\n") ?: '';
    $sep = substr_count($premiere, ';') >= substr_count($premiere, ',') ? (substr_count($premiere, "\t") > substr_count($premiere, ';') ? "\t" : ';') : ',';
    $f = fopen('php://temp', 'r+'); fwrite($f, $t); rewind($f);
    $out = [];
    while (count($out) < JARD_LIGNES_MAX && ($l = fgetcsv($f, null, $sep, '"', '')) !== false) $out[] = array_map(fn($x) => trim((string)$x), $l);
    fclose($f);
    return $out;
}

function xml_sur(string $s): SimpleXMLElement
{
    if (str_contains($s, '<!DOCTYPE')) throw new Refus('fichier_illisible');   // jamais d'entités externes
    $x = @simplexml_load_string($s, SimpleXMLElement::class, LIBXML_NONET);
    if ($x === false) throw new Refus('fichier_illisible');
    return $x;
}
function entree_zip(ZipArchive $z, string $nom): ?string
{
    $s = $z->statName($nom);
    if ($s === false) return null;
    if ($s['size'] > 40_000_000) throw new Refus('fichier_illisible');
    return (string)$z->getFromName($nom);
}
function lire_xlsx(string $chemin): array
{
    $z = new ZipArchive();
    if ($z->open($chemin) !== true) throw new Refus('fichier_illisible');
    $partages = [];
    if (($s = entree_zip($z, 'xl/sharedStrings.xml')) !== null) {
        foreach (xml_sur($s)->si as $si) {
            $t = isset($si->t) ? (string)$si->t : '';
            foreach ($si->r as $r) $t .= (string)$r->t;
            $partages[] = $t;
        }
    }
    $feuille = entree_zip($z, 'xl/worksheets/sheet1.xml');
    $z->close();
    if ($feuille === null) throw new Refus('fichier_illisible');
    $out = [];
    foreach (xml_sur($feuille)->sheetData->row as $row) {
        $l = [];
        foreach ($row->c as $c) {
            preg_match('/^[A-Z]+/', (string)$c['r'], $m);
            $col = 0; foreach (str_split($m[0] ?? '') as $ch) $col = $col * 26 + ord($ch) - 64;
            $col = $col ? $col - 1 : count($l);
            if ($col > 200) continue;
            $type = (string)$c['t'];
            $v = $type === 's' ? ($partages[(int)$c->v] ?? '') : ($type === 'inlineStr' ? (string)$c->is->t : (string)$c->v);
            while (count($l) < $col) $l[] = '';
            $l[$col] = trim($v);
        }
        $out[] = $l;
        if (count($out) >= JARD_LIGNES_MAX) break;
    }
    return $out;
}

/** Neutralise les formules (les nombres restent des nombres). */
function cellule_sure(mixed $v): string
{
    $s = (string)($v ?? '');
    return $s !== '' && !is_numeric($s) && str_contains("=+-@\t\r", $s[0]) ? "'" . $s : $s;
}
function ecrire_csv(array $lignes): string
{
    $f = fopen('php://temp', 'r+'); fwrite($f, "\xEF\xBB\xBF");
    foreach ($lignes as $l) fputcsv($f, array_map('cellule_sure', $l), ';', '"', '');
    rewind($f); return (string)stream_get_contents($f);
}
/** $feuilles : [nom => ['lignes' => [...], 'styles' => [indexLigne => 2 (vert) | 3 (orange)]]] */
function ecrire_xlsx(array $feuilles): string
{
    $x = fn(string $s) => htmlspecialchars((string)preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $col = function (int $i) { $s = ''; for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s; return $s; };
    $tmp = tempnam(sys_get_temp_dir(), 'jx');
    $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE);
    $types = $wb = $rels = ''; $n = 0;
    foreach ($feuilles as $nom => $f) {
        $n++; $sd = '';
        foreach ($f['lignes'] as $i => $l) {
            $st = $i === 0 ? 1 : ($f['styles'][$i] ?? 0); $cells = '';
            foreach (array_values($l) as $k => $v) {
                $ref = $col($k) . ($i + 1);
                $cells .= (is_int($v) || is_float($v)) ? "<c r=\"$ref\" s=\"$st\"><v>$v</v></c>" : "<c r=\"$ref\" s=\"$st\" t=\"inlineStr\"><is><t xml:space=\"preserve\">" . $x((string)$v) . '</t></is></c>';
            }
            $sd .= '<row r="' . ($i + 1) . "\">$cells</row>";
        }
        $z->addFromString("xl/worksheets/sheet$n.xml", '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetFormatPr defaultRowHeight="15" defaultColWidth="18"/><sheetData>' . $sd . '</sheetData></worksheet>');
        $types .= "<Override PartName=\"/xl/worksheets/sheet$n.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
        $wb .= '<sheet name="' . $x(mb_substr((string)preg_replace('#[\\\\/?*\[\]:]#u', ' ', (string)$nom), 0, 31)) . "\" sheetId=\"$n\" r:id=\"rId$n\"/>";
        $rels .= "<Relationship Id=\"rId$n\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet$n.xml\"/>";
    }
    $z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $types . '</Types>');
    $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $wb . '</sheets></workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '<Relationship Id="rIdS" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $fill = fn(string $c) => "<fill><patternFill patternType=\"solid\"><fgColor rgb=\"FF$c\"/></patternFill></fill>";
    $z->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="5"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>' . $fill('E5E7EB') . $fill('C8E6C9') . $fill('FFD8A8') . '</fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="4"><xf/><xf fontId="1" fillId="2" applyFont="1" applyFill="1"/><xf fillId="3" applyFill="1"/><xf fillId="4" applyFill="1"/></cellXfs></styleSheet>');
    $z->close();
    $data = (string)file_get_contents($tmp); unlink($tmp);
    return $data;
}
function telecharger(string $nom, string $contenu): never
{
    $types = ['csv' => 'text/csv; charset=utf-8', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'json' => 'application/json; charset=utf-8'];
    header('Content-Type: ' . ($types[pathinfo($nom, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $nom) . '"');
    echo $contenu; exit;
}
