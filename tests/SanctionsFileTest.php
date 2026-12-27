<?php

declare(strict_types=1);

namespace Sanctions\Tests;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Sanctions\ListRefused;
use Sanctions\SanctionsFile;
use Throwable;

final class SanctionsFileTest extends TestCase
{
    private MockHandler $server;

    /** What an unrelated parser found in it. Some stand there twice, or in mixed case. */
    public function test_it_finds_every_wallet_of_an_evm_network_once(): void
    {
        $addresses = $this->read(new Response(200, [], (string)file_get_contents(self::FILE)));
        sort($addresses);

        $this->assertSame([
            '0x08723392ed15743cc38513c4925f5e6be5c17243',
            '0x0931ca4d13bb4ba75d9b7132ab690265d749a5e7',
            '0x098b716b8aaf21512996dc57eb0615e2383e2f96',
            '0x35fb6f6db4fb05e6a4ce86f2c93691425626d4b1',
            '0x3cffd56b47b7b41c56258d9c7731abadc360e073',
            '0x3e37627deaa754090fbfbb8bd226c1ce66d255e9',
            '0x53b6936513e738f44fb50d2b9476730c0ab3bfc1',
            '0x983a81ca6fb1e441266d2fbcb7d8e530ac2e05a2',
            '0xa0e1c89ef1a489c9c7de96311ed5ce5d32c20e4b',
            '0xf7b31119c2682c88d88d455dbb9d5932c65cf1be',
        ], $addresses);
    }

    public function test_an_address_counts_whatever_its_coin_its_case_or_the_space_around_it(): void
    {
        $file = $this->file(
            $this->id('Digital Currency Address - A NEW COIN', "\n  0x" . str_repeat('aB', 20) . ' '),
            $this->id('Digital Currency Address - TRX', 'TJCSJV2Lo2nJJKfEj5hRXmQ7DEANMRJnbd'),
            $this->id('Digital Currency Address - A LONGER KIND', '0x' . str_repeat('1', 64)),
            $this->id('Passport', '0x' . str_repeat('2', 40)),
        );

        $this->assertSame(['0x' . str_repeat('ab', 20)], $this->read(new Response(200, [], $file)));
    }

    #[DataProvider('unusable')]
    public function test_a_file_that_is_not_whole_is_refused(Response $response): void
    {
        $this->expectException(ListRefused::class);

        $this->read($response);
    }

    /** @return iterable<string, array{Response}> */
    public static function unusable(): iterable
    {
        $file = (string)file_get_contents(self::FILE);

        yield 'cut off' => [new Response(200, [], substr($file, 0, -200))];
        yield 'cut off before its last tag' => [new Response(200, [], str_replace('</sdnList>', '', $file))];
        yield 'empty' => [new Response(200)];
        yield 'a web page' => [new Response(200, [], '<html><body><p>Down for maintenance</p></body></html>')];
        yield 'an error' => [new Response(503, [], $file)];
    }

    public function test_it_follows_the_official_address_to_where_the_file_lies_but_only_encrypted(): void
    {
        $moved = static fn (string $to): Response => new Response(302, ['Location' => $to]);

        $this->assertCount(10, $this->read($moved('https://files.example/sdn.xml?token=secret'), new Response(200, [], (string)file_get_contents(self::FILE))));
        $this->assertSame('https://files.example/sdn.xml?token=secret', (string)$this->server->getLastRequest()?->getUri());

        $this->expectException(ListRefused::class);
        $this->read($moved('http://files.example/sdn.xml'), new Response(200, [], (string)file_get_contents(self::FILE)));
    }

    public function test_a_failed_download_tells_no_address_with_a_token_and_leaves_no_file_behind(): void
    {
        $before = $this->temporaryFiles();
        $this->read(new Response(200, [], (string)file_get_contents(self::FILE)));

        try {
            $this->read(
                new Response(302, ['Location' => 'https://files.example/sdn.xml?token=secret']),
                new ConnectException('cURL error 7 for https://files.example/sdn.xml?token=secret', new Request('GET', 'https://files.example/sdn.xml?token=secret')),
            );
            $this->fail('It was read.');
        } catch (ListRefused $e) {
            $this->assertStringNotContainsString('secret', (string)$e);
            $this->assertNull($e->getPrevious());
        }

        $this->assertSame($before, $this->temporaryFiles());
    }

    /** @return list<string> */
    private function read(Response|Throwable ...$answers): array
    {
        $this->server = $this->serve(...$answers);

        return app(SanctionsFile::class)->addresses();
    }

    private function file(string ...$ids): string
    {
        return '<?xml version="1.0" standalone="yes"?><sdnList xmlns="https://sanctionslistservice.ofac.treas.gov/api/PublicationPreview/exports/XML">'
            . '<sdnEntry><uid>1</uid><idList>' . implode('', $ids) . '</idList></sdnEntry></sdnList>';
    }

    private function id(string $type, string $number): string
    {
        return "<id><uid>1</uid><idType>{$type}</idType><idNumber>{$number}</idNumber></id>";
    }

    /** @return list<string> */
    private function temporaryFiles(): array
    {
        return glob(sys_get_temp_dir() . '/sanctions-*') ?: [];
    }
}
