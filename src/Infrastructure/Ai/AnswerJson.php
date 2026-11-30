<?php

declare(strict_types=1);

namespace App\Infrastructure\Ai;

use App\Application\UserError;
use JsonException;

final class AnswerJson
{
    private const int DEPTH = 32;

    /**
     * @return array<mixed>
     */
    public static function decode(string $text): array
    {
        try {
            $data = json_decode(trim($text), true, self::DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new UserError('ИИ ответил не по формату — попробуй ещё раз.');
        }

        if (!is_array($data)) {
            throw new UserError('ИИ ответил не по формату — попробуй ещё раз.');
        }

        return $data;
    }
}
