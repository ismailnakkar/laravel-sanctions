<?php

declare(strict_types=1);

namespace Sanctions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** The wallets of the US sanctions list, as they were read last. */
final class Sanctions
{
    public const int MAX_AGE_DAYS = 7;

    private const int UPDATE_AFTER_HOURS = 23;

    /** A list that lost more than this is more likely broken than true. */
    private const int MAX_LOSS_PERCENT = 10;

    private const string ADDRESS = '/\A0x[0-9a-f]{40}\z/';

    /**
     * Ask right before each payment, and pay only one that is clear. The network does not matter: the same address belongs
     * to the same person on every EVM network. Its case does not either.
     *
     * @throws InvalidArgumentException for what is no address of an EVM network
     */
    public static function verdictOn(string $address): Verdict
    {
        $address = strtolower($address);

        if (preg_match(self::ADDRESS, $address) !== 1) {
            throw new InvalidArgumentException("'{$address}' is no address of an EVM network.");
        }

        return match (true) {
            // First: an old list still names whom it names. It locks, as a caller's older transaction would not see a new name.
            SanctionedAddress::query()->where('address', $address)->sharedLock()->value('address') !== null => Verdict::listed,
            self::isUsable()                                                                                => Verdict::clear,
            default                                                                                         => Verdict::unknown,
        };
    }

    /** Whether there is a list that is not too old. Without one, nobody is clear. */
    public static function isUsable(): bool
    {
        return self::wasReadSince(now()->toImmutable()->subDays(self::MAX_AGE_DAYS));
    }

    /** Null while no list was ever read. */
    public static function readAt(): ?CarbonImmutable
    {
        // Never from a replica, which can lag behind the list that was just read.
        return SanctionedAddress::onWriteConnection()->latest('read_at')->first()?->read_at;
    }

    /** @internal */
    public static function isDue(): bool
    {
        return ! self::wasReadSince(now()->toImmutable()->subHours(self::UPDATE_AFTER_HOURS));
    }

    /**
     * Takes a new list in place of the old one. The command does this: call it yourself only in a test.
     *
     * @param  list<string>  $addresses
     * @param  bool  $acceptShorter  a person looked at a list that was refused for being much shorter
     * @return int how many it names now
     *
     * @throws ListRefused
     */
    public static function replaceWith(array $addresses, bool $acceptShorter = false): int
    {
        $new = array_values(array_unique(array_map(strtolower(...), $addresses)));

        if ($new === []) {
            throw new ListRefused('The new sanctions list names no wallet.');
        }

        if (! array_all($new, static fn (string $address): bool => preg_match(self::ADDRESS, $address) === 1)) {
            throw new InvalidArgumentException('The new sanctions list has an entry that is no address of an EVM network.');
        }

        return DB::transaction(static function () use ($new, $acceptShorter): int {
            $old = SanctionedAddress::query()->count();

            if (! $acceptShorter && count($new) * 100 < $old * (100 - self::MAX_LOSS_PERCENT)) {
                throw new ListRefused('The new sanctions list names ' . count($new) . " wallets, the one before {$old}. Look at it, then run sanctions:update --accept-shorter.");
            }

            $readAt = now();
            SanctionedAddress::query()->upsert(
                array_map(static fn (string $address): array => ['address' => $address, 'read_at' => $readAt], $new),
                ['address'],
                ['read_at'],
            );
            SanctionedAddress::query()->whereNotIn('address', $new)->delete();

            return count($new);
        });
    }

    private static function wasReadSince(CarbonImmutable $time): bool
    {
        return self::readAt()?->gte($time) ?? false;
    }
}
