<?php

declare(strict_types=1);

namespace App\Application\Purchase;

use App\Application\Ai\AiLanguage;
use App\Application\Ai\AiRequest;
use App\Application\Ai\Assistant;
use App\Domain\Purchase\Product;
use App\Infrastructure\Persistence\PurchaseStatsRepository;

/**
 * Asks the model which product and group the positions saved before labelling existed are, so they count in the
 * purchases analytics too.
 */
final readonly class ProductLabeler
{
    public const string NAME = 'products';
    public const int BATCH   = 150;

    public function __construct(
        private Assistant $assistant,
        private PurchaseStatsRepository $stats,
    ) {
    }

    /**
     * @return int positions labelled
     */
    public function label(string $language): int
    {
        $names = $this->stats->unlabelledNames(self::BATCH);

        if ($names === []) {
            return 0;
        }

        $answer   = $this->assistant->ask($this->request($names, AiLanguage::name($language)));
        $items    = is_array($answer->data['items'] ?? null) ? $answer->data['items'] : [];
        $labelled = 0;

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $number  = filter_var($item['n'] ?? null, FILTER_VALIDATE_INT);
            $name    = $number === false ? null : $names[$number - 1] ?? null;
            $product = $name === null ? null : Product::tryOf(self::text($item, 'product'), self::text($item, 'group'));

            if ($name !== null && $product !== null) {
                $labelled += $this->stats->label($name, $product);
            }
        }

        return $labelled;
    }

    /**
     * @param list<string> $names
     */
    private function request(array $names, string $language): AiRequest
    {
        $rules = ProductPrompt::rules($language);
        $list  = implode("\n", array_map(
            static fn (int $index, string $name): string => sprintf('%d. %s', $index + 1, $name),
            array_keys($names),
            $names,
        ));

        return new AiRequest(
            self::NAME,
            <<<TEXT
                You label positions of shop receipts for spending analytics. For every numbered position return its
                number as n, the product and the group.
                {$rules}
                TEXT,
            "Positions:\n<positions>\n{$list}\n</positions>",
            [
                'type'                 => 'object',
                'additionalProperties' => false,
                'required'             => ['items'],
                'properties'           => [
                    'items' => [
                        'type'  => 'array',
                        'items' => [
                            'type'                 => 'object',
                            'additionalProperties' => false,
                            'required'             => ['n', 'product', 'group'],
                            'properties'           => ['n' => ['type' => 'string'], ...ProductPrompt::properties()],
                        ],
                    ],
                ],
            ],
        );
    }

    /**
     * @param array<mixed> $item
     */
    private static function text(array $item, string $key): string
    {
        $value = $item[$key] ?? '';

        return is_string($value) ? $value : '';
    }
}
