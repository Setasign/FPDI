<?php

namespace setasign\Fpdi\functional;

use PHPUnit\Framework\TestCase;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\CrossReference\CrossReferenceException;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfParser\Type\PdfNull;
use setasign\Fpdi\PdfParser\Type\PdfType;
use setasign\Fpdi\PdfReader\PageBoundaries;
use setasign\Fpdi\PdfReader\PdfReader;

class FpdiTest extends TestCase
{
    public function testReturnValueOfUseTemplate()
    {
        $pdf = new Fpdi('P', 'pt');
        $pdf->setSourceFile(__DIR__ . '/../_files/pdfs/Noisy-Tube.pdf');
        $pageId = $pdf->importPage(1);

        $pdf->AddPage();
        $size = $pdf->useTemplate($pageId, 10, 10, 100);
        $this->assertEquals([
            'width' => 100,
            'height' => 141.42851383223916,
            0 => 100,
            1 => 141.42851383223916,
            'orientation' => 'P'
        ], $size);
    }

    private function importSingleStream($data, $entries, $contents = '4 0 R', array $extraObjects = [])
    {
        $objects = array_merge([
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] /Resources <<>> /Contents ' . $contents . ' >>',
            '<< /Length ' . strlen($data) . ' ' . $entries . " >>\nstream\n$data\nendstream"
        ], $extraObjects);
        $source = "%PDF-1.4\n";
        $size = count($objects) + 1;
        $xref = "xref\n0 $size\n0000000000 65535 f \n";
        foreach ($objects as $index => $object) {
            $xref .= sprintf("%010d 00000 n \n", strlen($source));
            $source .= ($index + 1) . " 0 obj\n$object\nendobj\n";
        }
        $source .= $xref . "trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n" . strlen($source) . "\n%%EOF\n";

        $pdf = new Fpdi();
        $pdf->setSourceFile(StreamReader::createByString($source));
        $pdf->AddPage();
        $pdf->useTemplate($pdf->importPage(1));

        $parser = new PdfParser(StreamReader::createByString($pdf->Output('S')));
        $page = (new PdfReader($parser))->getPage(1);
        $resources = PdfType::resolve($page->getAttribute('Resources'), $parser);
        $form = PdfType::resolve($resources->value['XObject']->value['TPL0'], $parser);
        $this->assertSame($data, $form->getStream());

