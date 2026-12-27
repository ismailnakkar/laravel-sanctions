<?php

declare(strict_types=1);

namespace Sanctions\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\TestCase as Testbench;
use Psr\Http\Message\ResponseInterface;
use Sanctions\SanctionsFile;
use Sanctions\SanctionsServiceProvider;
use Throwable;

use function Orchestra\Testbench\load_migration_paths;

abstract class TestCase extends Testbench
{
    use RefreshDatabase;

    /** Five entries of the real file, which name ten wallets. */
    protected const string FILE = __DIR__ . '/Fixtures/sdn.xml';

    protected function setUp(): void
    {
        parent::setUp();

        // As the strictest app runs: a lazy load, a missing attribute or a discarded one throws.
        Model::shouldBeStrict();
        $this->serve();
    }

    protected function getPackageProviders($app): array
    {
        return [SanctionsServiceProvider::class];
    }

    protected function defineDatabaseMigrations(): void
    {
        load_migration_paths(app(), [__DIR__ . '/../database/migrations']);
    }

    /** What the office answers, one request after the other. A request beyond them fails the test. */
    protected function serve(ResponseInterface|Throwable ...$answers): MockHandler
    {
        $server = new MockHandler(array_values($answers));
        app()->instance(SanctionsFile::class, new SanctionsFile(new Client(['handler' => HandlerStack::create($server)])));

        return $server;
    }

    /** @return list<string> */
    protected function wallets(int $count): array
    {
        return array_map($this->wallet(...), range(1, $count));
    }

    protected function wallet(int $number): string
    {
        return '0x' . str_pad((string)$number, 40, '0', STR_PAD_LEFT);
    }
}
