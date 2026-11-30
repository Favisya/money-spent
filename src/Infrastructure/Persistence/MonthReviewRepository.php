<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ai\AiProvider;
use App\Application\Analytics\Review\MonthReview;
use App\Application\Report\MonthPeriod;
use Doctrine\DBAL\Connection;
use JsonException;

/**
 * The latest AI review of each month, per page language.
 */
final readonly class MonthReviewRepository
{
    private const int DEPTH = 8;

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function find(MonthPeriod $month, string $locale): ?MonthReview
    {
        $row = $this->connection->createQueryBuilder()
            ->select('provider', 'review', 'created_at')
            ->from('month_review')
            ->where('month = :month')
            ->andWhere('locale = :locale')
            ->setParameter('month', $month->key())
            ->setParameter('locale', $locale)
            ->executeQuery()
            ->fetchAssociative();

        if ($row === false) {
            return null;
        }

        try {
            $review = json_decode(Row::string($row, 'review'), true, self::DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($review)) {
            return null;
        }

        return MonthReview::fromArray(
            $review,
            AiProvider::tryFrom(Row::string($row, 'provider')),
            Row::date($row, 'created_at'),
        );
    }

    public function save(MonthPeriod $month, string $locale, MonthReview $review): void
    {
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO month_review (month, locale, provider, review) VALUES (:month, :locale, :provider, :review)
                ON CONFLICT (month, locale) DO UPDATE
                    SET provider = EXCLUDED.provider, review = EXCLUDED.review, created_at = now()
                SQL,
            [
                'month'    => $month->key(),
                'locale'   => $locale,
                'provider' => $review->provider->value ?? '',
                'review'   => json_encode($review->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ],
        );
    }
}
