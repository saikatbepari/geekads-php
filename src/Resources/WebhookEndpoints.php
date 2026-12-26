<?php

declare(strict_types=1);

namespace GeekAds\Resources;

use GeekAds\Transport;

final class WebhookEndpoints
{
    public const MESSAGE_RECEIVED = 'message.received';

    public const MESSAGE_STATUS = 'message.status';

    /** @internal */
    public function __construct(private readonly Transport $transport) {}

    /**
     * Register an https endpoint. The returned `secret` is shown once: store it to verify deliveries.
     *
     * @param  list<string>  $events  default: all
     * @param  bool  $onlyThisKey  message events only for messages sent with this API key, and replies to them
     * @return array{id: int, url: string, events: list<string>, active: bool, secret: string}
     */
    public function create(string $url, array $events = ['*'], bool $onlyThisKey = false): array
    {
        /** @var array{id: int, url: string, events: list<string>, active: bool, secret: string} */
        return $this->transport->request('POST', 'webhooks', ['url' => $url, 'events' => $events, ...($onlyThisKey ? ['only_this_key' => true] : [])])['data'];
    }

    /** @return list<array<string, mixed>> */
    public function list(): array
    {
        return $this->transport->request('GET', 'webhooks')['data'];
    }

    public function delete(int $id): void
    {
        $this->transport->request('DELETE', "webhooks/{$id}");
    }
}
