<?php

declare(strict_types=1);

namespace GeekAds\Resources;

use GeekAds\Transport;

final class Contacts
{
    /** @internal */
    public function __construct(private readonly Transport $transport) {}

    /**
     * Create or update a contact by phone number. Groups are given by name and created when missing.
     *
     * @param  array{name?: string, email?: string, custom_fields?: array<string, scalar>, groups?: list<string>, opted_out?: bool}  $attributes
     * @return array<string, mixed>
     */
    public function upsert(string $phone, array $attributes = []): array
    {
        return $this->transport->request('PUT', 'contacts', ['phone' => $phone, ...$attributes])['data'];
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{current_page: int, last_page: int, total: int}}
     */
    public function list(?string $search = null, int $page = 1, int $perPage = 50): array
    {
        $query = http_build_query(array_filter(['search' => $search, 'page' => $page, 'per_page' => $perPage], static fn ($v) => $v !== null));

        /** @var array{data: list<array<string, mixed>>, meta: array{current_page: int, last_page: int, total: int}} */
        return $this->transport->request('GET', 'contacts?'.$query);
    }
}
