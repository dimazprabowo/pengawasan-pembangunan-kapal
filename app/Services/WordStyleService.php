<?php

namespace App\Services;

use App\Enums\LaporanExternalKategori;
use App\Models\LaporanExternal;
use Illuminate\Support\Collection;
use PhpOffice\PhpWord\Element\AbstractElement;
use PhpOffice\PhpWord\Element\Chart;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\SimpleType\JcTable;
use PhpOffice\PhpWord\SimpleType\TblWidth;
use PhpOffice\PhpWord\Style;
use PhpOffice\PhpWord\Style\Font;
use PhpOffice\PhpWord\Style\Paragraph;
use PhpOffice\PhpWord\TemplateProcessor;

final class WordStyleService
{
    public static function hideCoverHeaderFooter(string $path): void
    {
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Dokumen Word tidak dapat dibuka.');
        }
        try {
            $document = new \DOMDocument;
            if (! $document->loadXML((string) $zip->getFromName('word/document.xml'), LIBXML_NONET)) {
                throw new \RuntimeException('Struktur dokumen Word tidak valid.');
            }
            $xpath = new \DOMXPath($document);
            $namespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
            $xpath->registerNamespace('w', $namespace);
            $section = $xpath->query('//w:sectPr')->item(0);
            if (! $section instanceof \DOMElement) {
                throw new \RuntimeException('Pengaturan halaman Word tidak ditemukan.');
            }
            foreach (iterator_to_array($xpath->query('w:headerReference[@w:type="first"] | w:footerReference[@w:type="first"] | w:titlePg', $section)) as $node) {
                $section->removeChild($node);
            }
            $section->insertBefore($document->createElementNS($namespace, 'w:titlePg'), $xpath->query('w:textDirection | w:bidi | w:rtlGutter | w:docGrid | w:printerSettings | w:sectPrChange', $section)->item(0));
            $zip->addFromString('word/document.xml', $document->saveXML());
        } finally {
            $zip->close();
        }
    }

    public static function prepare(PhpWord|AbstractElement $document): void
    {
        if ($document instanceof PhpWord) {
            foreach (Style::getStyles() as $style) {
                self::prepareParagraph($style instanceof Font ? $style->getParagraph() : $style);
            }
            foreach ($document->getSections() as $section) {
                self::prepareElement($section);
            }
        } else {
            self::prepareElement($document);
        }
    }

    public static function setComplexBlock(TemplateProcessor $processor, string $placeholder, AbstractElement $block): void
    {
        self::prepare($block);
        $processor->setComplexBlock($placeholder, $block);
    }

    /**
     * Suntik part chart (word/charts/chartN.xml + relationship + content type)
     * ke docx hasil TemplateProcessor. Element Chart yang disisipkan via
     * setComplexBlock tidak melewati writer section sehingga relasi chart
     * tidak ditulis: document.xml berisi `r:id="rId"` dan `wp:docPr id=""`
     * tanpa part — Word menolak membuka file.
     *
     * Method ini mengisi ref kosong itu secara berurutan mengikuti urutan
     * chart di dokumen; panggil SETELAH saveAs dan setelah post-process
     * document.xml lain (header/footer, normalizePageBreaks).
     *
     * @param  Chart[]  $charts  urutan sama dengan kemunculan di dokumen
     */
    public static function injectChartParts(string $docxPath, array $charts): void
    {
        if ($charts === []) {
            return;
        }

        $zip = new \ZipArchive;
        if ($zip->open($docxPath) !== true) {
            throw new \RuntimeException('Dokumen Word tidak dapat dibuka untuk injeksi chart.');
        }

        try {
            $document = (string) $zip->getFromName('word/document.xml');
            $rels = (string) $zip->getFromName('word/_rels/document.xml.rels');
            $contentTypes = (string) $zip->getFromName('[Content_Types].xml');

            preg_match_all('/Id="rId(\d+)"/', $rels, $matches);
            $nextId = $matches[1] === [] ? 1 : max(array_map('intval', $matches[1])) + 1;

            foreach (array_values($charts) as $chart) {
                $partWriter = new \PhpOffice\PhpWord\Writer\Word2007\Part\Chart;
                $partWriter->setElement($chart);
                $chart->setRelationId($nextId);

                $zip->addFromString("word/charts/chart{$nextId}.xml", self::tidyChartXml($partWriter->write(), $chart));
                $rels = str_replace(
                    '</Relationships>',
                    '<Relationship Id="rId'.$nextId.'"'
                        .' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/chart"'
                        .' Target="charts/chart'.$nextId.'.xml"/></Relationships>',
                    $rels
                );
                $contentTypes = str_replace(
                    '</Types>',
                    '<Override PartName="/word/charts/chart'.$nextId.'.xml"'
                        .' ContentType="application/vnd.openxmlformats-officedocument.drawingml.chart+xml"/></Types>',
                    $contentTypes
                );

                $document = preg_replace('/r:id="rId"/', 'r:id="rId'.$nextId.'"', $document, 1);
                $document = preg_replace('/wp:docPr id=""/', 'wp:docPr id="'.$nextId.'"', $document, 1);
                $nextId++;
            }

            $zip->addFromString('word/document.xml', $document);
            $zip->addFromString('word/_rels/document.xml.rels', $rels);
            $zip->addFromString('[Content_Types].xml', $contentTypes);
        } finally {
            $zip->close();
        }
    }

    /**
     * Rapikan XML chart hasil Writer\Word2007\Part\Chart:
     * - `c:overlap` hanya valid di bar/column chart — buang di tipe lain
     *   (writer menuliskannya ke semua tipe non-clustered).
     * - Untuk chart ber-series (line/area/radar/scatter), style `colors`
     *   dibaca sebagai warna PER-SERIES: writer memetakannya sebagai fill
     *   per-titik (`c:dPt` bergantian antar-warna) yang membuat garis
     *   berpelangi — pindahkan ke `c:ser/c:spPr/a:ln` sebagai warna garis.
     */
    private static function tidyChartXml(string $xml, Chart $chart): string
    {
        static $barTypes = ['bar', 'stacked_bar', 'percent_stacked_bar', 'column', 'stacked_column', 'percent_stacked_column'];
        static $seriesTypes = ['line', 'area', 'radar', 'scatter'];

        $type = $chart->getType();
        if (! in_array($type, $barTypes, true)) {
            $xml = (string) preg_replace('/<c:overlap val="100"\/>/', '', $xml);
        }

        // Titik bernilai kosong (null -> <c:v/>) di literal nilai dibaca Word
        // sebagai 0, bukan gap — buang seluruh <c:pt>-nya. idx per-pt menjaga
        // kesejajaran dengan kategori; ptCount dikoreksi ulang. Hanya seri
        // nilai (val/yVal numLit): kategori (cat/xVal strLit) tidak disentuh.
        $xml = (string) preg_replace_callback(
            '/<c:(val|yVal)><c:numLit>.*?<\/c:numLit><\/c:\1>/s',
            function ($m) {
                $block = (string) preg_replace(
                    '/<c:pt idx="\d+"><c:v\s*\/><\/c:pt>|<c:pt idx="\d+"><c:v><\/c:v><\/c:pt>/',
                    '',
                    $m[0]
                );
                $count = substr_count($block, '<c:pt idx=');

                return (string) preg_replace(
                    '/<c:ptCount val="\d+"\/>/',
                    '<c:ptCount val="'.$count.'"/>',
                    $block,
                    1
                );
            },
            $xml
        );

        // Cadangan untuk nilai kosong di numRef/kelak — eksplisit gap.
        $xml = str_replace('</c:plotArea>', '</c:plotArea><c:dispBlanksAs val="gap"/>', $xml);

        // Legend tanpa c:overlay diperlakukan Word sebagai overlay (melayang di
        // atas label axis) — pasang eksplisit overlay=0 agar legend bawah
        // menempati area sendiri di bawah label kategori.
        $xml = (string) preg_replace(
            '/<c:legend>(<c:legendPos val="[a-z]+"\/>)/',
            '<c:legend>$1<c:overlay val="0"/>',
            $xml
        );

        $colors = $chart->getStyle()->getColors();
        if (! in_array($type, $seriesTypes, true) || $colors === []) {
            return $xml;
        }

        $xml = (string) preg_replace('/<c:dPt>.*?<\/c:dPt>/s', '', $xml);

        $index = 0;

        return (string) preg_replace_callback(
            '/<c:ser>(<c:idx val="\d+"\/><c:order val="\d+"\/>(?:<c:tx>.*?<\/c:tx>)?)/s',
            function ($m) use ($colors, &$index) {
                $color = $colors[$index++ % count($colors)];

                return '<c:ser>'.$m[1]
                    .'<c:spPr><a:ln w="28575"><a:solidFill><a:srgbClr val="'.$color.'"/></a:solidFill></a:ln></c:spPr>';
            },
            $xml
        );
    }

    /**
     * Tabel label | : | nilai (pola blok info laporan — tanpa header).
     * Dipakai bersama laporan mingguan & bulanan.
     *
     * @param  array<string, string>  $rows
     */
    public static function labelValueTable(array $rows): Table
    {
        $t = new Table([
            'borderSize' => 4,
            'borderColor' => '8EAADB',
            'cellMarginLeft' => 80,
            'cellMarginRight' => 80,
            'cellMarginTop' => 40,
            'cellMarginBottom' => 40,
            'alignment' => JcTable::CENTER,
            'layout' => 'fixed',
            'unit' => TblWidth::TWIP,
            'width' => 9026,
        ]);
        foreach ($rows as $label => $value) {
            $t->addRow();
            $t->addCell(3200, ['bgColor' => 'D9E2F3', 'valign' => 'center'])
                ->addText($label, ['bold' => true, 'size' => 9, 'color' => '1F3864']);
            $t->addCell(300, ['valign' => 'center'])->addText(':', ['size' => 9], ['alignment' => Jc::CENTER]);
            $t->addCell(5526, ['valign' => 'center'])->addText($value !== '' ? $value : '-', ['size' => 9]);
        }

        return $t;
    }

    public static function attachmentList(TemplateProcessor $processor, string $macro, array $headers, array $rows, string $empty): void
    {
        if (! $rows) {
            $processor->setValue($macro, $empty);

            return;
        }
        $widths = [3600, 5426];
        $table = new Table([
            'borderSize' => 4, 'borderColor' => '8EAADB', 'cellMargin' => 80,
            'alignment' => JcTable::CENTER, 'width' => 9026, 'unit' => TblWidth::TWIP, 'layout' => 'fixed',
        ]);
        $table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
        foreach ($headers as $index => $header) {
            $table->addCell($widths[$index], ['bgColor' => '1F3864'])->addText($header, ['bold' => true, 'color' => 'FFFFFF', 'size' => 9]);
        }
        foreach ($rows as $index => $row) {
            $table->addRow(null, ['cantSplit' => true]);
            foreach ($row as $column => $value) {
                $table->addCell($widths[$column], $index % 2 ? ['bgColor' => 'F2F5FB'] : [])->addText((string) $value, ['size' => 9]);
            }
        }
        self::setComplexBlock($processor, $macro, $table);
    }

    /**
     * Tabel dokumen pendukung (laporan_external) digrouping per kategori:
     * baris judul kategori span 3 kolom, item bernomor {grup}.{urut}.
     * Dipakai bersama laporan harian, mingguan, dan bulanan.
     *
     * @param  Collection<int, LaporanExternal>  $externals
     */
    public static function externalList(TemplateProcessor $processor, string $macro, Collection $externals, string $empty): void
    {
        $externals = LaporanExternal::sortedByKategori($externals);
        if ($externals->isEmpty()) {
            $processor->setValue($macro, $empty);

            return;
        }
        $widths = [800, 3600, 4626];
        $table = new Table([
            'borderSize' => 4, 'borderColor' => '8EAADB', 'cellMargin' => 80,
            'alignment' => JcTable::CENTER, 'width' => 9026, 'unit' => TblWidth::TWIP, 'layout' => 'fixed',
        ]);
        $table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
        foreach (['No', 'Judul', 'Deskripsi'] as $index => $header) {
            $table->addCell($widths[$index], ['bgColor' => '1F3864'])->addText($header, ['bold' => true, 'color' => 'FFFFFF', 'size' => 9]);
        }
        $groups = $externals->groupBy(fn ($e) => $e->kategori?->value ?? LaporanExternalKategori::Lainnya->value);
        $groupNo = 0;
        foreach (LaporanExternalKategori::cases() as $kategori) {
            $items = $groups->get($kategori->value, collect());
            if ($items->isEmpty()) {
                continue;
            }
            $groupNo++;
            $table->addRow(null, ['cantSplit' => true]);
            $table->addCell(9026, ['bgColor' => 'D9E2F3', 'valign' => 'center', 'gridSpan' => 3])
                ->addText($groupNo.'. '.strtoupper($kategori->label()), ['bold' => true, 'size' => 8, 'color' => '1F3864']);
            $subNo = 0;
            foreach ($items as $e) {
                $subNo++;
                $table->addRow(null, ['cantSplit' => true]);
                $table->addCell($widths[0], ['valign' => 'center'])->addText("{$groupNo}.{$subNo}", ['size' => 9], ['alignment' => Jc::CENTER]);
                $table->addCell($widths[1], ['valign' => 'center'])->addText($e->judul ?: '-', ['size' => 9]);
                $cell = $table->addCell($widths[2], ['valign' => 'center']);
                foreach (preg_split('/\R/', $e->deskripsi ?: '-') as $line) {
                    $cell->addText($line, ['size' => 9]);
                }
                if ($e->isSertifikat()) {
                    $cell->addText($e->sertifikatMeta(), ['size' => 8, 'italic' => true, 'color' => '595959']);
                }
            }
        }
        self::setComplexBlock($processor, $macro, $table);
    }

    private static function prepareElement(AbstractElement $element): void
    {
        if (method_exists($element, 'getParagraphStyle')) {
            self::prepareParagraph($element->getParagraphStyle());
        }
        if (method_exists($element, 'getTextObject')) {
            self::prepareElement($element->getTextObject());
        }
        foreach (['getElements', 'getRows', 'getCells', 'getHeaders', 'getFooters'] as $getter) {
            if (method_exists($element, $getter)) {
                foreach ($element->{$getter}() as $child) {
                    self::prepareElement($child);
                }
            }
        }
    }

    private static function prepareParagraph(mixed $style): void
    {
        if ($style instanceof Paragraph && $style->getNumStyle() === null) {
            $style->setNumStyle('');
        }
    }
}
