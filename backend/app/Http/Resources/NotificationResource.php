<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    private const TEXTS = [
        'payment.created' => ['Paiement initié', 'Votre paiement a été initié.'],
        'payment.pending' => ['Paiement en cours', 'Votre paiement est en cours de traitement.'],
        'payment.requires_action' => ['Action requise', 'Une action de votre part est nécessaire pour finaliser le paiement.'],
        'payment.paid' => ['Paiement confirmé', 'Votre paiement a été confirmé.'],
        'payment.failed' => ['Paiement échoué', 'Votre paiement a échoué.'],
        'payment.expired' => ['Paiement expiré', 'Votre paiement a expiré sans être finalisé.'],
        'payment.refunded' => ['Paiement remboursé', 'Ce paiement a été remboursé.'],
        'payment.disputed' => ['Paiement contesté', 'Ce paiement fait l\'objet d\'une contestation.'],
        'dispute.opened' => ['Contestation ouverte', 'Une contestation a été ouverte sur ce paiement.'],
        'dispute.rejected' => ['Contestation rejetée', 'La contestation a été rejetée ; le paiement reste valide.'],
        'dispute.upheld' => ['Contestation acceptée', 'La contestation a été acceptée.'],
        'refund.completed' => ['Remboursement confirmé', 'Votre remboursement a été confirmé.'],
        'settlement.confirmed' => ['Reversement confirmé', 'Un reversement a été effectué sur votre compte.'],
    ];

    public function toArray(Request $request): array
    {
        [$title, $message] = self::TEXTS[$this->type] ?? ['Notification', 'Vous avez une nouvelle notification.'];

        return [
            'id' => (int) $this->id,
            'type' => $this->type,
            'title' => $title,
            'message' => $message,
            'payment' => $this->payment
                ? ['id' => (int) $this->payment->id, 'reference' => $this->payment->reference]
                : null,
            'is_read' => $this->read_at !== null,
            'read_at' => $this->read_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
