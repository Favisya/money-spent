<?php

declare(strict_types=1);

namespace App\Application\Ai;

/**
 * The page language as models understand it: answers come in the language the person reads.
 */
final class AiLanguage
{
    private const array NAMES    = ['ru' => 'Russian', 'en' => 'English'];
    private const string DEFAULT = 'ru';

    public static function name(string $code): string
    {
        return self::NAMES[$code] ?? self::NAMES[self::DEFAULT];
    }
}
