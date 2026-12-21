<?php

/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */

namespace setasign\Fpdi\Tcpdf;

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

    private function engineNew(?\Com\Tecnick\Pdf\Encrypt\Encrypt $encrypt = null): Engine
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
    private function bindEngineHooks(Engine $eng): void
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
        parent::setProtection($_permissions, $_user_pass, $_owner_pass, $_mode, $_pubkeys);
        $family = $this->fontfamily;
        $style = $this->fontstyle;
        $size = $this->fontsizept;

        // we have to re-initiate the engine
        $this->eng = $this->engineNew($this->eng->encrypt);
        $this->kratio = $this->eng->toPoints(1.0);
        $this->setFont($family, $style, $size);
    }

    public function Close()
    {
        parent::Close();
        $this->cleanUp();
    }
}
