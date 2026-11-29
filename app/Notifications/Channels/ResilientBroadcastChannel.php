<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Channels\BroadcastChannel;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Canal "broadcast" de notificaciones en tiempo real.
 *
 * - Emite de inmediato (conexión de cola "sync") salvo que la notificación pida
 *   otra, así no depende de que haya un worker de colas corriendo.
 * - No interrumpe la petición si el servidor de WebSockets no está disponible:
 *   la notificación ya quedó guardada en la base de datos, así que el fallo se
 *   reporta y el usuario la verá al recargar.
 */
class ResilientBroadcastChannel extends BroadcastChannel
{
    /**
     * @return array<int, mixed>|null
     */
    public function send($notifiable, Notification $notification): ?array
    {
        try {
            $message = $this->getData($notifiable, $notification);

            $event = new BroadcastNotificationCreated(
                $notifiable, $notification, is_array($message) ? $message : $message->data
            );

            $event->onConnection($message instanceof BroadcastMessage && $message->connection ? $message->connection : 'sync');

            if ($message instanceof BroadcastMessage) {
                $event->onQueue($message->queue);
            }

            return $this->events->dispatch($event);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
