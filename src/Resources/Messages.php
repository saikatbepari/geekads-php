<?php

declare(strict_types=1);

namespace GeekAds\Resources;

use GeekAds\Transport;

final class Messages
{
    /** @internal */
    public function __construct(private readonly Transport $transport) {}

    /**
     * Send an approved template. Works at any time, including outside the 24-hour window.
     *
     * $components uses WhatsApp's format; for simple body variables use $bodyParams instead:
     *   $geekads->messages()->template('919876543210', 'order_update', 'en_US', bodyParams: ['A-1042']);
     *
     * @param  list<string>  $bodyParams  values for {{1}}, {{2}}, … in the body
     * @param  list<array<string, mixed>>  $components  full components (header media, URL buttons, …); appended after $bodyParams
     * @param  string|null  $idempotencyKey  same key → same message, never sent twice. Generated when omitted.
     * @param  array<string, scalar|null>  $metadata  your own data (e.g. an order ID), echoed in responses and webhooks
     * @return array<string, mixed> the message (id, wamid, status, …)
     */
    public function template(
        string $to,
        string $template,
        string $language,
        array $bodyParams = [],
        array $components = [],
        ?string $idempotencyKey = null,
        array $metadata = [],
    ): array {
        if ($bodyParams !== []) {
            array_unshift($components, [
                'type' => 'body',
                'parameters' => array_map(static fn (string $text) => ['type' => 'text', 'text' => $text], array_values($bodyParams)),
            ]);
        }

        return $this->transport->request('POST', 'messages/template', [
            'to' => $to,
            'template' => $template,
            'language' => $language,
            'components' => $components,
            ...($metadata === [] ? [] : ['metadata' => $metadata]),
        ], self::once($idempotencyKey))['data'];
    }

    /**
     * Send free-form text, only within 24 hours of the customer's last message (else error code `outside_window`).
     *
     * @param  list<array{id: string, title: string}>  $buttons  up to 3 quick-reply buttons
     * @param  array<string, scalar|null>  $metadata
     * @return array<string, mixed>
     */
    public function text(
        string $to,
        string $text,
        array $buttons = [],
        ?string $header = null,
        ?string $footer = null,
        ?string $idempotencyKey = null,
        array $metadata = [],
    ): array {
        return $this->transport->request('POST', 'messages/text', array_filter([
            'to' => $to,
            'text' => $text,
            'buttons' => $buttons === [] ? null : $buttons,
            'header' => $header,
            'footer' => $footer,
            'metadata' => $metadata === [] ? null : $metadata,
        ], static fn ($v) => $v !== null), self::once($idempotencyKey))['data'];
    }

    /**
     * Send a photo, video, audio file or document from a public https URL. Like text, only within 24 hours of the
     * customer's last message; outside that, use a template with a media header.
     *
     * @param  array<string, scalar|null>  $metadata
     * @return array<string, mixed>
     */
    public function media(
        string $to,
        string $url,
        ?string $filename = null,
        ?string $caption = null,
        ?string $idempotencyKey = null,
        array $metadata = [],
    ): array {
        return $this->transport->request('POST', 'messages/media', array_filter([
            'to' => $to,
            'url' => $url,
            'filename' => $filename,
            'caption' => $caption,
            'metadata' => $metadata === [] ? null : $metadata,
        ], static fn ($v) => $v !== null), self::once($idempotencyKey))['data'];
    }

    /**
     * Sends a published form (WhatsApp Flow) as a message with a button that opens it. Like text messages,
     * this only reaches customers who wrote in the last 24 hours.
     *
     * @return array<string, mixed>
     */
    public function form(string $to, int $formId, ?string $text = null, ?string $button = null): array
    {
        return $this->transport->request('POST', 'messages/form', array_filter([
            'to' => $to,
            'form_id' => $formId,
            'text' => $text,
            'button' => $button,
        ], static fn ($v) => $v !== null))['data'];
    }

    /**
     * Sends catalog products: one product, up to 30 as a list, or (with no ids) the whole catalog.
     * Only reaches customers who wrote in the last 24 hours.
     *
     * @param  list<string>  $retailerIds  the products' content ids (SKUs) in the catalog
     * @return array<string, mixed>
     */
    public function products(string $to, array $retailerIds = [], ?string $text = null, ?string $header = null): array
    {
        return $this->transport->request('POST', 'messages/products', array_filter([
            'to' => $to,
            'products' => $retailerIds,
            'text' => $text,
            'header' => $header,
        ], static fn ($v) => $v !== null))['data'];
    }

    /** @return array<string, mixed> */
    public function find(int $id): array
    {
        return $this->transport->request('GET', "messages/{$id}")['data'];
    }

    /** @return array<string, string> */
    private static function once(?string $key): array
    {
        return ['Idempotency-Key' => $key ?? bin2hex(random_bytes(16))];
    }
}
