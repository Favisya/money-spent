<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Application\Ai\AiClient;
use App\Application\Ai\AiCredentials;
use App\Application\Ai\AiProvider;
use App\Application\Ai\AiRequest;

/**
 * Stands in for Claude in tests: answers each kind of request with a prepared answer and remembers what it was asked.
 */
final class FakeAiClient implements AiClient
{
    /** @var array<string, array<mixed>> answers by request name */
    public array $answers = [
        'receipt' => [
            'store'    => 'SAS',
            'date'     => '2026-11-09',
            'currency' => 'AMD',
            'total'    => '3850',
            'items'    => [
                [
                    'name'       => 'Молоко',
                    'quantity'   => '2',
                    'unit'       => 'pcs',
                    'unit_price' => '600',
                    'amount'     => '1200',
                    'product'    => 'молоко',
                    'group'      => 'dairy',
                ],
                [
                    'name'       => 'Яблоки',
                    'quantity'   => '1.5',
                    'unit'       => 'kg',
                    'unit_price' => '900',
                    'amount'     => '',
                    'product'    => 'яблоки',
                    'group'      => 'fruit',
                ],
                [
                    'name'       => 'Хлеб',
                    'quantity'   => '1',
                    'unit'       => 'pcs',
                    'unit_price' => '',
                    'amount'     => '1400',
                    'product'    => 'хлеб',
                    'group'      => 'bakery',
                ],
            ],
        ],
    ];

    /** @var list<AiRequest> */
    public array $requests = [];

    public ?AiCredentials $lastCredentials = null;

    public function provider(): AiProvider
    {
        return AiProvider::Claude;
    }

    public function ask(AiRequest $request, AiCredentials $credentials): array
    {
        $this->requests[]      = $request;
        $this->lastCredentials = $credentials;

        return $this->answers[$request->name] ?? [];
    }

    public function lastRequest(): ?AiRequest
    {
        return $this->requests[array_key_last($this->requests) ?? -1] ?? null;
    }
}
