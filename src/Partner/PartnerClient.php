<?php

declare(strict_types=1);

namespace GeekAds\Partner;

use GeekAds\Transport;
use Psr\Http\Client\ClientInterface;

/**
 * GeekAds Partner API: give each of your customers their own GeekAds workspace.
 *
 *   $partner = new PartnerClient(getenv('GEEKADS_PARTNER_KEY'), getenv('GEEKADS_PARTNER_SECRET'));
 *   $result = $partner->provision('agency-17', 'Sea Breeze Travels', 'ravi@seabreeze.in', 'Ravi Kumar');
 *   // store $result['api_key'] (returned once) with the agency
 *   $link = $partner->connectLink('agency-17', 'https://yourapp.example/settings/whatsapp');
 */
final class PartnerClient
{
    public const DEFAULT_BASE_URL = 'https://ads.3geeks.in/api/partner';

    private readonly Transport $transport;

    public function __construct(
        private readonly string $key,
        private readonly string $secret,
        string $baseUrl = self::DEFAULT_BASE_URL,
        ?ClientInterface $http = null,
        ?callable $sleep = null,
    ) {
        $this->transport = new Transport($baseUrl, null, $http, 0, 20.0, $sleep);
    }

    /**
     * Create the workspace for one of your customers, or get the existing one. Safe to call repeatedly.
     *
     * @return array{workspace: array<string, mixed>, api_key: string|null}  api_key only on creation
     */
    public function provision(string $externalId, string $name, string $ownerEmail, string $ownerName): array
    {
        /** @var array{workspace: array<string, mixed>, api_key: string|null} */
        return $this->call('POST', '/v1/workspaces', [
            'external_id' => $externalId,
            'name' => $name,
            'owner' => ['email' => $ownerEmail, 'name' => $ownerName],
        ])['data'];
    }

    /** @return array<string, mixed> */
    public function workspace(string $externalId): array
    {
        return $this->call('GET', '/v1/workspaces/'.rawurlencode($externalId))['data']['workspace'];
    }

    public function rotateKey(string $externalId, bool $revokeExisting = false): string
    {
        return (string) $this->call('POST', '/v1/workspaces/'.rawurlencode($externalId).'/api-keys', ['revoke_existing' => $revokeExisting])['data']['api_key'];
    }

    /**
     * A 30-minute link where your customer connects their own WhatsApp number. Afterwards they return to
     * $returnUrl with ?geekads_status=connected|failed. Its host must be registered with GeekAds.
     *
     * @return array{url: string, expires_at: string}
     */
    public function connectLink(string $externalId, string $returnUrl): array
    {
        /** @var array{url: string, expires_at: string} */
        return $this->call('POST', '/v1/workspaces/'.rawurlencode($externalId).'/connect-link', ['return_url' => $returnUrl])['data'];
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, ?array $body = null): array
    {
        $raw = $body === null ? '' : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));

        return $this->transport->send($method, $path, $raw, [
            'X-Partner-Key' => $this->key,
            'X-Partner-Timestamp' => $timestamp,
            'X-Partner-Nonce' => $nonce,
            'X-Partner-Signature' => Signature::sign(Signature::canonical($method, $path, $timestamp, $nonce, $raw), $this->secret),
        ]);
    }
}
