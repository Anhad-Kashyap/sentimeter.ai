<?php

namespace Tests;

use App\Services\Ai\AiGateway;
use App\Services\Ai\AiGatewayException;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /**
     * A scripted stand-in for the model gateway.
     *
     * Almost every test in this suite needs the model to answer in a predictable
     * way. Faking `Http` and returning queued bodies would couple each test to
     * the JSON envelope of a particular provider; binding the contract keeps the
     * tests about this application's behaviour instead.
     */
    protected FakeAiGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $this->gateway = new FakeAiGateway;
        $this->app->instance(AiGateway::class, $this->gateway);
    }

    /**
     * Reply to the chat turn with the given text.
     */
    protected function fakeChatReply(string $reply): static
    {
        $this->gateway->queueChatReply($reply);

        return $this;
    }

    /**
     * Reply to the structured emotion or analysis prompt with the given array.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function fakeStructuredReply(array $payload, string $model = 'qwen/test-model'): static
    {
        $this->gateway->queueStructuredReply($payload, $model);

        return $this;
    }

    protected function mockGatewayFailure(): static
    {
        $this->gateway->failWith(new AiGatewayException('no key configured'));

        return $this;
    }
}
