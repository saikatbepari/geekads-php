<?php

declare(strict_types=1);

namespace GeekAds\Resources;

use GeekAds\Transport;

/**
 * Orders customers send from the WhatsApp catalog. New orders also arrive as the `order.received` webhook.
 * Statuses: new, confirmed, shipped, delivered, cancelled.
 */
final class Orders
{
    /** @internal */
    public function __construct(private readonly Transport $transport) {}

    /** @return array{data: list<array<string, mixed>>, meta: array{page: int, last_page: int, total: int}} */
    public function list(?string $status = null, int $page = 1): array
    {
        $query = http_build_query(array_filter(['status' => $status, 'page' => $page > 1 ? $page : null], static fn ($v) => $v !== null));

        /** @var array{data: list<array<string, mixed>>, meta: array{page: int, last_page: int, total: int}} */
        return $this->transport->request('GET', 'orders'.($query !== '' ? '?'.$query : ''));
    }

    /** @return array<string, mixed> */
    public function find(int $id): array
    {
        return $this->transport->request('GET', "orders/{$id}")['data'];
    }

    /**
     * Changes the status and/or payment. With $notify, the customer gets a WhatsApp update (only possible within
     * 24 hours of their last message; the response then says `notified` or gives `notify_error`).
     *
     * @return array{data: array<string, mixed>, notified: bool, notify_error: string|null}
     */
    public function update(int $id, ?string $status = null, ?bool $paid = null, bool $notify = false): array
    {
        /** @var array{data: array<string, mixed>, notified: bool, notify_error: string|null} */
        return $this->transport->request('PATCH', "orders/{$id}", array_filter([
            'status' => $status,
            'paid' => $paid,
            'notify' => $notify ?: null,
        ], static fn ($v) => $v !== null));
    }
}
