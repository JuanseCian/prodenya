<?php

namespace App\Services;

use App\Models\Acta;
use App\Models\DerivacionCaso;
use App\Models\Intervencion;
use App\Models\Legajo;
use App\Models\PuntajeMovimiento;
use App\Models\Tarea;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PuntajeService
{
    /** @var array<int, string> */
    public const ROLES_RANKING = ['operador', 'oficios', 'profesional', 'administrativo'];

    public const PUNTOS_INTERVENCION = 3;

    public const PUNTOS_ACTA = 2;

    public const PUNTOS_ACTA_FIRMADA = 2;

    public const PUNTOS_ACTA_VINCULADA = 2;

    public const PUNTOS_TAREA = 3;

    public const PUNTOS_TAREA_URGENTE = 5;

    public const PUNTOS_TAREA_A_TIEMPO = 1;

    public const PUNTOS_DERIVACION_RESPONDIDA = 2;

    public const PUNTOS_SEGUIMIENTO_AL_DIA = 1;

    public const PUNTOS_CARGA_REUNA = 1;

    public const PUNTOS_RECHAZO_INJUSTIFICADO = -3;

    public const PUNTOS_DERIVACION_SIN_RESPONDER = -2;

    public const PUNTOS_LEGAJO_SIN_SEGUIMIENTO = -2;

    /** @var array<string, string> Nombre de cada evento para mostrarlo en pantalla. */
    public const CONCEPTOS = [
        'intervencion.registrada' => 'Intervenciones registradas',
        'acta.registrada' => 'Actas registradas',
        'acta.firmada' => 'Actas con todas sus firmas',
        'acta.vinculada' => 'Actas vinculadas a un legajo',
        'tarea.completada' => 'Tareas completadas',
        'tarea.a_tiempo' => 'Tareas completadas a tiempo',
        'derivacion.respondida' => 'Derivaciones respondidas a tiempo',
        'legajo.seguimiento_al_dia' => 'Legajos con seguimiento al día',
        'reuna.cargado' => 'Elementos cargados en REUNA',
        'tarea.reabierta' => 'Tareas reabiertas',
        'derivacion.rechazo_injustificado' => 'Rechazos injustificados',
        'derivacion.sin_responder' => 'Derivaciones sin responder',
        'legajo.sin_seguimiento' => 'Legajos sin seguimiento',
        'reuna.desmarcado' => 'Cargas en REUNA desmarcadas',
        'puntaje.correccion' => 'Correcciones de coordinación',
    ];

    /**
     * Reglas vigentes, para mostrarlas junto al puntaje.
     *
     * @return list<array{concepto: string, puntos: string}>
     */
    public static function reglas(): array
    {
        return [
            ['concepto' => 'Intervención registrada (sin acta)', 'puntos' => '+'.self::PUNTOS_INTERVENCION],
            ['concepto' => 'Acta registrada, para su profesional responsable', 'puntos' => '+'.self::PUNTOS_ACTA],
            ['concepto' => 'Acta con todas sus firmas', 'puntos' => '+'.self::PUNTOS_ACTA_FIRMADA],
            ['concepto' => 'Acta vinculada a un legajo', 'puntos' => '+'.self::PUNTOS_ACTA_VINCULADA],
            ['concepto' => 'Tarea completada (urgente: +'.self::PUNTOS_TAREA_URGENTE.')', 'puntos' => '+'.self::PUNTOS_TAREA],
            ['concepto' => 'Tarea completada hasta su fecha límite', 'puntos' => '+'.self::PUNTOS_TAREA_A_TIEMPO],
            ['concepto' => 'Derivación respondida a tiempo (aceptada o rechazada con motivo válido)', 'puntos' => '+'.self::PUNTOS_DERIVACION_RESPONDIDA],
            ['concepto' => 'Legajo a cargo con seguimiento al día durante el mes', 'puntos' => '+'.self::PUNTOS_SEGUIMIENTO_AL_DIA],
            ['concepto' => 'Elemento marcado como cargado en REUNA', 'puntos' => '+'.self::PUNTOS_CARGA_REUNA],
            ['concepto' => 'Derivación rechazada con un motivo no válido', 'puntos' => (string) self::PUNTOS_RECHAZO_INJUSTIFICADO],
            ['concepto' => 'Derivación sin responder al vencer el plazo ('.DerivacionCaso::DIAS_PLAZO_POR_DEFECTO.' días si no tiene fecha límite)', 'puntos' => (string) self::PUNTOS_DERIVACION_SIN_RESPONDER],
            ['concepto' => 'Legajo a cargo que pasa los días sin intervención según su riesgo', 'puntos' => (string) self::PUNTOS_LEGAJO_SIN_SEGUIMIENTO],
            ['concepto' => 'Tarea reabierta', 'puntos' => 'Se descuenta'],
            ['concepto' => 'Rechazo con motivo «Otro»', 'puntos' => 'Lo revisa coordinación'],
            ['concepto' => 'Copias del acta en otros legajos de la familia', 'puntos' => 'No suman'],
        ];
    }

    /**
     * Una tarea suma al completarse. Si se reabre y se vuelve a completar, vuelve a sumar,
     * pero nunca tiene más de una completación vigente a la vez.
     */
    public function registrarTareaCompletada(Tarea $tarea): ?PuntajeMovimiento
    {
        $usuario = $tarea->asignado;

        if (! $usuario || $this->saldoDe($tarea) > 0) {
            return null;
        }

        $puntos = $tarea->prioridad === 'urgente' ? self::PUNTOS_TAREA_URGENTE : self::PUNTOS_TAREA;

        $movimiento = $this->registrar(
            $usuario,
            $puntos,
            'tarea.completada',
            $this->claveDeCiclo($tarea, 'completada'),
            $tarea,
            $tarea->prioridad === 'urgente'
                ? 'Tarea urgente completada.'
                : 'Tarea completada.',
            ['prioridad' => $tarea->prioridad],
        );

        $completada = $tarea->completada_en ?? now();

        if ($tarea->fecha_limite !== null && $this->reglasVigentes($completada) && $completada->lte($tarea->fecha_limite->endOfDay())) {
            $this->registrar(
                $usuario,
                self::PUNTOS_TAREA_A_TIEMPO,
                'tarea.a_tiempo',
                $this->claveDeCiclo($tarea, 'a_tiempo'),
                $tarea,
                'Tarea completada hasta su fecha límite.',
            );
        }

        return $movimiento;
    }

    public function revertirTareaCompletada(Tarea $tarea): ?PuntajeMovimiento
    {
        if ($this->saldoDe($tarea) <= 0) {
            return null;
        }

        $original = $this->movimientosDe($tarea)
            ->where('evento', 'tarea.completada')
            ->latest('id')
            ->first();

        if (! $original) {
            return null;
        }

        return $this->registrar(
            $original->usuario,
            -$this->saldoDe($tarea),
            'tarea.reabierta',
            $this->claveDeCiclo($tarea, 'reabierta'),
            $tarea,
            'Se revirtió el puntaje de una tarea reabierta.',
        );
    }

    public function registrarIntervencion(Intervencion $intervencion): ?PuntajeMovimiento
    {
        $usuario = $intervencion->profesional;

        if (! $usuario) {
            return null;
        }

        return $this->registrar(
            $usuario,
            self::PUNTOS_INTERVENCION,
            'intervencion.registrada',
            "intervencion:{$intervencion->id}:registrada",
            $intervencion,
            'Intervención registrada.',
        );
    }

    /**
     * Puntos de un acta para su profesional responsable. Las copias del acta en los legajos
     * de la red familiar no suman: el trabajo es uno solo.
     */
    public function registrarActa(Acta $acta, User $usuario): void
    {
        if ($this->esCopia($acta)) {
            return;
        }

        $this->registrar(
            $usuario,
            self::PUNTOS_ACTA,
            'acta.registrada',
            "acta:{$acta->id}:registrada",
            $acta,
            'Acta registrada.',
        );

        $this->registrarActaFirmada($acta, $usuario);

        if ($acta->legajo_id !== null) {
            $this->registrarActaVinculada($acta, $usuario);
        }
    }

    /**
     * Un acta suma por sus firmas una sola vez, cuando queda firmada: al guardarla o después.
     */
    public function registrarActaFirmada(Acta $acta, User $usuario): ?PuntajeMovimiento
    {
        if (! $acta->firmado || $this->esCopia($acta)) {
            return null;
        }

        return $this->registrar(
            $usuario,
            self::PUNTOS_ACTA_FIRMADA,
            'acta.firmada',
            "acta:{$acta->id}:firmada",
            $acta,
            'Acta registrada con todas sus firmas.',
        );
    }

    public function registrarActaVinculada(Acta $acta, User $usuario): ?PuntajeMovimiento
    {
        if ($this->esCopia($acta)) {
            return null;
        }

        return $this->registrar(
            $usuario,
            self::PUNTOS_ACTA_VINCULADA,
            'acta.vinculada',
            "acta:{$acta->id}:vinculada",
            $acta,
            'Acta vinculada a un legajo.',
        );
    }

    /**
     * Las reglas por plazos solo valen para lo ocurrido desde su publicación.
     */
    public function reglasVigentes(?CarbonInterface $fecha): bool
    {
        return $fecha !== null && $fecha->gte(self::inicioDeReglas());
    }

    public static function inicioDeReglas(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) config('puntaje.reglas_desde'))->startOfDay();
    }

    /**
     * Deja el puntaje de una derivación de acuerdo con su estado actual: +2 si se respondió
     * a tiempo (aceptada, o rechazada con motivo válido) y −3 si el rechazo no es válido.
     * Se puede llamar las veces que haga falta: si coordinación cambia la valoración,
     * corrige la diferencia.
     */
    public function sincronizarDerivacion(DerivacionCaso $derivacion): void
    {
        $usuario = $derivacion->destinatario;

        if (! $usuario || ! $this->reglasVigentes($derivacion->created_at)) {
            return;
        }

        $respondida = $derivacion->aceptada_en ?? $derivacion->rechazada_en;
        $aTiempo = $respondida !== null
            && $respondida->lte($derivacion->plazo())
            && $this->saldoDeClave("derivacion:{$derivacion->id}:sin_responder") === 0;
        $rechazada = $derivacion->estado === DerivacionCaso::ESTADO_RECHAZADA;
        $valoracion = $derivacion->rechazo_valoracion;

        $respuestaValida = $derivacion->estado === DerivacionCaso::ESTADO_ACEPTADA
            || ($rechazada && $valoracion === DerivacionCaso::VALORACION_VALIDO);

        $this->ajustar(
            $usuario,
            $derivacion,
            "derivacion:{$derivacion->id}:a_tiempo",
            'derivacion.respondida',
            $respuestaValida && $aTiempo ? self::PUNTOS_DERIVACION_RESPONDIDA : 0,
            'Derivación respondida a tiempo.',
        );

        $this->ajustar(
            $usuario,
            $derivacion,
            "derivacion:{$derivacion->id}:rechazo_injustificado",
            'derivacion.rechazo_injustificado',
            $rechazada && $valoracion === DerivacionCaso::VALORACION_INVALIDO ? self::PUNTOS_RECHAZO_INJUSTIFICADO : 0,
            'Derivación rechazada con un motivo no válido.',
        );
    }

    /**
     * Una derivación pendiente cuyo plazo venció resta una sola vez.
     */
    public function registrarDerivacionSinResponder(DerivacionCaso $derivacion): ?PuntajeMovimiento
    {
        $usuario = $derivacion->destinatario;

        if (! $usuario
            || $derivacion->estado !== DerivacionCaso::ESTADO_PENDIENTE
            || ! $this->reglasVigentes($derivacion->created_at)
            || now()->lte($derivacion->plazo())) {
            return null;
        }

        return $this->registrar(
            $usuario,
            self::PUNTOS_DERIVACION_SIN_RESPONDER,
            'derivacion.sin_responder',
            "derivacion:{$derivacion->id}:sin_responder",
            $derivacion,
            'Derivación sin responder al vencer el plazo.',
        );
    }

    /**
     * Un legajo que pasó el umbral de días sin intervención resta una vez por ocasión:
     * la ocasión es la fecha desde la que se cuentan los días.
     */
    public function registrarLegajoSinSeguimiento(Legajo $legajo, User $profesional, CarbonInterface $desde, int $dias): ?PuntajeMovimiento
    {
        return $this->registrar(
            $profesional,
            self::PUNTOS_LEGAJO_SIN_SEGUIMIENTO,
            'legajo.sin_seguimiento',
            "legajo:{$legajo->id}:sin_seguimiento:{$desde->format('Y-m-d')}",
            $legajo,
            "Legajo con {$dias} días sin intervención.",
            ['desde' => $desde->format('Y-m-d'), 'dias' => $dias],
        );
    }

    public function registrarSeguimientoAlDia(Legajo $legajo, User $profesional, CarbonInterface $mes): ?PuntajeMovimiento
    {
        return $this->registrar(
            $profesional,
            self::PUNTOS_SEGUIMIENTO_AL_DIA,
            'legajo.seguimiento_al_dia',
            "legajo:{$legajo->id}:al_dia:{$mes->format('Y-m')}",
            $legajo,
            'Legajo con seguimiento al día en '.$mes->translatedFormat('F Y').'.',
            ['mes' => $mes->format('Y-m')],
        );
    }

    /**
     * Un elemento marcado como cargado en REUNA suma para quien lo marcó. Si se desmarca
     * y se vuelve a marcar, vuelve a sumar, pero nunca más de una vez a la vez.
     */
    public function registrarCargaReuna(User $usuario, string $tipo, int $id, Legajo $legajo): ?PuntajeMovimiento
    {
        $base = "reuna:{$tipo}-{$id}";

        if (! $this->reglasVigentes(now()) || $this->saldoDeClave($base, prefijo: true) > 0) {
            return null;
        }

        return $this->registrar(
            $usuario,
            self::PUNTOS_CARGA_REUNA,
            'reuna.cargado',
            $this->claveSiguiente("{$base}:cargado"),
            $legajo,
            'Elemento cargado en REUNA.',
            ['item' => "{$tipo}-{$id}"],
        );
    }

    public function revertirCargaReuna(string $tipo, int $id, Legajo $legajo): ?PuntajeMovimiento
    {
        $base = "reuna:{$tipo}-{$id}";
        $saldo = $this->saldoDeClave($base, prefijo: true);
        $original = $this->movimientosDeClave($base, prefijo: true)->where('evento', 'reuna.cargado')->latest('id')->first();

        if ($saldo <= 0 || ! $original?->usuario) {
            return null;
        }

        return $this->registrar(
            $original->usuario,
            -$saldo,
            'reuna.desmarcado',
            $this->claveSiguiente("{$base}:desmarcado"),
            $legajo,
            'Se desmarcó un elemento cargado en REUNA.',
            ['item' => "{$tipo}-{$id}"],
        );
    }

    /**
     * Lleva el saldo de una clave al valor deseado: el primer movimiento usa el evento
     * propio; los que revierten o corrigen, «puntaje.correccion».
     */
    private function ajustar(User $usuario, Model $origen, string $base, string $evento, int $deseado, string $descripcion): void
    {
        $saldo = $this->saldoDeClave($base);
        $diferencia = $deseado - $saldo;

        if ($diferencia === 0) {
            return;
        }

        $esCorreccion = $saldo !== 0 || $deseado === 0;

        $this->registrar(
            $usuario,
            $diferencia,
            $esCorreccion ? 'puntaje.correccion' : $evento,
            $this->claveSiguiente($base),
            $origen,
            $esCorreccion ? 'Corrección por cambio en la valoración de coordinación.' : $descripcion,
        );
    }

    /**
     * La primera clave es la base; las siguientes llevan un número («…:2», «…:3»).
     */
    private function claveSiguiente(string $base): string
    {
        $usadas = $this->movimientosDeClave($base)->count();

        return $usadas === 0 ? $base : "{$base}:".($usadas + 1);
    }

    private function saldoDeClave(string $base, bool $prefijo = false): int
    {
        return (int) $this->movimientosDeClave($base, $prefijo)->sum('puntos');
    }

    /**
     * Movimientos de una clave y sus repeticiones numeradas; con $prefijo, todas las que empiezan así.
     *
     * @return Builder<PuntajeMovimiento>
     */
    private function movimientosDeClave(string $base, bool $prefijo = false): Builder
    {
        return PuntajeMovimiento::query()->where(fn (Builder $query) => $query
            ->where('clave', $base)
            ->orWhere('clave', 'like', $prefijo ? "{$base}:%" : "{$base}:_%"));
    }

    /**
     * Copia de un acta en otro legajo: su intervención proviene de la intervención original.
     */
    public function esCopia(Acta $acta): bool
    {
        return $acta->intervencion_id !== null
            && Intervencion::query()
                ->whereKey($acta->intervencion_id)
                ->whereNotNull('intervencion_origen_id')
                ->exists();
    }

    /**
     * Puntos vigentes de una tarea: lo sumado al completarla menos lo revertido al reabrirla.
     */
    public function saldoDe(Tarea $tarea): int
    {
        return (int) $this->movimientosDe($tarea)->sum('puntos');
    }

    /**
     * @return Builder<PuntajeMovimiento>
     */
    private function movimientosDe(Tarea $tarea): Builder
    {
        return PuntajeMovimiento::query()
            ->where('origen_type', $tarea->getMorphClass())
            ->where('origen_id', $tarea->getKey());
    }

    /**
     * Clave única por ciclo: la primera conserva el formato histórico («tarea:7:completada»),
     * las siguientes llevan el número de ciclo («tarea:7:completada:2»).
     */
    private function claveDeCiclo(Tarea $tarea, string $paso): string
    {
        $ciclo = $this->movimientosDe($tarea)->where('evento', "tarea.{$paso}")->count() + 1;

        return "tarea:{$tarea->id}:{$paso}".($ciclo > 1 ? ":{$ciclo}" : '');
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function registrar(
        User $usuario,
        int $puntos,
        string $evento,
        string $clave,
        ?Model $origen,
        string $descripcion,
        array $metadata = [],
    ): ?PuntajeMovimiento {
        if ($puntos === 0) {
            return null;
        }

        return PuntajeMovimiento::query()->firstOrCreate(
            ['clave' => $clave],
            [
                'usuario_id' => $usuario->id,
                'puntos' => $puntos,
                'evento' => $evento,
                'descripcion' => $descripcion,
                'origen_type' => $origen?->getMorphClass(),
                'origen_id' => $origen?->getKey(),
                'metadata' => $metadata === [] ? null : $metadata,
            ],
        );
    }
}
