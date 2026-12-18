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

/**
 * This trait hold methods we need to overwrite to use FPDI in TCPDF v7.
 */
trait TcpdfTrait
{
    protected function engineInit(string $unit): void
    {
        $unit = \strtolower(\trim($unit)) === '' ? 'mm' : \strtolower(\trim($unit));
        $this->docunit = $unit;
        $this->eng = $this->engineNew();

        $this->kratio = $this->eng->toPoints(1.0);
    }

    private function engineNew(?\Com\Tecnick\Pdf\Encrypt\Encrypt $encrypt = null): TCPDF_ENGINE
    {
        $eng = new class (
            $this->docunit,
            $this->unicode,
            $this->fontsubsetting,
            true,
            $this->pdfamode,
            $encrypt,
            $this->fileOptions()
        ) extends TCPDF_ENGINE {
            protected $fpdi;
            public $n;

            protected function getOutXObjects(): string
            {
                $out = parent::getOutXObjects();
                $out .= $this->fpdi->getOutXObjects();

                return $out;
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
        };
        $this->bindEngineHooks($eng);
        $eng->setFpdi($this);

        return $eng;
    }

    /**
     * Connect the engine callbacks to this facade.
     */
    private function bindEngineHooks(TCPDF_ENGINE $eng): void
    {
        $eng->pagecontexthook = $this->ambientPageContent(...);
        $eng->htmltagallowhook = $this->htmlTagAllowed(...);
        $eng->htmltagobjecthook = $this->htmlTagObject(...);
        $eng->htmltagcallhook = $this->htmlTagCall(...);
    }

    public function setProtection(
        $_permissions = [
            'print',
            'modify',
            'copy',
            'annot-forms',
            'fill-forms',
            'extract',
            'assemble',
            'print-high',
        ],
        $_user_pass = '',
        $_owner_pass = null,
        $_mode = 0,
        $_pubkeys = null,
    ) {
        throw new \Exception('Encryption is not implemented yet!');

//        if ($this->docstate >= 2) {
//            $this->Error('setProtection() must be called before adding pages');
//            return;
//        }
//
//        $permissions = array_map(
//            static fn(mixed $val): string => (string) $val,
//            is_array($_permissions) ? array_values($_permissions) : [],
//        );
//        $ownerpass = $_owner_pass === null ? md5(uniqid('tcpdf', true)) : (string) $_owner_pass;
//        // The engine deprecates the legacy RC4 modes (0 and 1); the legacy
//        // API accepted them silently, so that specific notice is muted here.
//        set_error_handler(static fn(int $_errno, string $errstr): bool => str_contains(
//            $errstr,
//            'RC4 encryption',
//        ), E_USER_DEPRECATED | E_DEPRECATED);
//        /** @var array{0: array{c: string, p: array<array-key, string>}}|null $pubkeys */
//        $pubkeys = is_array($_pubkeys) && $_pubkeys !== [] ? array_values($_pubkeys) : null;
//        try {
//            $encrypt = new \Com\Tecnick\Pdf\Encrypt\Encrypt(
//                true,
//                md5(uniqid('tcpdf_fid', true)),
//                (int) $_mode,
//                $permissions,
//                (string) $_user_pass,
//                $ownerpass,
//                $pubkeys,
//            );
//        } finally {
//            restore_error_handler();
//        }
//
//        // Encryption is constructor-bound in the engine: re-initialize it
//        // and replay the construction-time settings.
//        $family = $this->fontfamily;
//        $style = $this->fontstyle;
//        $size = $this->fontsizept;
//        // TODO: Mayee overwrite setProtection() and repeat these 3 lines??
//        $this->eng = $this->engineNew($encrypt);
//        $this->kratio = $this->eng->toPoints(1.0);
//        $this->setFont($family, $style, $size);
    }

    public function __get($name)
    {
        return match ($name) {
            'hPt' => $this->getPageHeight() * $this->kratio,
            default => parent::__get($name)
        };
    }

    public function Close()
    {
        parent::Close();
        $this->cleanUp();
    }
}
