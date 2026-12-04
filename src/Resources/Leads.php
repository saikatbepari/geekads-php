<?php

declare(strict_types=1);

namespace GeekAds\Resources;

use GeekAds\Transport;

/** Facebook/Instagram lead-form leads that reached GeekAds. New ones also arrive as the `lead.received` webhook. */
final class Leads
{
    /** @internal */
    public function __construct(private readonly Transport $transport) {}

    /** @return array{data: list<array<string, mixed>>, meta: array{page: int, last_page: int, total: int}} */
    public function list(int $page = 1): array
    {
        /** @var array{data: list<array<string, mixed>>, meta: array{page: int, last_page: int, total: int}} */
        return $this->transport->request('GET', 'leads'.($page > 1 ? "?page={$page}" : ''));
    }
}
