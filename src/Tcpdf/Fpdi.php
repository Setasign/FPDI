<?php

/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */

namespace setasign\Fpdi\Tcpdf;

use setasign\Fpdi\FpdiException;
use setasign\Fpdi\FpdiTrait;
use setasign\Fpdi\PdfParser\CrossReference\CrossReferenceException;
use setasign\Fpdi\PdfParser\Filter\AsciiHex;
use setasign\Fpdi\PdfParser\PdfParserException;
use setasign\Fpdi\PdfParser\Type\PdfArray;
use setasign\Fpdi\PdfParser\Type\PdfDictionary;
use setasign\Fpdi\PdfParser\Type\PdfHexString;
use setasign\Fpdi\PdfParser\Type\PdfIndirectObject;
use setasign\Fpdi\PdfParser\Type\PdfName;
use setasign\Fpdi\PdfParser\Type\PdfNull;
use setasign\Fpdi\PdfParser\Type\PdfNumeric;
use setasign\Fpdi\PdfParser\Type\PdfStream;
use setasign\Fpdi\PdfParser\Type\PdfString;
use setasign\Fpdi\PdfParser\Type\PdfType;
use setasign\Fpdi\PdfParser\Type\PdfTypeException;

/**
 * Class Fpdi
 *
 * This class let you import pages of existing PDF documents into a reusable structure for TCPDF.
 *
 * TODO:
 * - Link Handling
 *
 * @method _encrypt_data(int $n, string $s) string
 * @property int $hPt
 * @property float|int $k
 * @property bool $compress
 */
class Fpdi extends \TCPDF
{
    use FpdiTrait {
        writePdfType as fpdiWritePdfType;
        useImportedPage as fpdiUseImportedPage;
    }

    use TcpdfTrait;

    /**
     * FPDI version
     *
     * @string
     */
    const VERSION = '2.6.12';

    /**
     * A counter for template ids.
     *
     * @var int
     */
    protected $templateId = 0;

    /**
     * The currently used object number.
     *
     * @var int|null
     */
    protected $currentObjectNumber;

    /**
     * A reference to `$this->enging()->pon`.
     *
     * @var int
     */
    public $n;

    /**
     * A temporary buffer we fill through legacy `_put()` method.
     *
     * @var string
     */
    protected $tmpBuffer = '';

    public function __get($name)
    {
        return match ($name) {
            'hPt' => $this->getPageHeight() * $this->kratio,
            'k' => $this->kratio,
            'compress' => $this->getFpdiEngine()->getCompress(),
            default => parent::__get($name)
        };
    }

    /**
     * Get the next template id.
     *
     * @return int
     */
    protected function getNextTemplateId()
    {
        return $this->templateId++;
    }

    /**
     * For type safety we implement this method when accessing the engine instance.
     *
     * @return Engine
     */
    protected function getFpdiEngine(): Engine
    {
        $engine = $this->engine();
        if (!$engine instanceof Engine) {
            throw new \RuntimeException('Engine seems to be of the wrong instance!');
        }

        return $engine;
    }

    /**
     * Draws an imported page onto the page or another template.
     *
     * Give only one of the size parameters (width, height) to calculate the other one automatically in view to the
     * aspect ratio.
     *
     * @param mixed $tpl The template id
     * @param float|int|array $x The abscissa of upper-left corner. Alternatively you could use an assoc array
     *                           with the keys "x", "y", "width", "height", "adjustPageSize".
     * @param float|int $y The ordinate of upper-left corner.
     * @param float|int|null $width The width.
     * @param float|int|null $height The height.
     * @param bool $adjustPageSize
     * @return array The size
     * @see FpdiTrait::getTemplateSize()
     */
    public function useTemplate($tpl, $x = 0, $y = 0, $width = null, $height = null, $adjustPageSize = false)
    {
        return $this->useImportedPage($tpl, $x, $y, $width, $height, $adjustPageSize);
    }

    /**
     * Draws an imported page onto the page.
     *
     * Give only one of the size parameters (width, height) to calculate the other one automatically in view to the
     * aspect ratio.
     *
     * @param mixed $pageId The page id
     * @param float|int|array $x The abscissa of upper-left corner. Alternatively you could use an assoc array
     *                           with the keys "x", "y", "width", "height", "adjustPageSize".
     * @param float|int $y The ordinate of upper-left corner.
     * @param float|int|null $width The width.
     * @param float|int|null $height The height.
     * @param bool $adjustPageSize
     * @return array The size.
     * @see Fpdi::getTemplateSize()
     */
    public function useImportedPage($pageId, $x = 0, $y = 0, $width = null, $height = null, $adjustPageSize = false)
    {
        $size = $this->fpdiUseImportedPage($pageId, $x, $y, $width, $height, $adjustPageSize);
        if ($this->xobjtid) {
            $importedPage = $this->importedPages[$pageId];
            $this->getFpdiEngine()->addImportedPagesToXObject($importedPage['id'], $pageId);
            $this->_out("\n"); // otherwise the next token will be written directly after the last "Q" operator.
        }

        return $size;
    }

