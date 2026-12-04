<?php

declare(strict_types=1);

namespace GeekAds;

use GeekAds\Exceptions\ApiException;
use GeekAds\Exceptions\ConnectionException;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Request;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Sends requests, decodes JSON and turns errors into exceptions.
 * Rate limits (429) and server errors (5xx) are retried with backoff; requests that create
 * something carry an Idempotency-Key, so a retry never does the work twice.
 *
 * @internal
 */
final class Transport
{
    public const VERSION = '1.0.0';

    private readonly ClientInterface $http;

    /** @var callable(int): void */
    private $sleep;

    /**
     * @param  (callable(int): void)|null  $sleep  receives milliseconds; injectable for tests
     */
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $bearer = null,
        ?ClientInterface $http = null,
        private readonly int $maxRetries = 2,
        float $timeout = 20.0,
        ?callable $sleep = null,
    ) {
        $this->http = $http ?? new Client(['timeout' => $timeout, 'http_errors' => false]);
        $this->sleep = $sleep ?? static fn (int $ms) => usleep($ms * 1000);
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, ?array $body = null, array $headers = []): array
    {
        $raw = $body === null ? '' : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $this->send($method, $path, $raw, $headers);
    }

    /**
     * Sends a pre-encoded body (the partner client signs the exact bytes).
     *
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public function send(string $method, string $path, string $rawBody, array $headers = []): array
    {
        $headers = [
            'Accept' => 'application/json',
            'User-Agent' => 'geekads-php/'.self::VERSION.' PHP/'.PHP_VERSION,
            ...($rawBody !== '' ? ['Content-Type' => 'application/json'] : []),
            ...($this->bearer !== null ? ['Authorization' => 'Bearer '.$this->bearer] : []),
            ...$headers,
        ];
        $url = rtrim($this->baseUrl, '/').'/'.ltrim($path, '/');
        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                $response = $this->http->sendRequest(new Request($method, $url, $headers, $rawBody === '' ? null : $rawBody));
            } catch (ClientExceptionInterface $e) {
                if ($attempt > $this->maxRetries) {
                    throw new ConnectionException('Could not reach GeekAds: '.$e->getMessage(), 0, $e);
                }

                ($this->sleep)($this->backoff($attempt, null));

                continue;
            }

            $status = $response->getStatusCode();

            if ($status >= 200 && $status < 300) {
                return $this->decode($response);
            }

            if (($status === 429 || $status >= 500 && $status !== 502) && $attempt <= $this->maxRetries) {
                ($this->sleep)($this->backoff($attempt, $response));

                continue;
            }

            throw ApiException::fromResponse($status, $this->decode($response));
        }
    }

    /** @return array<string, mixed> */
    private function decode(ResponseInterface $response): array
    {
        $body = (string) $response->getBody();

        if ($body === '') {
            return [];
        }

        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : ['error' => ['code' => 'invalid_response', 'message' => 'GeekAds sent a response that is not JSON.']];
    }

    private function backoff(int $attempt, ?ResponseInterface $response): int
    {
        $retryAfter = $response?->getHeaderLine('Retry-After');

        if ($retryAfter !== null && ctype_digit($retryAfter)) {
            return min(30_000, (int) $retryAfter * 1000);
        }

        return 500 * (2 ** ($attempt - 1));
    }
}
