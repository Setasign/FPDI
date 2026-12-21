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
        $eng = new Engine(
            $this->docunit,
            $this->unicode,
            $this->fontsubsetting,
            true,
            $this->pdfamode,
            $encrypt,
            $this->fileOptions()
        );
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

    public function Close()
    {
        parent::Close();
        $this->cleanUp();
    }
}
