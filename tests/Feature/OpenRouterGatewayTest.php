<?php

namespace Tests\Feature;

use App\Services\Ai\AiGatewayException;
use App\Services\Ai\OpenRouterGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OpenRouterGatewayTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_returns_the_models_reply(): void
    {
        $this->withApiKey();

        Http::fake([
            '*/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'I hear you.']]],
                'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 8],
            ]),
        ]);

        $response = $this->gateway()->complete([
            ['role' => 'user', 'content' => 'Hello'],
        ]);

        $this->assertSame('I hear you.', $response->content);
        $this->assertSame(config('sentimeter.gateway.model'), $response->model);
        $this->assertFalse($response->usedFallback);
    }

    #[Test]
    public function it_sends_the_configured_model_and_identifies_the_app(): void
    {
        $this->withApiKey();

        Http::fake(['*/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => 'Hi']]],
        ])]);

        $this->gateway()->complete([
            ['role' => 'system', 'content' => 'You are the wellbeing companion.'],
            ['role' => 'user', 'content' => 'Hello'],
        ]);

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return $body['model'] === config('sentimeter.gateway.model')
                && count($body['messages']) === 2
                && $request->hasHeader('Authorization', 'Bearer test-key')
                && $request->hasHeader('X-Title', config('sentimeter.name'));
        });
    }

    #[Test]
    public function it_points_at_the_configured_base_url(): void
    {
        $this->withApiKey();
        config()->set('sentimeter.gateway.base_url', 'https://xkiro.example/v1');

        Http::fake(['xkiro.example/*' => Http::response([
            'choices' => [['message' => ['content' => 'Hi from xkiro']]],
        ])]);

        $this->gateway()->complete([['role' => 'user', 'content' => 'Hello']]);

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://xkiro.example/v1'));
    }

    #[Test]
    public function it_tries_the_next_model_when_the_configured_one_is_unknown(): void
    {
        $this->withApiKey();

        // A `:free` tier that does not exist is exactly the case the fallback
        // list exists for, so the gateway must recover rather than fail.
        Http::fake([
            '*/chat/completions' => Http::sequence()
                ->push([
                    'error' => ['message' => 'No endpoints found matching the configured model'],
                ], 404)
                ->push([
                    'choices' => [['message' => ['content' => 'Reply from the fallback.']]],
                ]),
        ]);

        $response = $this->gateway()->complete([['role' => 'user', 'content' => 'Hello']]);

        $this->assertSame('Reply from the fallback.', $response->content);
        $this->assertSame(config('sentimeter.gateway.fallback_models')[0], $response->model);
        $this->assertTrue($response->usedFallback);
    }

    #[Test]
    public function it_keeps_trying_fallbacks_until_one_answers(): void
    {
        $this->withApiKey();

        Http::fake([
            '*/chat/completions' => Http::sequence()
                ->push(['error' => ['message' => 'unavailable']], 503)
                ->push(['error' => ['message' => 'unavailable']], 503)
                ->push(['choices' => [['message' => ['content' => 'Third time lucky.']]]]),
        ]);

        $response = $this->gateway()->complete([['role' => 'user', 'content' => 'Hello']]);

        $this->assertSame('Third time lucky.', $response->content);
        $this->assertTrue($response->usedFallback);
    }

    #[Test]
    public function it_throws_when_no_model_answers(): void
    {
        $this->withApiKey();

        Http::fake(['*/chat/completions' => Http::response([
            'error' => ['message' => 'service unavailable'],
        ], 503)]);

        $this->expectException(AiGatewayException::class);

        $this->gateway()->complete([['role' => 'user', 'content' => 'Hello']]);
    }

    #[Test]
    public function it_says_how_to_fix_a_missing_api_key(): void
    {
        config()->set('sentimeter.gateway.api_key', null);

        try {
            $this->gateway()->complete([['role' => 'user', 'content' => 'Hello']]);
            $this->fail('Expected an AiGatewayException.');
        } catch (AiGatewayException $exception) {
            // A student must never see a raw 401, and an operator needs to know
            // which setting is missing.
            $this->assertStringContainsString('SENTIMETER_AI_API_KEY', $exception->getMessage());
        }
    }

    #[Test]
    public function an_empty_completion_is_treated_as_a_failure(): void
    {
        $this->withApiKey();

        Http::fake(['*/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => '']]],
        ])]);

        $this->expectException(AiGatewayException::class);

        $this->gateway()->complete([['role' => 'user', 'content' => 'Hello']]);
    }

    #[Test]
    public function the_candidate_list_starts_with_the_configured_model(): void
    {
        $candidates = $this->gateway()->candidateModels();

        $this->assertSame(config('sentimeter.gateway.model'), $candidates[0]);
        $this->assertContains(config('sentimeter.gateway.fallback_models')[0], $candidates);
    }

    #[Test]
    public function a_duplicate_fallback_is_not_repeated(): void
    {
        config()->set('sentimeter.gateway.fallback_models', [
            config('sentimeter.gateway.model'),
            'qwen/qwen3.8-27b:free',
        ]);

        $candidates = $this->gateway()->candidateModels();

        $this->assertSame($candidates, array_values(array_unique($candidates)));
    }

    /**
     * The real gateway, not the scripted test double bound in the base class.
     */
    private function gateway(): OpenRouterGateway
    {
        return new OpenRouterGateway($this->app->make(HttpFactory::class));
    }

    private function withApiKey(): void
    {
        config()->set('sentimeter.gateway.api_key', 'test-key');
        config()->set('sentimeter.gateway.attempts', 1);
    }
}
