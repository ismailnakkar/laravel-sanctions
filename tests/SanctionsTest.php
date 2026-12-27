<?php

declare(strict_types=1);

namespace Sanctions\Tests;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use Sanctions\ListRefused;
use Sanctions\SanctionedAddress;
use Sanctions\Sanctions;
use Sanctions\Verdict;

final class SanctionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-23 12:00:00');
    }

    public function test_it_tells_who_is_on_the_list(): void
    {
        $this->assertSame(20, Sanctions::replaceWith($this->wallets(20)));

        $this->assertSame(Verdict::listed, Sanctions::verdictOn($this->wallet(20)));
        $this->assertSame(Verdict::clear, Sanctions::verdictOn($this->wallet(21)));
        $this->assertSame('2026-12-23 12:00:00', Sanctions::readAt()?->toDateTimeString());
    }

    public function test_the_case_of_an_address_does_not_matter(): void
    {
        Sanctions::replaceWith(['0x' . str_repeat('aB', 20)]);

        $this->assertSame(Verdict::listed, Sanctions::verdictOn('0x' . str_repeat('ab', 20)));
        $this->assertSame(Verdict::listed, Sanctions::verdictOn('0X' . str_repeat('AB', 20)));
    }

    public function test_it_never_reads_a_replica(): void
    {
        Sanctions::replaceWith($this->wallets(1));
        DB::connection()->setReadPdo(static fn () => self::fail('It read a replica.'));

        $this->assertSame(Verdict::listed, Sanctions::verdictOn($this->wallet(1)));
        $this->assertSame(Verdict::clear, Sanctions::verdictOn($this->wallet(2)));
    }

    #[TestWith([''])]
    #[TestWith(['0x12'])]
    #[TestWith(['TJCSJV2Lo2nJJKfEj5hRXmQ7DEANMRJnbd'])]
    #[TestWith([' 0x0000000000000000000000000000000000000001'])]
    #[TestWith(["0x0000000000000000000000000000000000000001\n"])]
    public function test_what_is_no_address_is_never_called_clear(string $address): void
    {
        Sanctions::replaceWith($this->wallets(20));

        $this->expectException(InvalidArgumentException::class);
        Sanctions::verdictOn($address);
    }

    public function test_without_a_list_nobody_is_clear(): void
    {
        $this->assertNull(Sanctions::readAt());
        $this->assertFalse(Sanctions::isUsable());
        $this->assertSame(Verdict::unknown, Sanctions::verdictOn($this->wallet(1)));
    }

    public function test_with_a_list_older_than_seven_days_nobody_is_clear_but_who_was_listed_still_is(): void
    {
        Sanctions::replaceWith($this->wallets(20));

        $this->travelTo('2026-12-30 12:00:00');
        $this->assertTrue(Sanctions::isUsable());
        $this->assertSame(Verdict::clear, Sanctions::verdictOn($this->wallet(21)));

        $this->travelTo('2026-12-30 12:00:01');
        $this->assertFalse(Sanctions::isUsable());
        $this->assertSame(Verdict::unknown, Sanctions::verdictOn($this->wallet(21)));
        $this->assertSame(Verdict::listed, Sanctions::verdictOn($this->wallet(20)));
    }

    public function test_a_new_list_takes_the_place_of_the_old_one(): void
    {
        Sanctions::replaceWith($this->wallets(20));
        $this->travelTo('2026-12-24 12:00:00');

        // One gone, two new.
        Sanctions::replaceWith(array_slice($this->wallets(22), 1));

        $this->assertSame(Verdict::clear, Sanctions::verdictOn($this->wallet(1)));
        $this->assertSame(Verdict::listed, Sanctions::verdictOn($this->wallet(22)));
        $this->assertSame(21, SanctionedAddress::query()->count());
        $this->assertSame(['2026-12-24 12:00:00'], DB::table('sanctioned_addresses')->distinct()->pluck('read_at')->all());
    }

    public function test_an_empty_list_is_refused_and_the_old_one_stays(): void
    {
        $this->assertThrows(static fn () => Sanctions::replaceWith([]), ListRefused::class);

        Sanctions::replaceWith($this->wallets(20));
        $this->travelTo('2026-12-24 12:00:00');

        $this->assertThrows(static fn () => Sanctions::replaceWith([], acceptShorter: true), ListRefused::class);
        $this->assertSame(20, SanctionedAddress::query()->count());
        $this->assertSame('2026-12-23 12:00:00', Sanctions::readAt()?->toDateTimeString());
    }

    public function test_a_list_with_an_entry_that_could_never_match_is_refused(): void
    {
        Sanctions::replaceWith($this->wallets(20));

        $this->assertThrows(fn () => Sanctions::replaceWith([...$this->wallets(20), '0x12']), InvalidArgumentException::class);
        $this->assertSame(20, SanctionedAddress::query()->count());
    }

    public function test_a_list_more_than_a_tenth_shorter_is_refused_until_a_person_accepts_it(): void
    {
        Sanctions::replaceWith($this->wallets(20));
        $this->travelTo('2026-12-24 12:00:00');

        $this->assertThrows(fn () => Sanctions::replaceWith($this->wallets(17)), ListRefused::class);
        $this->assertSame(20, SanctionedAddress::query()->count());
        $this->assertSame('2026-12-23 12:00:00', Sanctions::readAt()?->toDateTimeString());

        Sanctions::replaceWith($this->wallets(17), acceptShorter: true);
        $this->assertSame(17, SanctionedAddress::query()->count());
    }

    public function test_a_list_a_tenth_shorter_is_taken_and_a_repeated_wallet_does_not_make_it_longer(): void
    {
        Sanctions::replaceWith($this->wallets(20));
        Sanctions::replaceWith($this->wallets(18));
        $this->assertSame(18, SanctionedAddress::query()->count());

        $this->expectException(ListRefused::class);
        Sanctions::replaceWith([...$this->wallets(9), ...$this->wallets(9)]);
    }
}