        return [$form->value->value, $parser];
    }

    public function testImportPageWithDecodeParms()
    {
        $content = "10 10 m 100 100 l S\n";
        [$entries] = $this->importSingleStream(
            gzcompress("\x02" . $content),
            '/Filter /FlateDecode /DecodeParms << /Predictor 12 /Columns ' . strlen($content) . ' >>'
        );

        $this->assertSame('FlateDecode', $entries['Filter']->value);
        $this->assertArrayHasKey('DecodeParms', $entries);
        $this->assertSame(12, $entries['DecodeParms']->value['Predictor']->value);
        $this->assertSame(strlen($content), $entries['DecodeParms']->value['Columns']->value);
    }

    public function testImportPageWithDecodeParmsForMultipleFilters()
    {
        $content = "10 10 m 100 100 l S\n";
        [$entries, $parser] = $this->importSingleStream(
            bin2hex(gzcompress("\x02" . $content)) . '>',
            '/Filter [/ASCIIHexDecode /FlateDecode] /DecodeParms [null 5 0 R]',
            '[4 0 R]',
            ['<< /Predictor 12 /Columns ' . strlen($content) . ' >>']
        );

        $this->assertSame('ASCIIHexDecode', $entries['Filter']->value[0]->value);
        $this->assertSame('FlateDecode', $entries['Filter']->value[1]->value);
        $this->assertArrayHasKey('DecodeParms', $entries);
        $this->assertInstanceOf(PdfNull::class, $entries['DecodeParms']->value[0]);
        $params = PdfType::resolve($entries['DecodeParms']->value[1], $parser);
        $this->assertSame(12, $params->value['Predictor']->value);
        $this->assertSame(strlen($content), $params->value['Columns']->value);
    }

    public function testImportPageWithoutDecodeParms()
    {
        [$entries] = $this->importSingleStream(gzcompress("10 10 m 100 100 l S\n"), '/Filter /FlateDecode');

        $this->assertSame('FlateDecode', $entries['Filter']->value);
        $this->assertArrayNotHasKey('DecodeParms', $entries);
    }

    public function testImportedPageInTemplate()
    {
        $pdf = new Fpdi('P', 'pt');
        $pdf->setSourceFile(__DIR__ . '/../_files/pdfs/Noisy-Tube.pdf');
        $pageId = $pdf->importPage(1);

        $tplId = $pdf->beginTemplate(100, 200);
        $pdf->useTemplate($pageId, 0, 0, 100, 200);
        $pdf->endTemplate();

        $pdf->AddPage();
        $pdf->useTemplate($tplId);
        $size = $pdf->useTemplate($tplId, 20, 20);
        $this->assertEquals([
            'width' => 100,
            'height' => 200,
            0 => 100,
            1 => 200,
            'orientation' => 'P'
        ], $size);

        $pdfString = $pdf->Output('S');
//        file_put_contents('out.pdf', $pdfString);

        $parser = new PdfParser(StreamReader::createByString($pdfString));
        $pageObject = $parser->getIndirectObject(3);
        $pageContentObject = PdfType::resolve($pageObject->value->value['Contents'], $parser);
        $expectedStream = "2 J\n"
            . "0.57 w\n"
            . "q 0 J 1 w 0 j 0 G 0 g 1.0000 0 0 1.0000 0.0000 641.8900 cm /TPL1 Do Q\n"
            . "q 0 J 1 w 0 j 0 G 0 g 1.0000 0 0 1.0000 20.0000 621.8900 cm /TPL1 Do Q\n";
        $this->assertEquals($expectedStream, $pageContentObject->getUnfilteredStream());

        $pageResources = PdfType::resolve($pageObject->value->value['Resources'], $parser);
        $tplBObject = PdfType::resolve($pageResources->value['XObject']->value['TPL1'], $parser);

        $expectedStream = "2 J\n"
            . "0.57 w\n"
            . "q 0 J 1 w 0 j 0 G 0 g 0.1680 0 0 0.2376 0.0000 0.0000 cm /TPL0 Do Q\n";
        $this->assertEquals($expectedStream, $tplBObject->getUnfilteredStream());

        $tplAObject = PdfType::resolve(
            PdfType::resolve($tplBObject->value->value['Resources'], $parser)->value['XObject']->value['TPL0'],
            $parser
        );

        // let's read the original string of the imported page
        $reader = new PdfReader(new PdfParser(StreamReader::createByFile(__DIR__ . '/../_files/pdfs/Noisy-Tube.pdf')));
        $expectedStream = $reader->getPage(1)->getContentStream();
        $this->assertEquals($expectedStream, $tplAObject->getUnfilteredStream());
    }

    public function testImportedPageWithLinksInTemplate()
    {
        $pdf = new Fpdi('P', 'pt');
        $pdf->setSourceFile(__DIR__ . '/../_files/pdfs/links/links.pdf');
        $pageId = $pdf->importPage(1, PageBoundaries::CROP_BOX, true, true);

        $pdf->beginTemplate(100, 200);

        $this->expectException(\BadMethodCallException::class);
        $this->expectExceptionMessage('Links cannot be set when writing to a template.');

        $pdf->useTemplate($pageId, 0, 0, 100, 200);
    }

    public function testBehaviourOnCompressedXref()
    {
        $pdf = new Fpdi('P', 'pt');
        $this->expectException(CrossReferenceException::class);
        $this->expectExceptionCode(CrossReferenceException::COMPRESSED_XREF);
        $pdf->setSourceFile(__DIR__ . '/../_files/pdfs/compressed-xref.pdf');
    }

    public function testHandlingOfNoneExistingReferencedObjects()
    {
        $pdf = new Fpdi();
        $pdf->setSourceFile(__DIR__ . '/../_files/pdfs/ReferencesToInvalidObjects.pdf');
        $pdf->AddPage();
        $pdf->useTemplate($pdf->importPage(1));

        $pdfString = $pdf->Output('S');

//        var_dump($pdfString);

        $parser = new PdfParser(StreamReader::createByString($pdfString));
        $xObject = $parser->getIndirectObject(5)->value;

        $resources = PdfType::resolve($xObject->value->value['Resources'], $parser);
        $linkToNull = PdfType::resolve($resources->value['Font']->value['SETA_Test'], $parser);

        $null = PdfType::resolve($linkToNull, $parser);
        $this->assertInstanceOf(PdfNull::class, $null);
    }

    public function testSetSourceFileWithoutUsingIt()
    {
        $pdf = new Fpdi();
        $pdf->setSourceFile(__DIR__ . '/../_files/pdfs/Noisy-Tube.pdf');
        $pdfString = $pdf->Output('S');

        $parser = new PdfParser(StreamReader::createByString($pdfString));
        $trailer = $parser->getCrossReference()->getTrailer();

        $this->assertSame(7, $trailer->value['Size']->value);
    }

    public function testStreamHandleIsOpen()
    {
        copy(__DIR__ . '/../_files/pdfs/Noisy-Tube.pdf', 'test.pdf');
        $pdf = new Fpdi();
        $pdf->setSourceFile('test.pdf');

        try {
            unlink('test.pdf');
            $this->markTestSkipped('Stream was not locked on this OS.');
        } catch (\PHPUnit\Framework\Error\Warning $e) {
            $pdf->cleanUp();
        }

        $this->assertTrue(unlink('test.pdf'));
    }

    public function testReleaseOfStreamHandleOnUnset()
    {
        copy(__DIR__ . '/../_files/pdfs/Noisy-Tube.pdf', 'test.pdf');
        $pdf = new Fpdi();
        $pdf->setSourceFile('test.pdf');
        $tpl = $pdf->importPage(1);
        $pdf->AddPage();
        $pdf->useTemplate($tpl);
        $a = $pdf->Output('S');
        $b = $pdf->Output('S');
        unset($pdf);

        $this->assertSame($a, $b);

        $this->assertTrue(unlink('test.pdf'));
    }
}