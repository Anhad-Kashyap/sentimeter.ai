<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;

/**
 * Chat completions against any OpenRouter-compatible gateway.
 *
 * Base URL, API key, and model ids all come from `config('centimiter.gateway')`,
 * so pointing the app at a different provider is a `.env` change only.
 *
 * The configured model is attempted first. Because free-tier ids come and go
 * (a `qwen/qwen3.8-max:free` tier may simply not exist), each fallback id is
 * tried in turn and the id that actually answered is recorded on the response.
 */
class OpenRouterGateway implements AiGateway
{
    public function __construct(private readonly HttpFactory $http) {}

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array{json?: bool, temperature?: float, max_tokens?: int}  $options
     */
    public function complete(array $messages, array $options = []): AiGatewayResponse
    {
        $apiKey = config('centimiter.gateway.api_key');

        if (blank($apiKey)) {
            throw AiGatewayException::notConfigured();
        }

        $models = $this->candidateModels();
        $attempted = [];

        foreach ($models as $index => $model) {
            $attempted[] = $model;

            try {
                $content = $this->requestCompletion($model, $messages, $options, (string) $apiKey);
            } catch (AiGatewayException $exception) {
                Log::warning('Centimiter model attempt failed, trying the next model.', [
                    'model' => $model,
                    'reason' => $exception->getMessage(),
                ]);

                continue;
            }

            return new AiGatewayResponse(
                content: $content,
                model: $model,
                usedFallback: $index > 0,
            );
        }

        throw AiGatewayException::allModelsFailed($attempted);
    }

    /**
     * The configured model first, then each configured fallback.
     *
     * @return list<string>
     */
    public function candidateModels(): array
    {
        return array_values(array_unique(array_filter(array_merge(
            [config('centimiter.gateway.model')],
            config('centimiter.gateway.fallback_models', []),
        ))));
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array{json?: bool, temperature?: float, max_tokens?: int}  $options
     */
    private function requestCompletion(string $model, array $messages, array $options, string $apiKey): string
    {
        $gateway = config('centimiter.gateway');

        try {
            $response = $this->http
                ->baseUrl($gateway['base_url'])
                ->withToken($apiKey)
                ->withHeaders($this->identityHeaders())
                ->acceptJson()
                ->asJson()
                ->connectTimeout($gateway['connect_timeout'])
                ->timeout($gateway['timeout'])
                ->retry(
                    (int) $gateway['attempts'],
                    200,
                    static fn (\Throwable $exception): bool => $exception instanceof ConnectionException
                        || ($exception instanceof RequestException
                            && ($exception->response->serverError() || $exception->response->status() === 429)),
                )
                ->post('/chat/completions', [
                    'model' => $model,
                    'messages' => $messages,
                    'temperature' => $options['temperature'] ?? $gateway['temperature'],
                    'max_tokens' => $options['max_tokens'] ?? $gateway['max_tokens'],
                ]);
        } catch (ConnectionException $exception) {
            throw new AiGatewayException("Could not reach {$gateway['base_url']}.", [$model], 0, $exception);
        } catch (RequestException $exception) {
            // The retry helper rethrows once its attempts run out. That must not
            // end the whole call, because the next model may well be available.
            throw new AiGatewayException(
                "Model request failed with HTTP {$exception->response->status()}.",
                [$model],
                0,
                $exception,
            );
        }

        if ($response->failed()) {
            throw new AiGatewayException($this->describeFailure($response), [$model]);
        }

        $content = data_get($response->json(), 'choices.0.message.content');

        if (! is_string($content) || trim($content) === '') {
            throw new AiGatewayException("Model {$model} returned an empty completion.", [$model]);
        }

        return $content;
    }

    /**
     * Identifies the app to gateway operators and model routers.
     *
     * @return array<string, string>
     */
    private function identityHeaders(): array
    {
        return array_filter([
            'HTTP-Referer' => config('centimiter.site.url'),
            'X-Title' => config('centimiter.name'),
        ]);
    }

    /**
     * Turn a gateway error into something actionable in the logs.
     */
    private function describeFailure(Response $response): string
    {
        $error = data_get($response->json(), 'error.message')
            ?? data_get($response->json(), 'message')
            ?? 'no detail supplied';

        return "Model request failed with HTTP {$response->status()}: {$error}.";
    }
}
