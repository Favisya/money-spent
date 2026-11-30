<?php

declare(strict_types=1);

namespace App\Application\Purchase;

use App\Application\Ai\AiImage;
use App\Application\Ai\AiProvider;

/**
 * A receipt about to be stored for review: recognized by a model or started empty by hand.
 */
final readonly class ReceiptDraft
{
    /**
     * @param list<AiImage> $images
     */
    public function __construct(
        public ReceiptSource $source,
        public ?AiProvider $provider,
        public ReceiptContent $content,
        public ?string $sourceText = null,
        public array $images = [],
    ) {
    }
}
