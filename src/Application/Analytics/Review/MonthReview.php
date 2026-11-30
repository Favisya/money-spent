<?php

declare(strict_types=1);

namespace App\Application\Analytics\Review;

use App\Application\Ai\AiProvider;
use DateTimeImmutable;

/**
 * A short written review of a month: what happened and what could be cut.
 */
final readonly class MonthReview
{
    public const int MAX_POINTS = 8;
    public const int MAX_LENGTH = 1500;

    /**
     * @param list<string> $points
     */
    public function __construct(
        public string $summary,
        public array $points,
        public ?AiProvider $provider,
        public DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?AiProvider $provider, DateTimeImmutable $createdAt): self
    {
        $points = [];

        foreach (is_array($data['points'] ?? null) ? $data['points'] : [] as $point) {
            if (is_string($point) && trim($point) !== '') {
                $points[] = mb_substr(trim($point), 0, self::MAX_LENGTH);
            }
        }

        $summary = is_string($data['summary'] ?? null) ? trim($data['summary']) : '';

        return new self(
            mb_substr($summary, 0, self::MAX_LENGTH),
            array_slice($points, 0, self::MAX_POINTS),
            $provider,
            $createdAt,
        );
    }

    /**
     * @return array{summary: string, points: list<string>}
     */
    public function toArray(): array
    {
        return ['summary' => $this->summary, 'points' => $this->points];
    }

    public function isEmpty(): bool
    {
        return $this->summary === '' && $this->points === [];
    }
}
