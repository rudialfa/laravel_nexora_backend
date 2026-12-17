<?php

namespace App\Support;

use RuntimeException;
use XMLReader;
use ZipArchive;

/** Pembaca .xlsx sederhana (tanpa paket tambahan): nilai sel saja, per lembar. */
class XlsxReader
{
    /**
     * @return \Generator<int, array{0: string, 1: int, 2: array<int, string>}>  [nama lembar, nomor baris, [indeks kolom => nilai]]
     */
    public static function rows(string $path): \Generator
    {
        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            throw new RuntimeException('File Excel tidak bisa dibuka.');
        }

        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $total += (int) ($zip->statIndex($i)['size'] ?? 0);
        }
        if ($total > 120 * 1024 * 1024) {
            $zip->close();
            throw new RuntimeException('File Excel terlalu besar.');
        }

        $strings = self::sharedStrings($zip);
        $sheets = self::sheetList($zip);

        foreach ($sheets as $nama => $entry) {
            $xml = $zip->getFromName($entry);
            if ($xml === false) {
                continue;
            }

            $r = new XMLReader();
            $r->XML($xml, null, LIBXML_NONET | LIBXML_NOCDATA);
            $barisNo = 0;

            while ($r->read()) {
                if ($r->nodeType !== XMLReader::ELEMENT || $r->name !== 'row') {
                    continue;
                }

                $barisNo = (int) ($r->getAttribute('r') ?: $barisNo + 1);
                $sel = [];
                $dalam = $r->expand();

                foreach ($dalam->childNodes as $c) {
                    if ($c->nodeName !== 'c') {
                        continue;
                    }
                    $ref = $c->getAttribute('r');
                    $tipe = $c->getAttribute('t');
                    $nilai = '';

                    foreach ($c->childNodes as $anak) {
                        if ($anak->nodeName === 'v') {
                            $nilai = $anak->textContent;
                        } elseif ($anak->nodeName === 'is') {
                            $nilai = $anak->textContent;
                        }
                    }

                    if ($tipe === 's') {
                        $nilai = $strings[(int) $nilai] ?? '';
                    }

                    $sel[self::kolom($ref)] = trim((string) $nilai);
                }

                yield [(string) $nama, $barisNo, $sel];
            }

            $r->close();
        }

        $zip->close();
    }

    /** "AB12" -> 27 (indeks mulai 0). */
    private static function kolom(string $ref): int
    {
        preg_match('/^([A-Z]+)/', strtoupper($ref), $m);
        $n = 0;
        foreach (str_split($m[1] ?? 'A') as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }

    /** @return array<int, string> */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $hasil = [];
        $r = new XMLReader();
        $r->XML($xml, null, LIBXML_NONET);
        while ($r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT && $r->name === 'si') {
                $hasil[] = $r->expand()->textContent;
            }
        }
        $r->close();

        return $hasil;
    }

    /** @return array<string, string> nama lembar => path di dalam zip */
    private static function sheetList(ZipArchive $zip): array
    {
        $wb = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wb === false || $rels === false) {
            throw new RuntimeException('Struktur file Excel tidak dikenali.');
        }

        $peta = [];
        $d = new \DOMDocument();
        $d->loadXML($rels, LIBXML_NONET);
        foreach ($d->getElementsByTagName('Relationship') as $rel) {
            $target = ltrim($rel->getAttribute('Target'), '/');
            $peta[$rel->getAttribute('Id')] = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
        }

        $hasil = [];
        $d = new \DOMDocument();
        $d->loadXML($wb, LIBXML_NONET);
        foreach ($d->getElementsByTagName('sheet') as $s) {
            $rid = $s->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
            if (isset($peta[$rid])) {
                $hasil[$s->getAttribute('name')] = $peta[$rid];
            }
        }

        return $hasil;
    }
}