    /**
     * Get the size of an imported page.
     *
     * Give only one of the size parameters (width, height) to calculate the other one automatically in view to the
     * aspect ratio.
     *
     * @param mixed $tpl The template id
     * @param float|int|null $width The width.
     * @param float|int|null $height The height.
     * @return array|bool An array with following keys: width, height, 0 (=width), 1 (=height), orientation (L or P)
     */
    public function getTemplateSize($tpl, $width = null, $height = null)
    {
        return $this->getImportedPageSize($tpl, $width, $height);
    }

    public function getXobjectDict()
    {
        $out = '';
        foreach ($this->importedPages as $key => $pageData) {
            if (!isset($pageData['objectNumber'])) {
                $this->importedPages[$key]['objectNumber'] = $pageData['objectNumber'] = ++$this->n;
            }
            $out .= '/' . $pageData['id'] . ' ' . $pageData['objectNumber'] . ' 0 R ';
        }

        return $out;
    }

    /**
     * @throws CrossReferenceException
     * @throws PdfParserException
     */
    public function getOutXObjects()
    {
        $this->tmpBuffer = '';
        foreach ($this->importedPages as $key => $pageData) {
            $this->currentObjectNumber = $this->_newobj($pageData['objectNumber']);
            $this->importedPages[$key]['objectNumber'] = $this->currentObjectNumber;
            $this->currentReaderId = $pageData['readerId'];
            $this->writePdfType($pageData['stream']);
            $this->_put('endobj');
        }

        foreach (\array_keys($this->readers) as $readerId) {
            $parser = $this->getPdfReader($readerId)->getParser();
            $this->currentReaderId = $readerId;

            while (($objectNumber = \array_pop($this->objectsToCopy[$readerId])) !== null) {
                try {
                    $object = $parser->getIndirectObject($objectNumber);
                } catch (CrossReferenceException $e) {
                    if ($e->getCode() === CrossReferenceException::OBJECT_NOT_FOUND) {
                        $object = PdfIndirectObject::create($objectNumber, 0, new PdfNull());
                    } else {
                        throw $e;
                    }
                }

                $this->writePdfType($object);
            }
        }

        $this->currentObjectNumber = null;
        $out = $this->tmpBuffer;
        $this->tmpBuffer = '';

        return $out;
    }

    /**
     * Is used by the FpdiTrait.
     *
     * @param string $out
     * @return void
     */
    protected function _out(string $out)
    {
        $this->emitToPage($out);
    }

    /**
     * Append content to the buffer of TCPDF.
     *
     * @param string $s
     * @param bool $newLine
     */
    protected function _put($s, $newLine = true)
    {
        if ($newLine) {
            $this->tmpBuffer .= $s . "\n";
        } else {
            $this->tmpBuffer .= $s;
        }
    }

    /**
     * Begin a new object and return the object number.
     *
     * @param int|string $objid Object ID (leave empty to get a new ID).
     * @return int object number
     */
    protected function _newobj($objid = '')
    {
        $objid = $objid ?: ++$this->getFpdiEngine()->pon;
        $this->_put($objid . " 0 obj");

        return $objid;
    }

    /**
     * Writes a PdfType object to the resulting buffer.
     *
     * @param PdfType $value
     * @throws PdfTypeException
     */
    protected function writePdfType(PdfType $value)
    {
        if ($this->getFpdiEngine()->encrypt->getEncryptionData()['encrypted'] === false) {
            $this->fpdiWritePdfType($value);
            return;
        }

        if ($value instanceof PdfString) {
            $string = PdfString::unescape($value->value);
            $string = $this->getFpdiEngine()->encrypt->encryptString($string, $this->currentObjectNumber);
            $value->value = PdfString::escape($string);
        } elseif ($value instanceof PdfHexString) {
            $filter = new AsciiHex();
            $string = $filter->decode($value->value);
            $string = $this->getFpdiEngine()->encrypt->encryptString($string, $this->currentObjectNumber);
            $value->value = $filter->encode($string, true);
        } elseif ($value instanceof PdfStream) {
            $stream = $value->getStream();
            $stream = $this->getFpdiEngine()->encrypt->encryptString($stream, $this->currentObjectNumber);
            $dictionary = $value->value;
            $dictionary->value['Length'] = PdfNumeric::create(\strlen($stream));
            $value = PdfStream::create($dictionary, $stream);
        } elseif ($value instanceof PdfIndirectObject) {
            $this->currentObjectNumber = $this->objectMap[$this->currentReaderId][$value->objectNumber];
        }

        $this->fpdiWritePdfType($value);
    }

