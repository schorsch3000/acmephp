<?php

declare(strict_types=1);

namespace AcmePhp\Tests\Unit\Output;

use AcmePhp\Exception\OutputException;
use AcmePhp\Output\Output;
use PHPUnit\Framework\TestCase;

final class OutputTest extends TestCase
{
    public function testToString(): void
    {
        $output = new Output("\x01\x08\xa9\x00");

        self::assertSame("\x01\x08\xa9\x00", $output->toString());
        self::assertSame("\x01\x08\xa9\x00", (string) $output);
        self::assertSame(4, $output->length());
    }

    public function testWriteToPath(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'acmephp');
        self::assertNotFalse($path);

        try {
            (new Output("\x00\xff"))->writeTo($path);
            self::assertSame("\x00\xff", file_get_contents($path));
        } finally {
            unlink($path);
        }
    }

    public function testWriteToStream(): void
    {
        $handle = fopen('php://memory', 'w+b');
        self::assertNotFalse($handle);
        fwrite($handle, 'pre:');

        (new Output('data'))->writeTo($handle);

        rewind($handle);
        self::assertSame('pre:data', stream_get_contents($handle));
    }

    public function testWriteToUnwritablePathThrows(): void
    {
        $this->expectException(OutputException::class);
        (new Output('x'))->writeTo('/nonexistent/acmephp/out.prg');
    }

    public function testWriteToReadOnlyStreamThrows(): void
    {
        $handle = fopen('php://memory', 'rb');
        self::assertNotFalse($handle);

        $this->expectException(OutputException::class);
        (new Output('x'))->writeTo($handle);
    }

    public function testClosedStreamThrows(): void
    {
        $handle = fopen('php://memory', 'w+b');
        self::assertNotFalse($handle);
        fclose($handle);

        $this->expectException(OutputException::class);
        (new Output('x'))->writeTo($handle);
    }

    public function testOutputEchoes(): void
    {
        $this->expectOutputString('echoed');
        (new Output('echoed'))->output();
    }
}
