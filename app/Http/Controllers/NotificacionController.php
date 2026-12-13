<?php

namespace App\Http\Controllers;

use App\Notifications\MensajePrivadoNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class NotificacionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'notificaciones' => $request->user()->notificacionesRecientes(),
            'notificacionesNoLeidas' => $request->user()->avisosSinLeer(),
        ]);
    }

    /**
     * Notificaciones sin leer que el usuario recibió mientras no estaba conectado,
     * para mostrarlas como burbujas al ingresar. Los mensajes privados se agrupan
     * por conversación; el resto se devuelve una por una. Más recientes primero.
     *
     * Cada elemento: array{id: string, ids: list<string>, evento: ?string,
     * titulo: string, mensaje: ?string, url: ?string}
     */
    public function pendientes(Request $request): JsonResponse
    {
        $notificaciones = $request->user()->unreadNotifications()
            ->latest()
            ->limit(100)
            ->get();

        [$mensajes, $otras] = $notificaciones->partition(
            fn (DatabaseNotification $notificacion): bool => $notificacion->type === MensajePrivadoNotification::class,
        );

        $conversaciones = $mensajes
            ->groupBy(fn (DatabaseNotification $notificacion): int => (int) ($notificacion->data['conversacion_id'] ?? 0))
            ->map(function (Collection $grupo): array {
                $ultima = $grupo->first();
                $cantidad = $grupo->count();
                $remitente = $ultima->data['remitente']
                    ?? Str::after((string) ($ultima->data['titulo'] ?? ''), 'Nuevo mensaje de ');

                return [
                    'id' => $ultima->id,
                    'ids' => $grupo->pluck('id')->values()->all(),
                    'evento' => 'mensaje_privado',
                    'titulo' => $cantidad === 1
                        ? "Nuevo mensaje de {$remitente}"
                        : "{$cantidad} mensajes nuevos de {$remitente}",
                    'mensaje' => $ultima->data['mensaje'] ?? null,
                    'url' => $ultima->data['url'] ?? null,
                    'recibida' => $ultima->created_at,
                ];
            });

        $avisos = $otras->map(fn (DatabaseNotification $notificacion): array => [
            'id' => $notificacion->id,
            'ids' => [$notificacion->id],
            'evento' => $notificacion->data['evento'] ?? null,
            'titulo' => $notificacion->data['titulo'] ?? 'Nueva notificación',
            'mensaje' => $notificacion->data['mensaje'] ?? null,
            'url' => $notificacion->data['url'] ?? null,
            'recibida' => $notificacion->created_at,
        ]);

        $pendientes = $conversaciones->values()
            ->concat($avisos->values())
            ->sortByDesc('recibida')
            ->map(fn (array $pendiente): array => Arr::except($pendiente, 'recibida'))
            ->values();

        return response()->json($pendientes);
    }

    public function marcarLeida(Request $request, DatabaseNotification $notification): RedirectResponse|JsonResponse
    {
        $this->autorizarNotificacion($request, $notification);
        $notification->markAsRead();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back();
    }

    public function marcarTodasLeidas(Request $request): RedirectResponse|JsonResponse
    {
        $request->user()->unreadNotifications()
            ->where('type', '!=', MensajePrivadoNotification::class)
            ->update(['read_at' => now()]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back();
    }

    private function autorizarNotificacion(Request $request, DatabaseNotification $notification): void
    {
        abort_unless(
            $notification->notifiable_type === $request->user()::class
                && (int) $notification->notifiable_id === $request->user()->id,
            403,
        );
    }
}
