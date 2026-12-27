# Laravel Sanctions

Tells whether a crypto wallet is on the US sanctions list (the SDN list of OFAC), from a copy in your database that
updates itself. A US company may not pay a wallet on that list, nor take money from it.

```php
use Sanctions\Sanctions;
use Sanctions\Verdict;

if (Sanctions::verdictOn($wallet) === Verdict::clear) {
    // Pay it.
}
```

It covers the wallets of EVM networks (Ethereum, Polygon, BNB Smart Chain and the like: `0x` and 40 digits). It does not
look at names, countries, or wallets of other networks such as Tron and Bitcoin, nor at wallets that only did business
with a listed one.

## Install

PHP 8.4 and Laravel 13.39 or newer, with the scheduler running.

```bash
composer require ismailnakkar/laravel-sanctions
php artisan vendor:publish --tag=sanctions-migrations
php artisan migrate
php artisan sanctions:update
```

The last line reads the list at once. Without it, the scheduler does so within the hour.

## The answers

| `Verdict` | | |
|---|---|---|
| `clear` | The list does not name it | The only one that allows a payment |
| `listed` | The list names it | Pay nothing, and have a person look at it |
| `unknown` | There is no list, or it is older than seven days | Wait, and ask again later |

- Ask right before each payment, not when the wallet is added: the list changes several times a month.
- What is no address of an EVM network throws an `InvalidArgumentException`. The case of the letters does not matter, and
  a wrong checksum is not noticed: check that where the wallet is entered.
- `Sanctions::isUsable()` tells whether there is a list that is not too old, `Sanctions::readAt()` when it was read.
- For a query over many wallets, the table is the model `Sanctions\SanctionedAddress`. Its addresses are in lower case.

## With laravel-payouts and laravel-deposits

Neither package needs this one, as not every company is bound by US law. Both have an optional check that you link to it,
in a service provider's `boot()`. laravel-payouts then asks it before it sends USDT to a wallet, and laravel-deposits before
it credits USDT from one:

```php
use Payouts\Payouts;
use Payouts\SanctionsVerdict;

Payouts::sanctionsUsing(static fn (string $wallet): SanctionsVerdict => match (Sanctions::verdictOn($wallet)) {
    Verdict::clear   => SanctionsVerdict::clear,
    Verdict::listed  => SanctionsVerdict::listed,
    Verdict::unknown => SanctionsVerdict::unknown,
});
```

For laravel-deposits it is `Deposits\Deposits::sanctionsUsing()`, with `Deposits\Enums\SanctionsVerdict`.

## The update

`sanctions:update` reads the [official file](https://www.treasury.gov/ofac/downloads/sdn.xml), about 30 MB. The package
schedules it itself, on one server: every hour it looks whether the last list is about a day old, so a failed download is
tried again an hour later.

A new list is refused, and the old one stays, when the file is not whole, names no wallet, or names over a tenth fewer
than before. That is reported as `Sanctions\ListRefused`. If the list really became that much shorter, take it with
`php artisan sanctions:update --accept-shorter`.

To schedule it yourself, publish the config with `--tag=sanctions-config`, set `schedule` to `false`, and run
`sanctions:update --if-due` every hour.

## Testing your app

Tests start without a list, so every answer is `unknown`. Put one there; nothing is downloaded:

```php
Sanctions::replaceWith(['0x098b716b8aaf21512996dc57eb0615e2383e2f96']);
```

That one is listed then, and every other wallet is clear.

## Development

`composer check` runs Pint, PHPStan and the tests, which need a MariaDB database `testing_sanctions`.

## License

MIT, see [LICENSE](LICENSE).
