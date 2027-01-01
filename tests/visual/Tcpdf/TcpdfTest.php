<?php

namespace setasign\Fpdi\visual;

use setasign\Fpdi\Tcpdf\Fpdi;

class TcpdfTest extends VisualTestCase
{
    /**
     * Should return __FILE__
     *
     * @return string
     */
    public function getClassFile()
    {
        return __FILE__;
    }

    public function getInstance($unit = 'pt')
    {
        if (!defined('K_PATH_FONTS')) {
            define('K_PATH_FONTS', \realpath(__DIR__ . '/../../_files/tcpdf-fonts/'));
        }

        $tcpdf = new Fpdi('P', $unit);
        $tcpdf->setPrintHeader(false);
        $tcpdf->setPrintFooter(false);

        return $tcpdf;
    }

    public function createProvider()
    {
        return [
            'Pt1' => [
                [
                    '_method' => 'importedPageInTemplatePt1',
                    'tmpPath' => 'importedPageInTemplatePt1',
                ],
                0.1,
                72 // dpi
            ],
            'Mm1' => [
                [
                    '_method' => 'importedPageInTemplateMm1',
                    'tmpPath' => 'importedPageInTemplateMm1',
                ],
                0.1,
                72 // dpi
            ],
            'Pt2' => [
                [
                    '_method' => 'importedPageInTemplatePt2',
                    'tmpPath' => 'importedPageInTemplatePt2',
                ],
                0.1,
                72 // dpi
            ],
            'Mm2' => [
                [
                    '_method' => 'importedPageInTemplateMm2',
                    'tmpPath' => 'importedPageInTemplateMm2',
                ],
                0.1,
                72 // dpi
            ],
        ];
    }

    public function importedPageInTemplatePt1($inputData, $outputFile)
    {
        $pdf = $this->getInstance();

        $pdf->setSourceFile(__DIR__ . '/../../_files/pdfs/Boombastic-Box.pdf');
        $pageIdx = $pdf->importPage(1);

        // page looks identically
        $pdf->AddPage();
        $pdf->startTemplate($pdf->getPageWidth(), $pdf->getPageHeight());
        $size = $pdf->useTemplate($pageIdx);
        $pdf->SetDrawColor(255, 0, 255);
        $pdf->Rect(0, 0, $size['width'], $size['height']);
        $tplIdx = $pdf->endTemplate();
        $pdf->printTemplate($tplIdx, 0, 0, $pdf->w, $pdf->h);

        // draw template with an offset and different size
        $pdf->AddPage();
        $newWidth = 250;
        $f = $newWidth / $size['width'];
        $pdf->printTemplate($tplIdx, 10, 50, $newWidth, $size['height'] * $f);
        $pdf->SetDrawColor(0, 255, 0);
        $pdf->Rect(10, 50, $newWidth, $size['height'] * $f);

        $pdf->Output($outputFile, 'F');
    }

    public function importedPageInTemplateMm1($inputData, $outputFile)
    {
        $pdf = $this->getInstance('mm');

        $pdf->setSourceFile(__DIR__ . '/../../_files/pdfs/Boombastic-Box.pdf');
        $pageIdx = $pdf->importPage(1);

        // page looks identically
        $pdf->AddPage();
        $pdf->startTemplate($pdf->getPageWidth(), $pdf->getPageHeight());
        $size = $pdf->useTemplate($pageIdx);
        $pdf->SetDrawColor(255, 0, 255);
        $pdf->Rect(0, 0, $size['width'], $size['height']);
        $tplIdx = $pdf->endTemplate();
        $pdf->printTemplate($tplIdx, 0, 0, $size['width'], $size['height']);

        // draw template with an offset and different size
        $pdf->AddPage();
        $newWidth = 100;
        $f = $newWidth / $size['width'];
        $pdf->printTemplate($tplIdx, 10, 20, $newWidth, $size['height'] * $f);
        $pdf->SetDrawColor(0, 255, 0);
        $pdf->Rect(10, 20, $newWidth, $size['height'] * $f);

        $pdf->Output($outputFile, 'F');
    }

    /**
     * Nested templates are not supported in TCPDF v7 - it results in a faulty PDF
     */
    public function importedPageInTemplatePt2($inputData, $outputFile)
    {
        $pdf = $this->getInstance();

        $pdf->setSourceFile(__DIR__ . '/../../_files/pdfs/Boombastic-Box.pdf');
        $pageIdx = $pdf->importPage(1);

        // draw the page onto another templage
        $pdf->AddPage();
        $pdf->startTemplate(100, 200);
        $pdf->SetDrawColor(255, 0, 0);
        $pdf->Rect(0, 0, 100, 200);
        $size = $pdf->useTemplate($pageIdx, 10, 10, 80, 180);
        $pdf->SetDrawColor(0, 0, 255);
        $pdf->Rect(10, 10, $size['width'], $size['height']);
        $tplIdx = $pdf->endTemplate();
        $pdf->printTemplate($tplIdx, 10, 10);

        // create an additional template and draw the previous template onto this
        $pdf->AddPage();
        $pdf->startTemplate(150, 200);
        $pdf->SetDrawColor(255, 0, 0);
        $pdf->Rect(0, 0, 150, 200);

        $f = 180 / 200;
        $width = 100 * $f;
        $pdf->printTemplate($tplIdx, 10, 10, $width, 180);
        $pdf->SetDrawColor(0, 255, 0);
        $pdf->Rect(10, 10, $width, 180);
        $tplIdx2 = $pdf->endTemplate();
        $pdf->printTemplate($tplIdx2, 30, 100);

        $pdf->Output($outputFile, 'F');
    }

    public function importedPageInTemplateMm2($inputData, $outputFile)
    {
        $pdf = $this->getInstance('mm');

        $pdf->setSourceFile(__DIR__ . '/../../_files/pdfs/Boombastic-Box.pdf');
        $pageIdx = $pdf->importPage(1);

        // draw the page onto another templage
        $pdf->AddPage();
        $pdf->startTemplate(100, 200);
        $pdf->SetDrawColor(255, 0, 0);
        $pdf->Rect(0, 0, 100, 200);
        $size = $pdf->useTemplate($pageIdx, 10, 10, 80, 180);
        $pdf->SetDrawColor(0, 0, 255);
        $pdf->Rect(10, 10, $size['width'], $size['height']);
        $tplIdx = $pdf->endTemplate();
        $pdf->printTemplate($tplIdx, 10, 10);

        // create an additional template and draw the previous template onto this
        $pdf->AddPage();
        $pdf->startTemplate(100, 150);
        $pdf->SetDrawColor(255, 0, 0);
        $pdf->Rect(0, 0, 100, 150);
        $f = 130 / 200;
        $width = 100 * $f;
        $pdf->printTemplate($tplIdx, 10, 10, $width, 130);
        $pdf->SetDrawColor(0, 255, 0);
        $pdf->Rect(10, 10, $width, 130);
        $tplIdx2 = $pdf->endTemplate();
        $pdf->printTemplate($tplIdx2, 10, 30);

        $pdf->Output($outputFile, 'F');
    }
}
