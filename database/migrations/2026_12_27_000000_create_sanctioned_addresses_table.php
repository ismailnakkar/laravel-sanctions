<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sanctioned_addresses', function (Blueprint $table): void {
            $table->id();
            // Lower case, 0x and 40 digits.
            $table->char('address', 42)->unique();
            // The last time the list named it.
            $table->dateTime('read_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sanctioned_addresses');
    }
};
