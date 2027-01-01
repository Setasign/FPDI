<?php

namespace setasign\Fpdi\functional\Tcpdf;

use PHPUnit\Framework\TestCase;
use setasign\Fpdi\PdfParser\CrossReference\CrossReferenceException;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfParser\Type\PdfNull;
use setasign\Fpdi\PdfParser\Type\PdfType;
use setasign\Fpdi\PdfReader\PdfReader;
use setasign\Fpdi\Tcpdf\Fpdi;

class FpdiTest extends TestCase
{
    public function getInstance($orientation = 'P', $unit = 'mm'): Fpdi
    {
        if (!defined('K_PATH_FONTS')) {
            define('K_PATH_FONTS', \realpath(__DIR__ . '/../../_files/tcpdf-fonts/'));
        }

        return new Fpdi($orientation, $unit);
    }

    public function testReturnValueOfUseTemplate()
    {
        $pdf = $this->getInstance('P', 'pt');
        $pdf->setSourceFile(__DIR__ . '/../../_files/pdfs/Noisy-Tube.pdf');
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

    public function testImportedPageInTemplate()
    {
        $pdf = $this->getInstance('P', 'pt');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->setSourceFile(__DIR__ . '/../../_files/pdfs/Noisy-Tube.pdf');
        $pageId = $pdf->importPage(1);

        $pdf->AddPage();
        // templating in TCPDF will only work as soon as a page was added!!
        $tplId = $pdf->startTemplate(100, 200);
        $pdf->useImportedPage($pageId, 0, 0, 100, 200);
        $pdf->endTemplate();

        $pdf->printTemplate($tplId, 0, 0);
        $pdf->printTemplate($tplId, 20, 20);

        $pdfString = $pdf->Output('', 'S');
//        file_put_contents('out-tcpdf.pdf', $pdfString);

        $parser = new PdfParser(StreamReader::createByString($pdfString));
        $pageObject = $parser->getIndirectObject(5);

        $pageContentObject = PdfType::resolve($pageObject->value->value['Contents'], $parser);
        $expectedStream = "\n" .
            "BT /F1 12.000000 Tf ET\r\n" .
            "0.000000 0.000000 0.000000 rg\n" .
            "\n" .
            "q\n" .
            "1.000000 0.000000 0.000000 1.000000 0.000000 641.890000 cm\n" .
            "/XT2 Do\n" .
            "Q\n" .
            "\n" .
            "q\n" .
            "1.000000 0.000000 0.000000 1.000000 20.000000 621.890000 cm\n" .
            "/XT2 Do\n" .
            "Q\n";
        $this->assertStringStartsWith($expectedStream, $pageContentObject->getUnfilteredStream());

        $pageResources = PdfType::resolve($pageObject->value->value['Resources'], $parser);
        $tplBObject = PdfType::resolve($pageResources->value['XObject']->value['XT2'], $parser);

        $expectedStream = "BT /F1 12.000000 Tf ET\r\n"
            . "q 0 J 1 w 0 j 0 G 0 g 0.1680 0 0 0.2376 0.0000 0.0000 cm /TPL0 Do Q";
        $this->assertEquals($expectedStream, $tplBObject->getUnfilteredStream());

        $tplAObject = PdfType::resolve(
            PdfType::resolve($tplBObject->value->value['Resources'], $parser)->value['XObject']->value['TPL0'],
            $parser
        );

        // let's read the original string of the imported page
        $reader = new PdfReader(new PdfParser(StreamReader::createByFile(__DIR__ . '/../../_files/pdfs/Noisy-Tube.pdf')));
        $expectedStream = $reader->getPage(1)->getContentStream();
        $this->assertEquals($expectedStream, $tplAObject->getUnfilteredStream());
    }

    public function testBehaviourOnCompressedXref()
    {
        $pdf = $this->getInstance('P', 'pt');
        $this->expectException(CrossReferenceException::class);
        $this->expectExceptionCode(CrossReferenceException::COMPRESSED_XREF);
        $pdf->setSourceFile(__DIR__ . '/../../_files/pdfs/compressed-xref.pdf');
    }

    public function testHandlingOfNoneExistingReferencedObjects()
    {
        $pdf = $this->getInstance('P', 'pt');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->setSourceFile(__DIR__ . '/../../_files/pdfs/ReferencesToInvalidObjects.pdf');
        $pdf->AddPage();
        $pdf->useTemplate($pdf->importPage(1));

        $pdfString = $pdf->Output('doc.pdf', 'S');

        $parser = new PdfParser(StreamReader::createByString($pdfString));
        $xObject = $parser->getIndirectObject(6)->value;

        $resources = PdfType::resolve($xObject->value->value['Resources'], $parser);
        $linkToNull = PdfType::resolve($resources->value['Font']->value['SETA_Test'], $parser);

        $null = PdfType::resolve($linkToNull, $parser);
        $this->assertInstanceOf(PdfNull::class, $null);
    }

    public function testSetSourceFileWithoutUsingIt()
    {
        $pdf = $this->getInstance('P', 'pt');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->setSourceFile(__DIR__ . '/../../_files/pdfs/Noisy-Tube.pdf');
        $pdfString = $pdf->Output('doc.pdf', 'S');

        $parser = new PdfParser(StreamReader::createByString($pdfString));
        $trailer = $parser->getCrossReference()->getTrailer();

        $this->assertSame(9, $trailer->value['Size']->value);
    }

    public function testStreamHandleIsOpen()
    {
        copy(__DIR__ . '/../../_files/pdfs/Noisy-Tube.pdf', 'test.pdf');
        $pdf = $this->getInstance();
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
        $tmpName = tempnam(sys_get_temp_dir(), 'fpdi-test');
        copy(__DIR__ . '/../../_files/pdfs/Noisy-Tube.pdf', $tmpName);
        $pdf = $this->getInstance();
        $pdf->setSourceFile($tmpName);
        $tpl = $pdf->importPage(1);
        $pdf->AddPage();
        $pdf->useTemplate($tpl);
        $a = $pdf->Output('doc.pdf', 'S');
        $b = $pdf->Output('doc.pdf', 'S');
        unset($pdf);

        $this->assertSame($a, $b);

        $this->assertTrue(unlink($tmpName));
    }

    public function testEncryption()
    {
        $pdf = $this->getInstance('P', 'pt');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->setProtection([], '', 'ownerpassword', 4);

        $pdf->setSourceFile(__DIR__ . '/../../_files/pdfs/Noisy-Tube.pdf');
        $pdf->AddPage();
        $pdf->useTemplate($pdf->importPage(1));

        $pdfString = $pdf->Output('doc.pdf', 'S');
//        file_put_contents('tcpdf-enc.pdf', $pdfString);

        $parser = new PdfParser(StreamReader::createByString($pdfString));
        $this->expectException(CrossReferenceException::class);
        $this->expectExceptionCode(CrossReferenceException::ENCRYPTED);
        $parser->getCatalog();
    }
}