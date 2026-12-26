<?php

declare(strict_types=1);

namespace GeekAds\Tests;

use GeekAds\Exceptions\ApiException;
use GeekAds\Exceptions\AuthenticationException;
use GeekAds\Exceptions\ConnectionException;
use GeekAds\Exceptions\InvalidSignatureException;
use GeekAds\Exceptions\RateLimitException;
use GeekAds\Exceptions\ValidationException;
use GeekAds\GeekAds;
use GeekAds\Partner\PartnerClient;
use GeekAds\Partner\Signature;
use GeekAds\Webhook;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

final class GeekAdsTest extends TestCase
{
    /** @var list<array{request: RequestInterface}> */
    private array $history = [];

    /** @var list<int> */
    private array $sleeps = [];

    private function client(Response|\Throwable ...$responses): GeekAds
    {
        return new GeekAds('key_123', 'https://ads.test/api/v1', $this->http($responses), sleep: function (int $ms) {
            $this->sleeps[] = $ms;
        });
    }

    /** @param  list<Response|\Throwable>  $responses */
    private function http(array $responses): Client
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new Client(['handler' => $stack, 'http_errors' => false]);
    }

    private static function json(int $status, array $body, array $headers = []): Response
    {
        return new Response($status, ['Content-Type' => 'application/json', ...$headers], json_encode($body));
    }

    private function sent(int $i = 0): RequestInterface
    {
        return $this->history[$i]['request'];
    }

    /** @return array<string, mixed> */
    private function sentJson(int $i = 0): array
    {
        return json_decode((string) $this->sent($i)->getBody(), true);
    }

    public function test_sends_a_template_with_body_params_auth_and_an_idempotency_key(): void
    {
        $message = $this->client(self::json(201, ['data' => ['id' => 7, 'status' => 'sent', 'wamid' => 'wamid.1']]))
            ->messages()->template('919876543210', 'order_update', 'en_US', bodyParams: ['A-1042'], components: [
                ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => 'track/1']]],
            ]);

        self::assertSame(7, $message['id']);
        self::assertSame('POST', $this->sent()->getMethod());
        self::assertSame('https://ads.test/api/v1/messages/template', (string) $this->sent()->getUri());
        self::assertSame('Bearer key_123', $this->sent()->getHeaderLine('Authorization'));
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $this->sent()->getHeaderLine('Idempotency-Key'));
        self::assertSame([
            'to' => '919876543210', 'template' => 'order_update', 'language' => 'en_US',
            'components' => [
                ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => 'A-1042']]],
                ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => 'track/1']]],
            ],
        ], $this->sentJson());
    }

    public function test_sends_media_with_metadata_and_registers_a_webhook_for_this_key_only(): void
    {
        $client = $this->client(self::json(201, ['data' => ['id' => 8]]), self::json(201, ['data' => ['id' => 1, 'secret' => 'whsec_1']]));

        $client->messages()->media('919876543210', 'https://example.com/q.pdf', 'Quote.pdf', idempotencyKey: 'q-1', metadata: ['entity_id' => 678]);
        $client->webhooks()->create('https://example.com/hook', onlyThisKey: true);

        self::assertSame('q-1', $this->sent()->getHeaderLine('Idempotency-Key'));
        self::assertSame(['to' => '919876543210', 'url' => 'https://example.com/q.pdf', 'filename' => 'Quote.pdf', 'metadata' => ['entity_id' => 678]], $this->sentJson());
        self::assertTrue($this->sentJson(1)['only_this_key']);
    }

    public function test_retries_rate_limits_and_server_errors_with_the_same_idempotency_key(): void
    {
        $client = $this->client(
            self::json(429, ['error' => ['code' => 'rate_limited', 'message' => 'slow down']], ['Retry-After' => '2']),
            self::json(503, []),
            self::json(201, ['data' => ['id' => 1]]),
        );

        $client->messages()->template('919876543210', 'x', 'en', idempotencyKey: 'order-1');

        self::assertCount(3, $this->history);
        self::assertSame([2000, 1000], $this->sleeps);
        foreach ($this->history as $entry) {
            self::assertSame('order-1', $entry['request']->getHeaderLine('Idempotency-Key'));
        }
    }

    public function test_maps_errors_to_typed_exceptions(): void
    {
        try {
            $this->client(self::json(422, ['error' => ['code' => 'invalid_template', 'message' => 'Invalid template']]))
                ->messages()->template('9198', 'nope', 'en');
            self::fail('expected ApiException');
        } catch (ApiException $e) {
            self::assertSame('invalid_template', $e->errorCode);
            self::assertSame(422, $e->status);
        }

        try {
            $this->client(self::json(422, ['error' => ['code' => 'validation_failed', 'message' => 'to is required', 'fields' => ['to' => ['required']]]]))
                ->messages()->text('', 'hi');
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertSame(['to' => ['required']], $e->fields());
        }

        $this->history = [];

        try {
            $this->client(self::json(502, ['error' => ['code' => 'meta_rejected', 'message' => 'undeliverable', 'meta_code' => '131026']]))
                ->messages()->template('919876543210', 'x', 'en');
            self::fail('expected ApiException');
        } catch (ApiException $e) {
            self::assertSame('131026', $e->details['meta_code']);
            self::assertCount(1, $this->history, 'Meta rejections are final, not retried');
        }

        $this->expectException(AuthenticationException::class);
        $this->client(self::json(401, ['error' => ['code' => 'unauthenticated', 'message' => 'no']]))->templates()->list();
    }

    public function test_gives_up_on_connection_failures_after_retries(): void
    {
        $failure = new ConnectException('timed out', new Request('GET', 'https://ads.test'));

        $this->expectException(ConnectionException::class);
        $this->client($failure, $failure, $failure)->templates()->list();
    }

    public function test_otp_verify_answers_true_or_false_and_throws_on_lockout(): void
    {
        $client = $this->client(
            self::json(201, ['data' => ['otp_id' => '01J', 'to' => '919876543210', 'expires_at' => 'x', 'message_id' => 3]]),
            self::json(422, ['error' => ['code' => 'otp_invalid', 'message' => 'wrong', 'attempts_left' => 4]]),
            self::json(200, ['data' => ['verified' => true]]),
            self::json(429, ['error' => ['code' => 'too_many_attempts', 'message' => 'locked']]),
            self::json(429, ['error' => ['code' => 'too_many_attempts', 'message' => 'locked']]),
            self::json(429, ['error' => ['code' => 'too_many_attempts', 'message' => 'locked']]),
        );

        self::assertSame('01J', $client->otp()->send('919876543210', 'login_otp')['otp_id']);
        self::assertFalse($client->otp()->verify('01J', '000000'));
        self::assertTrue($client->otp()->verify('01J', '482193'));

        $this->expectException(RateLimitException::class);
        $client->otp()->verifyForNumber('919876543210', '1');
    }

    public function test_contacts_and_webhooks(): void
    {
        $client = $this->client(
            self::json(201, ['data' => ['id' => 5, 'phone' => '919876543210']]),
            self::json(200, ['data' => [], 'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 0]]),
            self::json(201, ['data' => ['id' => 2, 'url' => 'https://x.test/h', 'events' => ['*'], 'active' => true, 'secret' => 'whsec_1']]),
            new Response(204),
        );

        $client->contacts()->upsert('919876543210', ['name' => 'Asha', 'groups' => ['VIP']]);
        self::assertSame('PUT', $this->sent(0)->getMethod());
        self::assertSame(['phone' => '919876543210', 'name' => 'Asha', 'groups' => ['VIP']], $this->sentJson(0));

        $client->contacts()->list('asha');
        self::assertSame('search=asha&page=1&per_page=50', $this->sent(1)->getUri()->getQuery());

        self::assertSame('whsec_1', $client->webhooks()->create('https://x.test/h')['secret']);
        $client->webhooks()->delete(2);
        self::assertSame('DELETE', $this->sent(3)->getMethod());
    }

    public function test_records_conversions(): void
    {
        $result = $this->client(self::json(201, ['data' => ['id' => 4, 'event' => 'Purchase', 'from_ad' => true, 'ad_id' => 'AD_1', 'status' => 'pending']]))
            ->conversions()->record('919876543210', 'Purchase', 18999.0, idempotencyKey: 'booking-7');

        self::assertTrue($result['from_ad']);
        self::assertSame('https://ads.test/api/v1/conversions', (string) $this->sent()->getUri());
        self::assertSame(['phone' => '919876543210', 'event' => 'Purchase', 'value' => 18999, 'currency' => 'INR', 'idempotency_key' => 'booking-7'], $this->sentJson());
    }

    public function test_sends_forms_and_reads_responses(): void
    {
        $geekads = $this->client(
            self::json(201, ['data' => ['id' => 12, 'status' => 'sent']]),
            self::json(200, ['data' => [['id' => 3, 'name' => 'Booking request', 'status' => 'published']]]),
            self::json(200, ['data' => [['id' => 9, 'answers' => ['name' => 'Ravi']]], 'meta' => ['page' => 2, 'last_page' => 2, 'total' => 51]]),
        );

        $geekads->messages()->form('919876543210', 3, 'Book here');
        self::assertSame('https://ads.test/api/v1/messages/form', (string) $this->sent()->getUri());
        self::assertSame(['to' => '919876543210', 'form_id' => 3, 'text' => 'Book here'], $this->sentJson());

        self::assertSame('Booking request', $geekads->forms()->list()[0]['name']);
        self::assertSame(51, $geekads->forms()->responses(3, 2)['meta']['total']);
        self::assertSame('https://ads.test/api/v1/forms/3/responses?page=2', (string) $this->sent(2)->getUri());
    }

    public function test_sends_products_and_manages_orders(): void
    {
        $geekads = $this->client(
            self::json(201, ['data' => ['id' => 13, 'status' => 'sent']]),
            self::json(200, ['data' => [['retailer_id' => 'HAV-3N', 'name' => 'Havelock']], 'meta' => ['page' => 1, 'last_page' => 1, 'total' => 1]]),
            self::json(200, ['data' => [['id' => 5, 'reference' => '#1001']], 'meta' => ['page' => 1, 'last_page' => 1, 'total' => 1]]),
            self::json(200, ['data' => ['id' => 5, 'status' => 'confirmed'], 'notified' => true, 'notify_error' => null]),
        );

        $geekads->messages()->products('919876543210', ['HAV-3N', 'NEIL-DAY'], 'Two trips for you', 'Andaman');
        self::assertSame(['to' => '919876543210', 'products' => ['HAV-3N', 'NEIL-DAY'], 'text' => 'Two trips for you', 'header' => 'Andaman'], $this->sentJson());

        self::assertSame('HAV-3N', $geekads->products()->list('hav')['data'][0]['retailer_id']);
        self::assertSame('https://ads.test/api/v1/products?search=hav', (string) $this->sent(1)->getUri());

        self::assertSame('#1001', $geekads->orders()->list('new')['data'][0]['reference']);
        self::assertTrue($geekads->orders()->update(5, 'confirmed', paid: true, notify: true)['notified']);
        self::assertSame('PATCH', $this->sent(3)->getMethod());
        self::assertSame(['status' => 'confirmed', 'paid' => true, 'notify' => true], $this->sentJson(3));
    }

    public function test_lists_leads(): void
    {
        $leads = $this->client(self::json(200, ['data' => [['id' => 1, 'answers' => ['full_name' => 'Ravi']]], 'meta' => ['page' => 2, 'last_page' => 2, 'total' => 51]]))
            ->leads()->list(2);

        self::assertSame('Ravi', $leads['data'][0]['answers']['full_name']);
        self::assertSame('https://ads.test/api/v1/leads?page=2', (string) $this->sent()->getUri());
    }

    public function test_verifies_webhook_signatures(): void
    {
        $body = json_encode(['id' => 'evt_1', 'event' => 'message.received', 'created_at' => 'x', 'data' => ['body' => 'Hi']]);
        $header = 't=1000000,v1='.hash_hmac('sha256', '1000000.'.$body, 'whsec_1');

        self::assertSame('Hi', Webhook::verify($body, $header, 'whsec_1', now: 1000060)['data']['body']);

        foreach ([[$body.' ', $header, 1000060], [$body, $header, 1000999], [$body, 'nonsense', 1000060]] as [$payload, $sig, $now]) {
            try {
                Webhook::verify($payload, $sig, 'whsec_1', now: $now);
                self::fail('expected InvalidSignatureException');
            } catch (InvalidSignatureException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_partner_requests_are_signed_like_the_server_expects(): void
    {
        $partner = new PartnerClient('pk_tamp', 'psk_secret', 'https://ads.test/api/partner', $this->http([
            self::json(201, ['data' => ['workspace' => ['slug' => 'sea-breeze'], 'api_key' => 'key_new']]),
        ]));

        self::assertSame('key_new', $partner->provision('agency-17', 'Sea Breeze', 'ravi@x.test', 'Ravi')['api_key']);

        $request = $this->sent();
        self::assertSame('https://ads.test/api/partner/v1/workspaces', (string) $request->getUri());

        $canonical = Signature::canonical('POST', '/v1/workspaces', $request->getHeaderLine('X-Partner-Timestamp'), $request->getHeaderLine('X-Partner-Nonce'), (string) $request->getBody());
        self::assertSame(Signature::sign($canonical, 'psk_secret'), $request->getHeaderLine('X-Partner-Signature'));
        self::assertSame('pk_tamp', $request->getHeaderLine('X-Partner-Key'));
        self::assertGreaterThanOrEqual(32, strlen($request->getHeaderLine('X-Partner-Nonce')));
    }
}
