<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class MensajeEntregadoNotification extends Notification
{
    public function __construct(
        public readonly int $mensajeId,
        public readonly int $conversacionId,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['broadcast'];
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'evento' => 'mensaje_entregado',
            'mensaje_id' => $this->mensajeId,
            'conversacion_id' => $this->conversacionId,
        ];
    }
}
