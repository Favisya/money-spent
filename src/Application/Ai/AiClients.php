<?php

declare(strict_types=1);

namespace App\Application\Ai;

use LogicException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class AiClients
{
    /**
     * @param iterable<AiClient> $clients
     */
    public function __construct(
        #[AutowireIterator(AiClient::TAG)]
        private iterable $clients,
    ) {
    }

    public function for(AiProvider $provider): AiClient
    {
        foreach ($this->clients as $client) {
            if ($client->provider() === $provider) {
                return $client;
            }
        }

        throw new LogicException(sprintf('No AI client for "%s".', $provider->value));
    }
}
