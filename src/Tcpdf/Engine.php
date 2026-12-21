<?php

/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */

namespace setasign\Fpdi\Tcpdf;

use Com\Tecnick\Pdf\Cache\CacheInterface as ObjExtCache;
use Com\Tecnick\Pdf\Encrypt\Encrypt as ObjEncrypt;
use Com\Tecnick\Pdf\Image\Import as ObjImage;
use Com\Tecnick\Pdf\Page\Page as ObjPage;
use Com\Tecnick\Pdf\Page\PageBoxType;
use TCPDF_ENGINE;

class Engine extends TCPDF_ENGINE
{
    protected Fpdi $fpdi;
    public $n;

    protected function getOutXObjects(): string
    {
        $out = parent::getOutXObjects();
        $out .= $this->fpdi->getOutXObjects();

        return $out;
    }

    public function getCompress()
    {
        return $this->compress;
    }

    /**
     * Get the PDF output string for XObject resources dictionary.
     */
    protected function getXObjectDict(): string
    {
        $out = \substr(parent::getXObjectDict(), 0, -2);
        $out .= $this->fpdi->getXobjectDict();

        return $out . ' >>';
    }

    public function setFpdi(Fpdi $fpdi): void
    {
        $this->fpdi = $fpdi;
        $fpdi->n =& $this->pon;
        /** @phpstan-ignore method.notFound */
        $this->image->setFpdi($this->fpdi);
    }

    public function getPdfVersion(): string
    {
        return $this->pdfver;
    }

    /**
     * We overwrite this method to be able to modify some internal object instances.
     *
     * @param ObjEncrypt|null $objEncrypt
     * @param array|null $fileOptions
     * @param ObjExtCache|null $cache
     * @return void
     */
    public function initClassObjects(
        ?ObjEncrypt $objEncrypt = null,
        ?array $fileOptions = null,
        ?ObjExtCache $cache = null,
    ): void {
        parent::initClassObjects($objEncrypt, $fileOptions, $cache);

        $notransparency = !$this->isTransparencyAllowed();

        $this->page = new class (
            $this->unit,
            $this->color,
            $this->encrypt,
            $notransparency,
            $this->compress,
            $this->sigapp,
        ) extends ObjPage {
            /**
             * While there is a method named `setPageBoxes()` it doesn't set anything but only modifies
             * its parameter - we have to find a way to inject these boxes back.
             *
             * @param array $boxes
             * @return void
             */
            public function injectPageBoxes(array $boxes)
            {
                $this->page[$this->getPageID()]['box'] = $boxes;
            }
        };

        if ($this->pdfx) {
            // ISO 15930 requires a page to carry a trim box or an art box, not both.
            $this->page->omitPageBox(PageBoxType::ArtBox);
        }

        /**
         * We hijack this class to be able to inject individual XObjects into the /Resouces dictionary
         * of XObjects/templates created by `startTemplate()`.
         */
        $this->image = new class (
            kunit: $this->kunit,
            encrypt: $this->encrypt,
            fileHelper: $this->file,
            pdfa: $this->forbidsImageAlternates(),
            compress: $this->compress,
            imageCache: $this->imageCacheAdapter(),
            notransparency: $notransparency
        ) extends ObjImage {
            protected Fpdi $fpdi;

            public function setFpdi(Fpdi $fpdi): void
            {
                $this->fpdi = $fpdi;
            }

            /**
             * Hijacked method!
             *
             * @param array $keys
             * @return string
             */
            public function getXobjectDictByKeys(array $keys): string
            {
                $out = parent::getXobjectDictByKeys($keys);
                $out .= $this->fpdi->getXobjectDict();
                return $out;
            }
        };
    }

    /**
     * This method is used to inject data to force the creation of /XObject below a tempalte in
     * Resources.php:108.
     *
     * The key is a completely different format and the value is never used. We just need to get
     * pass the `$data['xobject'] !== []` check.
     *
     * Then the correct information are written via `$this->image->getXobjectDictByKeys(...)` (see above).
     *
     * @param $name
     * @param $pageId
     * @return void
     */
    public function addImportedPagesToXObject($name, $pageId)
    {
        $this->xobjects[$this->xobjtid]['xobject'][$name] = $pageId;
    }

    public function &getReferenceToLastAnnotation()
    {
        if ($this->xobjtid) {
            $lastAnnotationKey = \array_key_last($this->xobjects[$this->xobjtid]['annotations']);
            return $this->xobjects[$this->xobjtid]['annotations'][$lastAnnotationKey];
        } else {
            $lastAnnotationKey = \array_key_last($this->annotation);
            return $this->annotation[$lastAnnotationKey];
        }
    }
}
