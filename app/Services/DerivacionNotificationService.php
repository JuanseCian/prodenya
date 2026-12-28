<?php

namespace App\Services;

use App\Models\Conversacion;
use App\Models\DerivacionCaso;
use App\Models\Legajo;
use App\Models\User;
use App\Notifications\DerivacionCasoNotification;
use App\Notifications\DerivacionVencimientoNotification;

class DerivacionNotificationService
{
    /**
     * Días antes del vencimiento (y el día mismo, con 0) en los que se avisa.
     *
     * @var array<int, int>
     */
    public const UMBRALES_DIAS = [3, 1, 0];

    public function notificar(
        DerivacionCaso $derivacion,
        Legajo $legajo,
        User $solicitante,
        User $destinatario,
    ): void {
        $conversacion = Conversacion::query()
            ->where('tipo', 'directa')
            ->whereHas('usuarios', fn ($query) => $query->whereKey($solicitante->id))
            ->whereHas('usuarios', fn ($query) => $query->whereKey($destinatario->id))
            ->withCount('usuarios')
            ->get()
            ->first(fn (Conversacion $conversacion) => $conversacion->usuarios_count === 2);

        if (! $conversacion) {
            $conversacion = Conversacion::create([
                'tipo' => 'directa',
                'creado_por' => $solicitante->id,
            ]);

            $conversacion->usuarios()->attach([
                $solicitante->id => ['ultimo_leido_en' => now()],
                $destinatario->id => ['ultimo_leido_en' => null],
            ]);
        }

        $mensaje = $conversacion->mensajes()->create([
            'usuario_id' => $solicitante->id,
            'cuerpo' => "Nueva derivación del legajo {$legajo->numero_legajo}.\n\n"
                ."Motivo: {$derivacion->motivo}.\n"
                ."Modo: {$derivacion->modo}."
                .($derivacion->detalle ? "\nDetalle: {$derivacion->detalle}." : '')
                .($derivacion->fecha_limite ? "\nFecha límite: {$derivacion->fecha_limite->format('d/m/Y H:i')}." : ''),
        ]);

        $mensaje->recursos()->create([
            'tipo_recurso' => 'legajo',
            'recurso_id' => $legajo->id,
        ]);

        $conversacion->update(['ultimo_mensaje_en' => now()]);
        $derivacion->conversaciones()->syncWithoutDetaching([$conversacion->id]);

        $destinatario->notify(new DerivacionCasoNotification(
            evento: 'derivacion_recibida',
            titulo: 'Nueva derivación',
            mensaje: "Recibiste una derivación del legajo {$legajo->numero_legajo}.",
            url: route('legajos.show', ['legajo' => $legajo, 'derivacion' => $derivacion->id]),
            legajoId: $legajo->id,
            derivacionId: $derivacion->id,
        ));
    }

    public function notificarCancelacion(DerivacionCaso $derivacion, User $actor, ?string $motivo = null): void
    {
        $derivacion->loadMissing(['solicitante', 'destinatario', 'legajo']);

        $mensaje = "La derivación del legajo {$derivacion->legajo->numero_legajo} fue cancelada por {$actor->name}"
            .($motivo ? " {$motivo}." : '.');

        collect([$derivacion->solicitante, $derivacion->destinatario])
            ->filter(fn (?User $usuario): bool => $usuario !== null && $usuario->id !== $actor->id)
            ->unique('id')
            ->each(fn (User $usuario) => $usuario->notify(new DerivacionCasoNotification(
                evento: 'derivacion_cancelada',
                titulo: 'Derivación cancelada',
                mensaje: $mensaje,
                url: route('legajos.show', ['legajo' => $derivacion->legajo, 'derivacion' => $derivacion->id]),
                legajoId: $derivacion->legajo_id,
                derivacionId: $derivacion->id,
            )));
    }

    public function avisarVencimientosProximos(): int
    {
        $avisadas = 0;

        foreach (self::UMBRALES_DIAS as $diasRestantes) {
            $derivaciones = DerivacionCaso::query()
                ->where('estado', DerivacionCaso::ESTADO_PENDIENTE)
                ->whereNotNull('fecha_limite')
                ->whereDate('fecha_limite', today()->addDays($diasRestantes))
                ->with(['legajo', 'solicitante', 'destinatario'])
                ->get();

            foreach ($derivaciones as $derivacion) {
                if ($this->avisarDerivacion($derivacion, $diasRestantes)) {
                    $avisadas++;
                }
            }
        }

        return $avisadas;
    }

    private function avisarDerivacion(DerivacionCaso $derivacion, int $diasRestantes): bool
    {
        $legajo = $derivacion->legajo;

        $destinatarios = collect([$derivacion->destinatario, $derivacion->solicitante])
            ->filter()
            ->unique('id');

        if ($destinatarios->isEmpty()) {
            return false;
        }

        $mensaje = $diasRestantes > 0
            ? "La derivación del legajo {$legajo->numero_legajo} vence en {$diasRestantes} ".($diasRestantes === 1 ? 'día' : 'días').'.'
            : "La derivación del legajo {$legajo->numero_legajo} vence hoy.";

        $destinatarios->each(fn (User $usuario) => $usuario->notify(new DerivacionVencimientoNotification(
            titulo: $diasRestantes > 0 ? 'Derivación por vencer' : 'Derivación vence hoy',
            mensaje: $mensaje,
            url: route('legajos.show', ['legajo' => $legajo, 'derivacion' => $derivacion->id]),
            legajoId: $legajo->id,
            derivacionId: $derivacion->id,
            diasRestantes: $diasRestantes,
        )));

        return true;
    }
}
