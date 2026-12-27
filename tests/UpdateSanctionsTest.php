<?php

declare(strict_types=1);

namespace Sanctions\Tests;

use GuzzleHttp\Psr7\Response;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\PendingCommand;
use Sanctions\ListRefused;
use Sanctions\SanctionedAddress;
use Sanctions\Sanctions;

final class UpdateSanctionsTest extends TestCase
{
    public function test_it_reads_the_official_file_and_keeps_its_wallets(): void
    {
        $server = $this->serve($this->file());

        $this->command('sanctions:update')->expectsOutputToContain('The list names 10 wallets.')->assertSuccessful();

        $this->assertSame('https://www.treasury.gov/ofac/downloads/sdn.xml', (string)$server->getLastRequest()?->getUri());
        $this->assertSame(10, SanctionedAddress::query()->count());
    }

    public function test_a_list_that_is_refused_is_reported_and_the_old_one_stays(): void
    {
        Exceptions::fake();
        Sanctions::replaceWith($this->wallets(20));
        $this->serve($this->file());

        $this->command('sanctions:update')->assertFailed();

        Exceptions::assertReported(ListRefused::class);
        $this->assertSame(20, SanctionedAddress::query()->count());
    }

    public function test_a_person_can_accept_a_much_shorter_list(): void
    {
        Sanctions::replaceWith($this->wallets(20));
        $this->serve($this->file());

        $this->command('sanctions:update --accept-shorter')->assertSuccessful();

        $this->assertSame(10, SanctionedAddress::query()->count());
    }

    public function test_the_hourly_run_reads_the_list_once_a_day(): void
    {
        $this->travelTo('2026-12-23 12:00:30');
        $server = $this->serve($this->file(), $this->file());

        $this->command('sanctions:update --if-due')->assertSuccessful();
        $this->assertCount(1, $server);

        $this->travelTo('2026-12-24 11:00:00');
        $this->command('sanctions:update --if-due')->assertSuccessful();
        $this->assertCount(1, $server);

        $this->travelTo('2026-12-24 12:00:00');
        $this->command('sanctions:update --if-due')->assertSuccessful();
        $this->assertCount(0, $server);
        $this->assertSame('2026-12-24 12:00:00', Sanctions::readAt()?->toDateTimeString());
    }

    public function test_a_failed_download_is_tried_again_an_hour_later(): void
    {
        Exceptions::fake();
        $this->serve(new Response(503), $this->file());

        $this->command('sanctions:update --if-due')->assertFailed();
        $this->assertFalse(Sanctions::isUsable());

        $this->travel(1)->hours();
        $this->command('sanctions:update --if-due')->assertSuccessful();
        $this->assertTrue(Sanctions::isUsable());
    }

    public function test_it_runs_every_hour_on_one_server(): void
    {
        [$event] = $this->scheduled();

        $this->assertStringContainsString('--if-due', (string)$event->command);
        $this->assertSame(['0 * * * *', true, 60, true, true], [$event->expression, $event->withoutOverlapping, $event->expiresAt, $event->runInBackground, $event->onOneServer]);
    }

    public function test_an_app_can_schedule_it_itself(): void
    {
        config(['sanctions.schedule' => false]);

        $this->assertSame([], $this->scheduled());
    }

    private function file(): Response
    {
        return new Response(200, [], (string)file_get_contents(self::FILE));
    }

    /** @return list<Event> */
    private function scheduled(): array
    {
        app()->forgetInstance(Schedule::class);

        return array_values(array_filter(
            app(Schedule::class)->events(),
            static fn (Event $event): bool => str_contains((string)$event->command, 'sanctions:update'),
        ));
    }

    private function command(string $command): PendingCommand
    {
        $pending = $this->artisan($command);
        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }
}
