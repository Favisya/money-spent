<?php

declare(strict_types=1);

namespace App\Infrastructure\Ai;

use App\Application\Ai\AiClient;
use App\Application\Ai\AiCredentials;
use App\Application\Ai\AiProvider;
use App\Application\Ai\AiRequest;
use App\Application\UserError;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Codex signed in to ChatGPT, run as "codex exec" in a read-only sandbox inside a throwaway folder that holds only
 * the photos, the answer schema and the answer.
 */
final readonly class CodexClient implements AiClient
{
    private const string SCHEMA    = 'schema.json';
    private const string ANSWER    = 'answer.json';
    private const array EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    public function __construct(
        private LocalCli $cli,
        private Filesystem $files,
    ) {
    }

    public function provider(): AiProvider
    {
        return AiProvider::Codex;
    }

    public function ask(AiRequest $request, AiCredentials $credentials): array
    {
        return $this->cli->inScratchDir(fn (string $dir): array => $this->askIn($dir, $request, $credentials));
    }

    /**
     * @return array<mixed>
     */
    private function askIn(string $dir, AiRequest $request, AiCredentials $credentials): array
    {
        $this->files->dumpFile($dir . '/' . self::SCHEMA, json_encode($request->schema, JSON_THROW_ON_ERROR));

        $arguments = [
            'exec',
            '--skip-git-repo-check',
            '--ephemeral',
            '--ignore-user-config',
            '--ignore-rules',
            '--sandbox', 'read-only',
            '--color', 'never',
            '--cd', $dir,
            '--output-schema', $dir . '/' . self::SCHEMA,
        ];

        foreach ($request->images as $position => $image) {
            $photo = sprintf('%s/photo-%d.%s', $dir, $position + 1, self::EXTENSIONS[$image->mediaType]);
            $this->files->dumpFile($photo, $image->bytes);
            $arguments[] = '--image=' . $photo;
        }

        if ($credentials->model !== '') {
            array_push($arguments, '--model', $credentials->model);
        }

        array_push($arguments, '--output-last-message', $dir . '/' . self::ANSWER, '-');

        $this->cli->run(
            (string) $this->provider()->tool(),
            $arguments,
            $dir,
            $request->instructions . "\n\n" . $request->text,
        );

        $answer = $dir . '/' . self::ANSWER;

        if (!is_file($answer)) {
            throw new UserError('ИИ ответил не по формату — попробуй ещё раз.');
        }

        return AnswerJson::decode($this->files->readFile($answer));
    }
}
