<?php

declare(strict_types=1);

namespace AcmePhp\Tests\Unit\Source;

use AcmePhp\Source\Source;
use AcmePhp\Source\SourceKind;
use AcmePhp\Source\SourceRegistry;
use AcmePhp\Source\SourceRequest;
use AcmePhp\Source\SourceResolver;
use PHPUnit\Framework\TestCase;

final class SourceRegistryTest extends TestCase
{
    public function testConfiguredSourcesWinOverResolvers(): void
    {
        $configured = Source::text('configured');
        $resolver = new RecordingResolver(['main.a' => Source::text('resolved')]);
        $registry = new SourceRegistry(['main.a' => $configured], [], [$resolver]);

        self::assertSame($configured, $registry->find('main.a', false, SourceKind::Text, null));
        self::assertSame([], $resolver->requests);
    }

    public function testLibraryAndPlainNamesAreSeparate(): void
    {
        $plain = Source::text('plain');
        $library = Source::text('library');
        $registry = new SourceRegistry(['x.a' => $plain], ['x.a' => $library], []);

        self::assertSame($plain, $registry->find('x.a', false, SourceKind::Text, null));
        self::assertSame($library, $registry->find('x.a', true, SourceKind::Text, null));
        self::assertSame(['x.a' => $plain, '<x.a>' => $library], $registry->bound());
    }

    public function testResolverIsAskedOncePerNameAndGetsContext(): void
    {
        $main = Source::text('main');
        $font = Source::binary('font');
        $resolver = new RecordingResolver(['font.bin' => $font]);
        $registry = new SourceRegistry(['main.a' => $main], [], [$resolver]);

        $registry->find('main.a', false, SourceKind::Text, null);
        self::assertSame($font, $registry->find('font.bin', false, SourceKind::Binary, 'main.a'));
        self::assertSame($font, $registry->find('font.bin', false, SourceKind::Binary, 'main.a'));

        self::assertCount(1, $resolver->requests);
        $request = $resolver->requests[0];
        self::assertSame('font.bin', $request->name);
        self::assertFalse($request->isLibrary);
        self::assertSame(SourceKind::Binary, $request->kind);
        self::assertSame('main.a', $request->requestedBy);
        self::assertSame(['main.a' => $main], $request->bound);
    }

    public function testMissesAreCachedToo(): void
    {
        $resolver = new RecordingResolver([]);
        $registry = new SourceRegistry([], [], [$resolver]);

        self::assertNull($registry->find('nope.a', false, SourceKind::Text, null));
        self::assertNull($registry->find('nope.a', false, SourceKind::Text, null));
        self::assertCount(1, $resolver->requests);
    }

    public function testResolversAreAskedInOrderFirstAnswerWins(): void
    {
        $first = new RecordingResolver([]);
        $second = new RecordingResolver(['a.a' => $expected = Source::text('second')]);
        $third = new RecordingResolver(['a.a' => Source::text('third')]);
        $registry = new SourceRegistry([], [], [$first, $second, $third]);

        self::assertSame($expected, $registry->find('a.a', false, SourceKind::Text, null));
        self::assertCount(1, $first->requests);
        self::assertCount(1, $second->requests);
        self::assertSame([], $third->requests);
    }

    public function testKey(): void
    {
        self::assertSame('a.a', SourceRegistry::key('a.a', false));
        self::assertSame('<a.a>', SourceRegistry::key('a.a', true));
    }
}

final class RecordingResolver implements SourceResolver
{
    /**
     * @var array<string, Source>
     * @readonly
     */
    private array $known;
    /** @var list<SourceRequest> */
    public array $requests = [];

    /**
     * @param array<string, Source> $known
     */
    public function __construct(array $known)
    {
        $this->known = $known;
    }

    public function resolve(SourceRequest $request): ?Source
    {
        $this->requests[] = $request;

        return $this->known[$request->name] ?? null;
    }
}
