<?php

namespace App\Http\Controllers;

use App\Notifications\MensajePrivadoNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificacionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'notificaciones' => $request->user()->notificacionesRecientes(),
            'notificacionesNoLeidas' => $request->user()->avisosSinLeer(),
        ]);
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
