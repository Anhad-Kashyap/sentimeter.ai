<?php

namespace App\Services\Ai;

use Illuminate\Support\Str;

/**
 * Pulls JSON out of a chat completion.
 *
 * Models wrap JSON in prose, in a fenced code block, or add trailing commentary,
 * so a strict `json_decode` of the raw completion is not reliable enough for
 * the structured emotion and risk output. Brace matching is tried first because
 * it is cheap and exact, and only if that fails is the repair prompt used.
 */
class SchemaReader
{
    /**
     * Cached raw completions keyed by the exact prompt that produced them, so
     * the repair round trip never pays for the first request twice.
     *
     * @var array<string, AiGatewayResponse>
     */
    private array $completions = [];

    /**
     * @param  list<array{role: string, content: string}>  $messages
     *
     * @throws AiGatewayException when the model will not produce valid JSON.
     */
    public function read(AiGateway $gateway, array $messages): StructuredResponse
    {
        $key = $this->cacheKey($messages);
        $first = $this->completions[$key] ??= $gateway->complete($messages);

        $decoded = $this->decode($first->content);

        if ($decoded !== null) {
            return new StructuredResponse($decoded, $first->model);
        }

        $repaired = $this->repair($gateway, $messages, $first);
        $decoded = $this->decode($repaired->content);

        if ($decoded === null) {
            throw new AiGatewayException(
                'The model did not return JSON, even after a repair attempt.',
                [$repaired->model],
            );
        }

        return new StructuredResponse($decoded, $repaired->model);
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     */
    private function cacheKey(array $messages): string
    {
        return implode("\n", array_map(
            static fn (array $message): string => $message['role'].': '.$message['content'],
            $messages,
        ));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decode(string $raw): ?array
    {
        $candidates = [$raw];

        if (Str::contains($raw, '```')) {
            $candidates[] = Str::between($raw, '```json', '```')
                ?: Str::of($raw)->after('```')->before('```')->trim()->toString();
        }

        foreach ($candidates as $candidate) {
            if (trim($candidate) === '') {
                continue;
            }

            $decoded = json_decode($candidate, true);

            if (is_array($decoded)) {
                return $decoded;
            }

            $object = $this->extractJsonObject($candidate);

            if ($object !== null) {
                return $object;
            }
        }

        return null;
    }

    /**
     * Find the first complete top-level JSON object in a longer string.
     *
     * @return array<string, mixed>|null
     */
    private function extractJsonObject(string $text): ?array
    {
        $start = strpos($text, '{');

        if ($start === false) {
            return null;
        }

        $depth = 0;
        $inString = false;
        $escaped = false;
        $length = strlen($text);

        for ($index = $start; $index < $length; $index++) {
            $character = $text[$index];

            if ($escaped) {
                $escaped = false;

                continue;
            }

            if ($character === '\\') {
                $escaped = true;

                continue;
            }

            if ($character === '"') {
                $inString = ! $inString;

                continue;
            }

            if ($inString) {
                continue;
            }

            if ($character === '{') {
                $depth++;

                continue;
            }

            if ($character === '}') {
                $depth--;

                if ($depth === 0) {
                    $decoded = json_decode(substr($text, $start, $index - $start + 1), true);

                    return is_array($decoded) ? $decoded : null;
                }
            }
        }

        return null;
    }

    /**
     * One retry, asking the same model for the same content as bare JSON.
     *
     * @param  list<array{role: string, content: string}>  $messages
     */
    private function repair(AiGateway $gateway, array $messages, AiGatewayResponse $first): AiGatewayResponse
    {
        return $gateway->complete([
            ...$messages,
            ['role' => 'assistant', 'content' => Str::limit($first->content, 2000, '')],
            [
                'role' => 'user',
                'content' => 'Your last reply was not valid JSON. Reply again with the same content as '
                    .'a single raw JSON object and nothing else. No prose, no markdown, no code fences.',
            ],
        ], [
            'temperature' => 0.1,
        ]);
    }
}
