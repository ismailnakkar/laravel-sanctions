<?php

declare(strict_types=1);

namespace Sanctions\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Sanctions\ListRefused;
use Sanctions\Sanctions;
use Sanctions\SanctionsFile;

#[Signature('sanctions:update {--if-due : Only when the last list is about a day old} {--accept-shorter : Take a list that names far fewer wallets, once you know why}')]
#[Description('Read the US sanctions list and keep its wallets')]
final class UpdateSanctions extends Command
{
    public function handle(SanctionsFile $file): int
    {
        if ($this->option('if-due') && ! Sanctions::isDue()) {
            return self::SUCCESS;
        }

        try {
            $count = Sanctions::replaceWith($file->addresses(), (bool)$this->option('accept-shorter'));
        } catch (ListRefused $e) {
            // Nobody reads what a scheduled command prints.
            report($e);
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("The list names {$count} wallets.");

        return self::SUCCESS;
    }
}
