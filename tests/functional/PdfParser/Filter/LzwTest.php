<?php

namespace setasign\Fpdi\functional\PdfParser\Filter;

use PHPUnit\Framework\TestCase;
use setasign\Fpdi\PdfParser\Filter\Lzw;
use setasign\Fpdi\PdfParser\Filter\LzwException;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfReader\PdfReader;

class LzwTest extends TestCase
{
    public function decodeProvider()
    {
        return [
            [
                "\x80\x0B\x60\x50\x22\x0C\x0C\x85\x01",
                '-----A---B'
            ],
            [
                "\x80\x0D\x47\x23\x91\x00\xC2\x0A\x20\x1C\x0D\x06\x30\x78\x31\x8C\xDA\x0A\x17\x92"
                . "\x4D\xA6\x78\x59\x10\xDF\x01",
                "599 0 0 841 0 0 cm\n/Img1 Do"
            ],
            [
                "\x80\x40\x05\xB0\x28\x11\x06\x06\x42\x80\x80",
                "-----A---B"
            ],
        ];
    }

    /**
     * @dataProvider decodeProvider
     */
    public function testDecode($in, $expected)
    {
        $filter = new Lzw();

        $decoded = $filter->decode($in);

        $this->assertEquals($expected, $decoded);
    }

    public function testDecodeWithLZWflavour()
    {
        $filter = new Lzw();

        $this->expectException(LzwException::class);
        $this->expectExceptionCode(LzwException::LZW_FLAVOUR_NOT_SUPPORTED);
        $filter->decode("\x00\x01");
    }

    public function testLzwBomb()
    {
        $stream = StreamReader::createByFile(__DIR__ . '/_files/Lzw/lzw-bomb.pdf');
        $parser = new PdfParser($stream);
        $reader = new PdfReader($parser);
        // the faulty stream is ignored
        $stream = $reader->getPage(1)->getContentStream();
        $this->assertSame(' ', $stream);
    }
}
