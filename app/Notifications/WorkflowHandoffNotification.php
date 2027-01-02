<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class WorkflowHandoffNotification extends Notification
{
    /**
     * @param  array{
     *     kind: 'po_sent_to_warehouse'|'packing_completed'|'customer_po_submitted',
     *     title: string,
     *     message: string,
     *     url: string,
     *     supply_order_id?: int|null,
     *     customer_id?: int|null,
     *     order_number?: string|null,
     *     nota_number?: string|null,
     *     actor_name?: string|null
     * }  $payload
     */
    public function __construct(
        public readonly array $payload,
    ) {}

    /**
     * Kanal notifikasi in-app (tanpa WA/email otomatis).
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, int|string|null>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->payload['kind'],
            'title' => $this->payload['title'],
            'message' => $this->payload['message'],
            'url' => $this->payload['url'],
            'supply_order_id' => $this->payload['supply_order_id'] ?? null,
            'customer_id' => $this->payload['customer_id'] ?? null,
            'order_number' => $this->payload['order_number'] ?? null,
            'nota_number' => $this->payload['nota_number'] ?? null,
            'actor_name' => $this->payload['actor_name'] ?? null,
        ];
    }
}
