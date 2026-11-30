<?php

declare(strict_types=1);

namespace App\Application\Ai;

use App\Application\UserError;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * A way to reach a model: its API with a key, or a command-line tool signed in to a subscription.
 */
#[AutoconfigureTag(self::TAG)]
interface AiClient
{
    public const string TAG = 'app.ai_client';

    public function provider(): AiProvider;

    /**
     * @return array<mixed> the answer, decoded from JSON
     *
     * @throws UserError when the model cannot be reached or does not answer usefully
     */
    public function ask(AiRequest $request, AiCredentials $credentials): array;
}
