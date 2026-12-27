<?php

declare(strict_types=1);

namespace Sanctions\Tests;

use Orchestra\Testbench\Attributes\ResetRefreshDatabaseState;
use Orchestra\Testbench\Attributes\WithConfig;
use Sanctions\Sanctions;
use Sanctions\Verdict;

/** Laravel's default test database, which an app's own tests may use. */
#[ResetRefreshDatabaseState]
#[WithConfig('database.default', 'sqlite')]
#[WithConfig('database.connections.sqlite.database', ':memory:')]
final class SqliteTest extends TestCase
{
    public function test_a_list_is_kept_and_asked(): void
    {
        Sanctions::replaceWith($this->wallets(2));
        Sanctions::replaceWith([$this->wallet(2), $this->wallet(3)]);

        $this->assertSame(Verdict::clear, Sanctions::verdictOn($this->wallet(1)));
        $this->assertSame(Verdict::listed, Sanctions::verdictOn($this->wallet(3)));
    }
}
