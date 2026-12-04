<?php

declare(strict_types=1);

namespace GeekAds\Resources;

use GeekAds\Transport;

/** Products of the Meta catalog connected to the workspace (synced by GeekAds). Send them with $geekads->messages()->products(). */
final class Products
{
    /** @internal */
    public function __construct(private readonly Transport $transport) {}

    /**
     * @return array{data: list<array{retailer_id: string, name: string, description: string|null, price: float|null, sale_price: float|null, currency: string|null, image_url: string|null, url: string|null, in_stock: bool}>, meta: array{page: int, last_page: int, total: int}}
     */
    public function list(?string $search = null, int $page = 1): array
    {
        $query = http_build_query(array_filter(['search' => $search, 'page' => $page > 1 ? $page : null], static fn ($v) => $v !== null));

        /** @var array{data: list<array{retailer_id: string, name: string, description: string|null, price: float|null, sale_price: float|null, currency: string|null, image_url: string|null, url: string|null, in_stock: bool}>, meta: array{page: int, last_page: int, total: int}} */
        return $this->transport->request('GET', 'products'.($query !== '' ? '?'.$query : ''));
    }
}
