<?php

declare(strict_types=1);

namespace App\Application\Ai;

/**
 * One question to a model: instructions, the question itself, optional photos, and the JSON schema of the answer.
 */
final readonly class AiRequest
{
    /**
     * @param string               $name   a short schema name, latin letters and underscores
     * @param array<string, mixed> $schema JSON schema the answer must follow; every field required, no extras
     * @param list<AiImage>        $images
     */
    public function __construct(
        public string $name,
        public string $instructions,
        public string $text,
        public array $schema,
        public array $images = [],
    ) {
    }
}
