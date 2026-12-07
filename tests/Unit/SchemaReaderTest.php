<?php

namespace Tests\Unit;

use App\Services\Ai\AiGateway;
use App\Services\Ai\AiGatewayException;
use App\Services\Ai\AiGatewayResponse;
use App\Services\Ai\SchemaReader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SchemaReaderTest extends TestCase
{
    #[Test]
    public function it_parses_clean_json(): void
    {
        $reader = new SchemaReader;

        $response = $reader->read($this->gatewayReturning('{"emotion":"sadness","score":70}'), []);

        $this->assertSame('sadness', $response->get('emotion'));
        $this->assertSame('parsed-model', $response->model);
    }

    #[Test]
    public function it_ignores_surrounding_prose(): void
    {
        $reader = new SchemaReader;

        $response = $reader->read($this->gatewayReturning(
            'Sure! Here is the analysis you asked for: {"emotion":"anger","score":40} Hope that helps.'
        ), []);

        $this->assertSame('anger', $response->get('emotion'));
    }

    #[Test]
    public function it_unwraps_a_fenced_code_block(): void
    {
        $reader = new SchemaReader;

        $response = $reader->read($this->gatewayReturning(
            "```json\n{\"emotion\":\"fear\",\"score\":55}\n```"
        ), []);

        $this->assertSame('fear', $response->get('emotion'));
    }

    #[Test]
    public function it_finds_json_embedded_in_a_longer_string(): void
    {
        $reader = new SchemaReader;

        $response = $reader->read($this->gatewayReturning(
            'Thinking about it... {"emotion":"shame","score":30} ... done.'
        ), []);

        $this->assertSame('shame', $response->get('emotion'));
    }

    #[Test]
    public function it_is_not_fooled_by_braces_inside_strings(): void
    {
        $reader = new SchemaReader;

        $response = $reader->read($this->gatewayReturning(
            '{"summary":"they said {hello} to me","emotion":"neutral"}'
        ), []);

        $this->assertSame('they said {hello} to me', $response->get('summary'));
    }

    #[Test]
    public function it_asks_the_model_to_repair_invalid_json(): void
    {
        $gateway = new class implements AiGateway
        {
            public int $calls = 0;

            public function complete(array $messages, array $options = []): AiGatewayResponse
            {
                $this->calls++;

                return $this->calls === 1
                    ? new AiGatewayResponse('not json at all, sorry', 'parsed-model')
                    : new AiGatewayResponse('{"emotion":"hope","score":35}', 'parsed-model');
            }
        };

        $response = (new SchemaReader)->read($gateway, []);

        $this->assertSame(2, $gateway->calls);
        $this->assertSame('hope', $response->get('emotion'));
    }

    #[Test]
    public function it_throws_when_the_model_will_not_produce_json(): void
    {
        $gateway = new class implements AiGateway
        {
            public function complete(array $messages, array $options = []): AiGatewayResponse
            {
                return new AiGatewayResponse('still not json', 'parsed-model');
            }
        };

        $this->expectException(AiGatewayException::class);

        (new SchemaReader)->read($gateway, []);
    }

    #[Test]
    public function array_accessor_only_returns_arrays(): void
    {
        $reader = new SchemaReader;

        $response = $reader->read($this->gatewayReturning('{"tags":"not a list"}'), []);

        $this->assertSame([], $response->array('tags'));
    }

    /**
     * @return array<string, mixed>
     */
    private function gatewayReturning(string $content): AiGateway
    {
        return new class($content) implements AiGateway
        {
            public function __construct(private readonly string $content) {}

            public function complete(array $messages, array $options = []): AiGatewayResponse
            {
                return new AiGatewayResponse($this->content, 'parsed-model');
            }
        };
    }
}
