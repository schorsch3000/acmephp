<?php

declare(strict_types=1);

namespace AcmePhp\Tests\Unit\Source;

use AcmePhp\Exception\SourceException;
use AcmePhp\Source\Source;
use AcmePhp\Source\SourceOrigin;
use PHPUnit\Framework\TestCase;

final class SourceTest extends TestCase
{
    public function testTextAndBinary(): void
    {
        self::assertSame("lda #0\n", Source::text("lda #0\n")->contents());
        self::assertSame("\x00\xff", Source::binary("\x00\xff")->contents());
        self::assertSame(SourceOrigin::Text, Source::text('')->origin());
        self::assertSame(SourceOrigin::Binary, Source::binary('')->origin());
    }

    public function testPathIsReadLazilyAndOnlyOnce(): void
    {
        $path = $this->tempFile('first');
        $source = Source::path($path);
        file_put_contents($path, 'second');

        self::assertSame('second', $source->contents());

        file_put_contents($path, 'third');
        self::assertSame('second', $source->contents());
        self::assertSame(SourceOrigin::Path, $source->origin());
    }

    public function testMissingPathThrowsOnRead(): void
    {
        $source = Source::path('/nonexistent/acmephp/file.a');

        $this->expectException(SourceException::class);
        $source->contents();
    }

    public function testEmptyPathIsRejected(): void
    {
        $this->expectException(SourceException::class);
        Source::path('');
    }

    public function testHandleIsReadFromCurrentPositionOnce(): void
    {
        $handle = $this->memoryStream('skip:payload');
        fseek($handle, 5);
        $source = Source::handle($handle);

        self::assertSame('payload', $source->contents());
        self::assertSame('payload', $source->contents());
        self::assertSame(SourceOrigin::Handle, $source->origin());
        self::assertTrue(is_resource($handle), 'handle must not be closed');
    }

    public function testNonSeekablePipeWorks(): void
    {
        $handle = popen('printf pipedata', 'r');
        self::assertNotFalse($handle);
        $source = Source::handle($handle);

        self::assertSame('pipedata', $source->contents());
        self::assertSame('pipedata', $source->contents());
        pclose($handle);
    }

    public function testHandleClosedBeforeReadThrows(): void
    {
        $handle = $this->memoryStream('x');
        $source = Source::handle($handle);
        fclose($handle);

        $this->expectException(SourceException::class);
        $source->contents();
    }

    public function testClosedHandleIsRejected(): void
    {
        $handle = $this->memoryStream('x');
        fclose($handle);

        $this->expectException(SourceException::class);
        Source::handle($handle);
    }

    public function testDescribe(): void
    {
        self::assertSame('file "a/b.a"', Source::path('a/b.a')->describe());
        self::assertSame('text', Source::text('')->describe());
        self::assertSame('binary data', Source::binary('')->describe());
        self::assertSame('stream', Source::handle($this->memoryStream(''))->describe());
    }

    /**
     * @return resource
     */
    private function memoryStream(string $contents): mixed
    {
        $handle = fopen('php://memory', 'w+b');
        self::assertNotFalse($handle);
        fwrite($handle, $contents);
        rewind($handle);

        return $handle;
    }

    private function tempFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'acmephp');
        self::assertNotFalse($path);
        file_put_contents($path, $contents);
        register_shutdown_function(static fn (): bool => @unlink($path));

        return $path;
    }
}
