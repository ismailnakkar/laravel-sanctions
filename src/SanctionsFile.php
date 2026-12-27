<?php

declare(strict_types=1);

namespace Sanctions;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Response;
use RuntimeException;
use XMLReader;

/** @internal The US sanctions list as its office publishes it. The file is large, so it is read piece by piece. */
final readonly class SanctionsFile
{
    /** The office's lasting address, which redirects to the file. */
    private const string URL = 'https://www.treasury.gov/ofac/downloads/sdn.xml';

    private const string ROOT = 'sdnList';

    /** The coin follows. It says nothing: an address is the same person's on every network of our kind. */
    private const string WALLET_TYPE = 'Digital Currency Address';

    private const string ADDRESS = '/\A0x[0-9a-f]{40}\z/';

    private const int CONNECT_TIMEOUT_SECONDS = 10;

    private const int TIMEOUT_SECONDS = 300;

    private const int MAX_REDIRECTS = 5;

    public function __construct(private Client $client) {}

    /**
     * The wallets of EVM networks, in lower case, each once.
     *
     * @return list<string>
     *
     * @throws ListRefused
     */
    public function addresses(): array
    {
        $path = tempnam(sys_get_temp_dir(), 'sanctions-');

        if ($path === false) {
            throw new RuntimeException('No temporary file could be made for the sanctions list.');
        }

        try {
            $this->download($path);

            return $this->read($path);
        } finally {
            unlink($path);
        }
    }

    private function download(string $path): void
    {
        try {
            $status = $this->client->get(self::URL, [
                'sink'            => $path,
                'connect_timeout' => self::CONNECT_TIMEOUT_SECONDS,
                'timeout'         => self::TIMEOUT_SECONDS,
                'allow_redirects' => ['max' => self::MAX_REDIRECTS, 'protocols' => ['https']],
                'http_errors'     => false,
            ])->getStatusCode();
        } catch (GuzzleException) {
            // Without the cause: the file lies behind an address with a token in it.
            throw new ListRefused('The sanctions list could not be downloaded.');
        }

        if ($status !== Response::HTTP_OK) {
            throw new ListRefused("The sanctions list could not be downloaded: HTTP {$status}.");
        }
    }

    /** @return list<string> */
    private function read(string $path): array
    {
        $before = libxml_use_internal_errors(true);

        try {
            $reader = XMLReader::fromUri($path, flags: LIBXML_NONET);
            $found = [];
            $type = '';
            $isWhole = false;

            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::ELEMENT && $reader->depth === 0 && $reader->localName !== self::ROOT) {
                    break;
                }

                if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'idType') {
                    $type = $reader->readString();
                }

                if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'idNumber' && str_starts_with($type, self::WALLET_TYPE)) {
                    // In lower case: a wrong checksum on the list must not keep anybody off ours.
                    $number = strtolower(trim($reader->readString()));
                    $found += preg_match(self::ADDRESS, $number) === 1 ? [$number => $number] : [];
                }

                $isWhole = $isWhole || ($reader->nodeType === XMLReader::END_ELEMENT && $reader->depth === 0);
            }

            $reader->close();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }

        return $isWhole ? array_values($found) : throw new ListRefused('The sanctions list was not whole.');
    }
}
