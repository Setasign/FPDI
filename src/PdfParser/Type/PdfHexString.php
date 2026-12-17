<?php

/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */

namespace setasign\Fpdi\PdfParser\Type;

use setasign\Fpdi\PdfParser\StreamReader;

/**
 * Class representing a hexadecimal encoded PDF string object
 */
class PdfHexString extends PdfType
{
    /**
     * Parses a hexadecimal string object from the stream reader.
     *
     * @param StreamReader $streamReader
     * @return false|self
     */
    public static function parse(StreamReader $streamReader)
    {
        $pos = $streamReader->getOffset();
        $result = '';
        $inComment = false;

        while (true) {
            $byte = $streamReader->getByte($pos);
            if ($byte === false) {
                return false;
            }

            if ($inComment) {
                if ($byte === "\r" || $byte === "\n") {
                    $inComment = false;
                    $result .= $byte;
                }
            } elseif ($byte === '%') {
                $inComment = true;
            } elseif ($byte === '>') {
                break;
            } else {
                $result .= $byte;
            }

            $pos++;
        }

        $streamReader->setOffset($pos + 1);

        $v = new self();
        $v->value = $result;

        return $v;
    }

    /**
     * Helper method to create an instance.
     *
     * @param string $string The hex encoded string.
     * @return self
     */
    public static function create($string)
    {
        $v = new self();
        $v->value = $string;

        return $v;
    }

    /**
     * Ensures that the passed value is a PdfHexString instance.
     *
     * @param mixed $hexString
     * @return self
     * @throws PdfTypeException
     */
    public static function ensure($hexString)
    {
        return PdfType::ensureType(self::class, $hexString, 'Hex string value expected.');
    }
}
