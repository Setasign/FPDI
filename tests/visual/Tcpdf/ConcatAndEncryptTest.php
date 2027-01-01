<?php

namespace setasign\Fpdi\visual\Tcpdf;

use setasign\Fpdi\PdfParser\CrossReference\CrossReferenceException;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfReader\PageBoundaries;
use setasign\Fpdi\Tcpdf\Fpdi;

class ConcatAndEncryptTest extends \setasign\Fpdi\visual\ConcatTest
{
    /**
     * If $inputData is an array the key 'tmpPath' is needed
     *
     * @param string|array $inputData
     * @param string $outputFile
     * @throws \setasign\Fpdi\PdfReader\PdfReaderException
     */
    public function createPDF($inputData, $outputFile)
    {
        if (!defined('K_PATH_FONTS')) {
            define('K_PATH_FONTS', \realpath(__DIR__ . '/../../_files/tcpdf-fonts/'));
        }

        $pdf = new Fpdi();
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->setProtection([], '', 'ownerpassword', 4);

        if (!is_array($inputData['files'])) {
            $inputData['files'] = [$inputData['files']];
        }

        foreach ($inputData['files'] as $file) {
            $box = PageBoundaries::CROP_BOX;
            $groupXObject = true;
            if (is_array($file)) {
                extract($file);
            }

            try {
                $pageCount = $pdf->setSourceFile($file);
            } catch (\Exception $e) {
                echo $e->getMessage() . "\n";
                continue;
            }

            for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                $pdf->AddPage();
                $tplIdx = $pdf->importPage($pageNo, $box, $groupXObject);
                $pdf->useTemplate($tplIdx, ['adjustPageSize' => true]);
            }
        }

        $pdf->Output($outputFile, 'F');

        $parser = new PdfParser(StreamReader::createByFile($outputFile));
        $caught = false;
        try {
            $parser->getCatalog();
        } catch (CrossReferenceException $e) {
            if ($e->getCode() === CrossReferenceException::ENCRYPTED) {
                $caught = true;
            }
        }

        if ($caught === false) {
            new \Exception('Result file is not encrypted!');
        }
    }
}
