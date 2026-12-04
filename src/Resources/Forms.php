<?php

declare(strict_types=1);

namespace GeekAds\Resources;

use GeekAds\Transport;

/** Forms (WhatsApp Flows) built in GeekAds. Send one with $geekads->messages()->form(). */
final class Forms
{
    /** @internal */
    public function __construct(private readonly Transport $transport) {}

    /**
     * @return list<array{id: int, name: string, status: string, button: string, fields: list<array{name: string, label: string, type: string, required: bool}>, responses: int}>
     */
    public function list(): array
    {
        /** @var list<array{id: int, name: string, status: string, button: string, fields: list<array{name: string, label: string, type: string, required: bool}>, responses: int}> */
        return $this->transport->request('GET', 'forms')['data'];
    }

    /**
     * Submitted answers, newest first, 50 per page. New submissions also arrive as the `form.submitted` webhook.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{page: int, last_page: int, total: int}}
     */
    public function responses(int $formId, int $page = 1): array
    {
        /** @var array{data: list<array<string, mixed>>, meta: array{page: int, last_page: int, total: int}} */
        return $this->transport->request('GET', "forms/{$formId}/responses?page={$page}");
    }
}
