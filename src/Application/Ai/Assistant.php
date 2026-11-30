<?php

declare(strict_types=1);

namespace App\Application\Ai;

use App\Application\UserError;

/**
 * Asks the model chosen in the AI settings, with its key when it needs one.
 */
final readonly class Assistant
{
    public function __construct(
        private AiSettings $settings,
        private AiClients $clients,
    ) {
    }

    public function isReady(): bool
    {
        return $this->settings->isReady($this->settings->provider());
    }

    public function ask(AiRequest $request): AiAnswer
    {
        $provider    = $this->settings->provider();
        $credentials = $this->settings->credentials($provider)
            ?? throw new UserError('Сначала добавь API-ключ в настройках ИИ.');

        return new AiAnswer($provider, $this->clients->for($provider)->ask($request, $credentials));
    }
}
