<?php

declare(strict_types=1);

namespace App\Infrastructure\Ai;

use App\Application\Ai\AiClient;
use App\Application\Ai\AiCredentials;
use App\Application\Ai\AiProvider;
use App\Application\Ai\AiRequest;
use App\Application\UserError;
use OpenAI;
use OpenAI\Exceptions\ErrorException;
use OpenAI\Exceptions\RateLimitException;
use OpenAI\Exceptions\TransporterException;
use OpenAI\Exceptions\UnserializableResponse;
use Psr\Http\Client\ClientInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * GPT through openai-php/client: the Responses API with a strict JSON schema answer.
 */
final readonly class OpenAiClient implements AiClient
{
    private const int MAX_OUTPUT_TOKENS = 16000;
    private const array AUTH_STATUSES   = [401, 403];
    private const int NOT_FOUND         = 404;

    public function __construct(
        #[Autowire(service: 'ai.psr18_client')]
        private ClientInterface $transport,
        private LoggerInterface $logger,
    ) {
    }

    public function provider(): AiProvider
    {
        return AiProvider::OpenAi;
    }

    public function ask(AiRequest $request, AiCredentials $credentials): array
    {
        $client = OpenAI::factory()
            ->withApiKey($credentials->apiKey)
            ->withHttpClient($this->transport)
            ->make();

        try {
            $response = $client->responses()->create([
                'model'        => $credentials->model,
                'instructions' => $request->instructions,
                'input'        => [['role' => 'user', 'content' => $this->content($request)]],
                'text'         => [
                    'format' => [
                        'type'   => 'json_schema',
                        'name'   => $request->name,
                        'schema' => $request->schema,
                        'strict' => true,
                    ],
                ],
                'max_output_tokens' => self::MAX_OUTPUT_TOKENS,
            ]);
        } catch (ErrorException $exception) {
            throw $this->explain($exception, $credentials);
        } catch (RateLimitException) {
            throw new UserError('GPT сейчас перегружен или кончился лимит — попробуй позже.');
        } catch (TransporterException) {
            throw new UserError('Нет связи с OpenAI — проверь интернет.');
        } catch (UnserializableResponse $exception) {
            $this->logger->error('OpenAI receipt answer is unreadable', ['error' => $exception->getMessage()]);

            throw new UserError('GPT вернул ошибку — попробуй ещё раз.');
        }

        if ($response->status !== 'completed') {
            throw new UserError('Ответ ИИ не поместился — попробуй по частям.');
        }

        return AnswerJson::decode((string) $response->outputText);
    }

    private function explain(ErrorException $exception, AiCredentials $credentials): UserError
    {
        $status = $exception->getStatusCode();

        if (in_array($status, self::AUTH_STATUSES, true)) {
            return new UserError('Ключ OpenAI не подошёл — проверь его в настройках ИИ.');
        }

        if ($status === self::NOT_FOUND) {
            return new UserError('Модель %model% не найдена — проверь название в настройках ИИ.', [
                '%model%' => $credentials->model,
            ]);
        }

        $this->logger->error('OpenAI receipt request failed', [
            'status' => $status,
            'error'  => $exception->getErrorMessage(),
        ]);

        return new UserError('GPT вернул ошибку — попробуй ещё раз.');
    }

    /**
     * @return list<array<string, string>>
     */
    private function content(AiRequest $request): array
    {
        $content = [['type' => 'input_text', 'text' => $request->text]];

        foreach ($request->images as $image) {
            $content[] = [
                'type'      => 'input_image',
                'image_url' => sprintf('data:%s;base64,%s', $image->mediaType, base64_encode($image->bytes)),
            ];
        }

        return $content;
    }
}
