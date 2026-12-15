<?php

/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */

namespace setasign\Fpdi\PdfParser\Filter;

/**
 * Class for handling zlib/deflate encoded data
 */
class Flate implements FilterInterface
{
    /**
     * The maximum size of the decoded data.
     *
     * @var int
     */
    public static $maxDecodedDataSize = 32 * 1024 * 1024;

    /**
     * Checks whether the zlib extension is loaded.
     *
     * Used for testing purpose.
     *
     * @return boolean
     * @internal
     */
    protected function extensionLoaded()
    {
        return \extension_loaded('zlib');
    }

    /**
     * Decodes a flate compressed string.
     *
     * @param string|false $data The input string
     * @return string
     * @throws FlateException
     */
    public function decode($data)
    {
        if (!$this->extensionLoaded()) {
            throw new FlateException(
                'To handle FlateDecode filter, enable zlib support in PHP.',
                FlateException::NO_ZLIB
            );
        }

        if ($data === '') {
            return '';
        }

        $checkSize = static function (int $size) {
            if ($size > self::$maxDecodedDataSize) {
                throw new FlateException(
                    'Uncompressed data length exceeds the maximum value.',
                    FlateException::DECODED_SIZE_EXCEEDED
                );
            }
        };

        $chunkSize = 32 * 1024;

        $inflate = static function ($data) use ($chunkSize, $checkSize) {
            $c = \inflate_init(\ZLIB_ENCODING_DEFLATE);
            $result = '';
            $pos = 0;
            $maxLength = \strlen($data);

            while (\in_array(\inflate_get_status($c), [\ZLIB_OK, \ZLIB_BUF_ERROR], true)) {
                $deflated = @\inflate_add($c, \substr($data, $pos, $chunkSize));
                if ($deflated === false) {
                    break;
                }

                $checkSize(\strlen($result) + \strlen($deflated));
                $result .= $deflated;

                $pos += $chunkSize;
                if ($pos >= $maxLength) {
                    break;
                }
            }

            if (\inflate_get_status($c) !== \ZLIB_STREAM_END) {
                return false;
            }

            return $result;
        };

        $result = $inflate($data);
        if ($result !== false) {
            return $result;
        }

        // let's try if the checksum is CRC32
        $fh = \fopen('php://temp', 'w+b');
        \fwrite($fh, "\x1f\x8b\x08\x00\x00\x00\x00\x00" . $data);
        // "window" == 31 -> 16 + (8 to 15): Uses the low 4 bits of the value as the window size logarithm.
        //                   The input must include a gzip header and trailer (via 16).
        \stream_filter_append($fh, 'zlib.inflate', \STREAM_FILTER_READ, ['window' => 31]);
        \fseek($fh, 0);

        $result = '';
        while (!\feof($fh)) {
            $deflated = @\fread($fh, $chunkSize);
            if ($deflated === false) {
                break;
            }

            $checkSize(\strlen($result) + \strlen($deflated));
            $result .= $deflated;
        }
        \fclose($fh);

        if ($result) {
            return $result;
        }

        // Try this fallback (remove the zlib stream header)
        $result = @\gzinflate(\substr($data, 2), self::$maxDecodedDataSize);
        if ($result !== false) {
            return $result;
        }

        throw new FlateException(
            'Error while decompressing stream.',
            FlateException::DECOMPRESS_ERROR
        );
    }
}
