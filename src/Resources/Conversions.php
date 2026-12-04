<?php

declare(strict_types=1);

namespace GeekAds\Resources;

use GeekAds\Transport;

/**
 * Report what a WhatsApp conversation turned into. When the customer came from a Click-to-WhatsApp ad,
 * GeekAds forwards it to Meta so the ad optimises for buyers, not just chats.
 *
 *   $geekads->conversions()->record('919876543210', 'Purchase', 18999.00, idempotencyKey: "booking-{$id}");
 */
final class Conversions
{
    public const LEAD = 'LeadSubmitted';

    public const QUALIFIED_LEAD = 'QualifiedLead';

    public const PURCHASE = 'Purchase';

    /** @internal */
    public function __construct(private readonly Transport $transport) {}

    /**
     * @return array{id: int, event: string, from_ad: bool, ad_id: string|null, status: string}
     */
    public function record(string $phone, string $event, ?float $value = null, string $currency = 'INR', ?string $idempotencyKey = null): array
    {
        /** @var array{id: int, event: string, from_ad: bool, ad_id: string|null, status: string} */
        return $this->transport->request('POST', 'conversions', array_filter([
            'phone' => $phone,
            'event' => $event,
            'value' => $value,
            'currency' => $value !== null ? $currency : null,
            'idempotency_key' => $idempotencyKey,
        ], static fn ($v) => $v !== null))['data'];
    }
}
