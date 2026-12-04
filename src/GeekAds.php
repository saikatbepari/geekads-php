<?php

declare(strict_types=1);

namespace GeekAds;

use GeekAds\Resources\Contacts;
use GeekAds\Resources\Conversions;
use GeekAds\Resources\Forms;
use GeekAds\Resources\Leads;
use GeekAds\Resources\Messages;
use GeekAds\Resources\Orders;
use GeekAds\Resources\Otp;
use GeekAds\Resources\Products;
use GeekAds\Resources\Templates;
use GeekAds\Resources\WebhookEndpoints;
use Psr\Http\Client\ClientInterface;

/**
 * GeekAds WhatsApp API client.
 *
 *   $geekads = new GeekAds(getenv('GEEKADS_API_KEY'));
 *   $geekads->messages()->template('919876543210', 'order_update', 'en_US', bodyParams: ['A-1042']);
 */
class GeekAds
{
    public const DEFAULT_BASE_URL = 'https://ads.3geeks.in/api/v1';

    private readonly Transport $transport;

    /**
     * @param  string  $apiKey  a workspace API key (GeekAds → API keys)
     * @param  ClientInterface|null  $http  any PSR-18 client; Guzzle by default
     */
    public function __construct(
        string $apiKey,
        string $baseUrl = self::DEFAULT_BASE_URL,
        ?ClientInterface $http = null,
        int $maxRetries = 2,
        float $timeout = 20.0,
        ?callable $sleep = null,
    ) {
        $this->transport = new Transport($baseUrl, $apiKey, $http, $maxRetries, $timeout, $sleep);
    }

    public function messages(): Messages
    {
        return new Messages($this->transport);
    }

    public function otp(): Otp
    {
        return new Otp($this->transport);
    }

    public function contacts(): Contacts
    {
        return new Contacts($this->transport);
    }

    public function conversions(): Conversions
    {
        return new Conversions($this->transport);
    }

    public function products(): Products
    {
        return new Products($this->transport);
    }

    public function orders(): Orders
    {
        return new Orders($this->transport);
    }

    public function leads(): Leads
    {
        return new Leads($this->transport);
    }

    public function forms(): Forms
    {
        return new Forms($this->transport);
    }

    public function templates(): Templates
    {
        return new Templates($this->transport);
    }

    public function webhooks(): WebhookEndpoints
    {
        return new WebhookEndpoints($this->transport);
    }
}
