<?php

declare(strict_types=1);

namespace App\Application\Ai;

final readonly class AiAnswer
{
    /**
     * @param array<mixed> $data the decoded JSON answer
     */
    public function __construct(
        public AiProvider $provider,
        public array $data,
    ) {
    }
}
