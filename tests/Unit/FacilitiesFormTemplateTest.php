<?php

namespace Tests\Unit;

use DOMDocument;
use DOMXPath;
use Tests\TestCase;
use ZipArchive;

class FacilitiesFormTemplateTest extends TestCase
{
    public function test_venue_checkboxes_are_inline_with_their_labels_in_a_fixed_grid(): void
    {
        $templatePath = base_path('app/templates/FACILITIES-AND-UTILIZATION-FORM-TEMPLATE.docx');
        $archive = new ZipArchive();
        $this->assertSame(true, $archive->open($templatePath));
        $xml = $archive->getFromName('word/document.xml');
        $archive->close();
        $this->assertNotFalse($xml);

        $document = new DOMDocument();
        $this->assertTrue($document->loadXML($xml, LIBXML_NONET));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $venueTable = null;
        foreach ($xpath->query('//w:tbl') as $table) {
            $headingCell = $xpath->query('./w:tr[1]/w:tc[1]', $table)->item(0);
            if (str_contains($this->nodeText($xpath, $headingCell), 'VENUES TO BE UTILIZED')) {
                $venueTable = $table;
                break;
            }
        }
        $this->assertNotNull($venueTable);
        $venueRow = $xpath->query('./w:tr[2]', $venueTable)->item(0);
        $this->assertSame(0, $xpath->query('./w:trPr/w:trHeight', $venueRow)->length);

        $grid = $xpath->query('./w:tc[1]/w:tbl', $venueRow)->item(0);
        $this->assertNotNull($grid);
        $this->assertSame(0, $xpath->query('./w:tblPr/w:tblpPr', $grid)->length);
        $this->assertSame(4, $xpath->query('./w:tr', $grid)->length);

        $venues = [
            [['busalian_hall', 'BUSALIAN HALL'], ['ict_avr', 'ICT AVR'], ['grandstand', 'GRANDSTAND']],
            [['paghiusa_hall', 'PAGHI-USA HALL'], ['cea_avr', 'CEA AVR'], ['covered_gym', 'COVERED GYM']],
            [['ehub', 'E-HUB'], ['cba_avr', 'CBA AVR'], ['track_oval', 'TRACK OVAL']],
            [['balay_ni_juan', 'BALAY NI JUAN'], ['new_avr', 'NEW AVR'], ['others', 'OTHERS']],
        ];
        foreach ($venues as $rowIndex => $row) {
            $cells = $xpath->query('./w:tr[' . ($rowIndex + 1) . ']/w:tc', $grid);
            $this->assertSame(3, $cells->length);
            foreach ($row as $cellIndex => [$placeholder, $label]) {
                $cellText = $this->nodeText($xpath, $cells->item($cellIndex));
                $this->assertStringContainsString('[${' . $placeholder . '}]', $cellText);
                $this->assertStringContainsString($label, $cellText);
            }
        }
    }

    private function nodeText(DOMXPath $xpath, ?\DOMNode $node): string
    {
        if (! $node) {
            return '';
        }

        return implode('', array_map(
            fn ($text) => $text->nodeValue,
            iterator_to_array($xpath->query('.//w:t', $node))
        ));
    }
}