    /**
     * This method will add additional data to the last created link/annotation.
     *
     * It will copy styling properties (supported by TCPDF) of the imported link.
     *
     * @param array $externalLink
     * @param float|int $xPt
     * @param float|int $scaleX
     * @param float|int $yPt
     * @param float|int $newHeightPt
     * @param float|int $scaleY
     * @param array $importedPage
     * @return void
     */
    protected function adjustLastLink($externalLink, $xPt, $scaleX, $yPt, $newHeightPt, $scaleY, $importedPage)
    {
        $parser = $this->getPdfReader($importedPage['readerId'])->getParser();

        $lastAnnotation = null;
        $lastAnnotation =& $this->getFpdiEngine()->getReferenceToLastAnnotation();

        $lastAnnotationOpt =& $lastAnnotation['opt'];

        // Output/Annotation.php

//        // ensure we have a default value - otherwise TCPDF will set it to 4 throughout
//        $lastAnnotationOpt['f'] = 0;
//
        // values in this dictonary are all direct objects and we don't need to resolve them here again.
        $values = $externalLink['pdfObject']->value;

        foreach ($values as $key => $value) {
            try {
                switch ($key) {
                    case 'BS':
                        $value = PdfDictionary::ensure($value);
                        $bs = [];
                        if (isset($value->value['W'])) {
                            $bs['w'] = PdfNumeric::ensure($value->value['W'])->value;
                        }

                        if (isset($value->value['S'])) {
                            $bs['s'] = PdfName::ensure($value->value['S'])->value;
                        }

                        if (isset($value->value['D'])) {
                            $d = [];
                            foreach (PdfArray::ensure($value->value['D'])->value as $item) {
                                $d[] = PdfNumeric::ensure($item)->value;
                            }
                            $bs['d'] = $d;
                        }

                        $lastAnnotationOpt['bs'] = $bs;
                        break;

                    case 'Border':
                        $borderArray = PdfArray::ensure($value)->value;
                        if (\count($borderArray) < 3) {
                            continue 2;
                        }

                        $border = [
                            PdfNumeric::ensure($borderArray[0])->value,
                            PdfNumeric::ensure($borderArray[1])->value,
                            PdfNumeric::ensure($borderArray[2])->value,
                        ];
                        if (isset($borderArray[3])) {
                            $dashArray = [];
                            foreach (PdfArray::ensure($borderArray[3])->value as $item) {
                                $dashArray[] = PdfNumeric::ensure($item)->value;
                            }
                            $border[] = $dashArray;
                        }

                        $lastAnnotationOpt['border'] = $border;
                        break;

                    case 'C':
                        // Behavior in TCPDF v7 has changed an 'c' has to be an HTML/CSS/SpotColor definition...
                        $c = [];
                        $colors = PdfArray::ensure(PdfType::resolve($value, $parser))->value;
                        $m = \count($colors) === 4 ? 100 : 255;
                        foreach ($colors as $item) {
                            $c[] = PdfNumeric::ensure($item)->value * $m;
                        }

                        if (\count($colors) === 4) {
                            $lastAnnotationOpt['c'] = 'cmyk(' . \implode(',', $c) . ')';
                        } else {
                            $lastAnnotationOpt['c'] = 'rgb(' . \implode(',', $c) . ')';
                        }
                        break;

                    case 'F':
                        $lastAnnotationOpt['f'] = $value->value;
                        break;

                    case 'BE':
                        // is broken in current TCPDF version: "bc" key is checked but "bs" is used.
                        break;
                }
            // let's silence invalid/not supported values
            } catch (FpdiException $e) {
                continue;
            }
        }

        // Also TCPDF v8 does not support quadpoints on Links...
//        if (\count($externalLink['quadPoints']) > 0) {
//            $quadPoints = [0 => []];
//            $group = 0;
//            for ($i = 0, $n = count($externalLink['quadPoints']); $i < $n; $i += 2) {
//                $quadPoints[$group][] = $xPt + $externalLink['quadPoints'][$i] * $scaleX;
//                $quadPoints[$group][] = $this->hPt - $yPt - $newHeightPt
//                                      + $externalLink['quadPoints'][$i + 1] * $scaleY;
//                if ($i % 8 === 0) {
//                    $group++;
//                }
//            }
//
//            $lastAnnotationOpt['quadpoints'] = $quadPoints;
//        }
    }

    /**
     * Set the minimal PDF version.
     *
     * @param string $pdfVersion
     */
    protected function setMinPdfVersion($pdfVersion)
    {
        if (\version_compare($pdfVersion, $this->getFpdiEngine()->getPdfVersion(), '>')) {
            $this->getFpdiEngine()->setPDFVersion($pdfVersion);
        }
    }

    /**
     * @param $format
     * @param $orientation
     * @return void
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function setPageFormat($format, $orientation)
    {
        $page = $this->getFpdiEngine()->page;

        $width = $format['width'] * $this->k;
        $heigth = $format['height'] * $this->k;
        $page->setPagePWidth($width);
        $page->setPagePHeight($heigth);

        /** @phpstan-ignore method.notFound */
        $page->injectPageBoxes($page->setPageBoxes($width, $heigth));
    }
}
