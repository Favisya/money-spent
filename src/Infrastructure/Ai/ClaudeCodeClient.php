<?php

declare(strict_types=1);

namespace App\Infrastructure\Ai;

use App\Application\Ai\AiClient;
use App\Application\Ai\AiCredentials;
use App\Application\Ai\AiProvider;
use App\Application\Ai\AiRequest;
use App\Application\UserError;
use JsonException;
use Psr\Log\LoggerInterface;

/**
 * Claude Code signed in to a Claude subscription, run headless: no tools, no MCP servers, no user settings or
 * hooks, and a structured answer against the request's schema. Photos go in on stdin, never as files.
 */
final readonly class ClaudeCodeClient implements AiClient
{
    private const int DEPTH = 32;

    public function __construct(
        private LocalCli $cli,
        private LoggerInterface $logger,
    ) {
    }

    public function provider(): AiProvider
    {
        return AiProvider::ClaudeCode;
    }

    public function ask(AiRequest $request, AiCredentials $credentials): array
    {
        $arguments = [
            '--print',
            '--input-format', 'stream-json',
            '--output-format', 'stream-json',
            '--verbose',
            '--json-schema', json_encode($request->schema, JSON_THROW_ON_ERROR),
            '--system-prompt', $request->instructions,
            '--tools', '',
            '--strict-mcp-config',
            '--setting-sources', 'project',
            '--disable-slash-commands',
            '--no-session-persistence',
        ];

        if ($credentials->model !== '') {
            array_push($arguments, '--model', $credentials->model);
        }

        $tool   = (string) $this->provider()->tool();
        $output = $this->cli->inScratchDir(
            fn (string $dir): string => $this->cli->run($tool, $arguments, $dir, $this->message($request)),
        );

        return $this->answer($output);
    }

    private function message(AiRequest $request): string
    {
        $content = [];

        foreach ($request->images as $image) {
            $content[] = [
                'type'   => 'image',
                'source' => [
                    'type'       => 'base64',
                    'media_type' => $image->mediaType,
                    'data'       => base64_encode($image->bytes),
                ],
            ];
        }

        $content[] = ['type' => 'text', 'text' => $request->text];

        return json_encode(
            ['type' => 'user', 'message' => ['role' => 'user', 'content' => $content]],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
        ) . "\n";
    }

    /**
     * @return array<mixed>
     */
    private function answer(string $output): array
    {
        foreach (array_reverse(explode("\n", trim($output))) as $line) {
            $event = $this->decode($line);

            if (($event['type'] ?? null) !== 'result') {
                continue;
            }

            $structured = $event['structured_output'] ?? null;

            if (($event['is_error'] ?? true) !== false || !is_array($structured)) {
                $this->logger->error('Claude Code did not answer', [
                    'subtype' => $event['subtype'] ?? null,
                    'result'  => is_string($event['result'] ?? null) ? mb_substr($event['result'], 0, 500) : null,
                ]);

                throw new UserError('Claude Code не смог ответить — попробуй ещё раз.');
            }

            return $structured;
        }

        throw new UserError('ИИ ответил не по формату — попробуй ещё раз.');
    }

    /**
     * @return array<mixed>
     */
    private function decode(string $line): array
    {
        try {
            $event = json_decode($line, true, self::DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($event) ? $event : [];
    }
}
