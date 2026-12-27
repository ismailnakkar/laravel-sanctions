<?php

declare(strict_types=1);

namespace Sanctions;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * An address that the list names, in lower case. Read it, for a query over many wallets: only Sanctions writes it.
 *
 * @property-read int $id
 * @property-read string $address
 * @property-read CarbonImmutable $read_at the last time the list named it
 */
#[Table('sanctioned_addresses')]
#[Fillable(['address', 'read_at'])]
final class SanctionedAddress extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['read_at' => 'immutable_datetime'];
    }
}
