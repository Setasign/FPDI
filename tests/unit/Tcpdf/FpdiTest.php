<?php

namespace setasign\Fpdi\unit\Tcpdf;

use setasign\Fpdi\Tcpdf\Fpdi;
use setasign\Fpdi\unit\FpdiTraitTest;

class FpdiTest extends FpdiTraitTest
{
    public function getInstance()
    {
        if (!defined('K_PATH_FONTS')) {
            define('K_PATH_FONTS', \realpath(__DIR__ . '/../../_files/tcpdf-fonts/'));
        }

        return new Fpdi();
    }
}
