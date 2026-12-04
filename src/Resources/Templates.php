<?php

declare(strict_types=1);

namespace GeekAds\Resources;

use GeekAds\Transport;

final class Templates
{
    /** @internal */
    public function __construct(private readonly Transport $transport) {}

    /**
     * @param  string|null  $status  e.g. "approved"
     * @return list<array{name: string, language: string, category: string|null, status: string, components: list<array<string, mixed>>}>
     */
    public function list(?string $status = null): array
    {
        /** @var list<array{name: string, language: string, category: string|null, status: string, components: list<array<string, mixed>>}> */
        return $this->transport->request('GET', 'templates'.($status !== null ? '?status='.rawurlencode($status) : ''))['data'];
    }
}
