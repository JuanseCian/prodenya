<?php

namespace App\Console\Commands;

use App\Models\DerivacionCaso;
use App\Models\Legajo;
use App\Models\PuntajeMovimiento;
use App\Models\User;
use App\Services\LegajoEstadisticasService;
use App\Services\PuntajeService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Controles diarios del puntaje: derivaciones sin responder y legajos sin seguimiento
 * (restan una vez por ocasión) y el bono mensual por seguimiento al día. Se puede correr
 * varias veces: cada movimiento tiene una clave única.
 */
#[Signature('puntaje:controles')]
#[Description('Aplica las restas por derivaciones sin responder y legajos sin seguimiento, y el bono mensual por seguimiento al día')]
class ControlarPuntaje extends Command
{
    public function handle(PuntajeService $puntaje): int
    {
        $inicio = PuntajeService::inicioDeReglas();
        $hoy = CarbonImmutable::today();

        if ($hoy->lt($inicio)) {
            $this->components->info('Las reglas de puntaje empiezan el '.$inicio->format('d/m/Y').'.');

            return self::SUCCESS;
        }

        $derivaciones = $this->derivacionesSinResponder($puntaje, $inicio);
        $sinSeguimiento = $this->legajosSinSeguimiento($puntaje, $inicio, $hoy);
        $alDia = $this->seguimientoAlDia($puntaje, $inicio, $hoy);

        $this->components->info("Derivaciones sin responder: {$derivaciones} · Legajos sin seguimiento: {$sinSeguimiento} · Bonos de seguimiento al día: {$alDia}");

        return self::SUCCESS;
    }

    private function derivacionesSinResponder(PuntajeService $puntaje, CarbonImmutable $inicio): int
    {
        $registradas = 0;

        DerivacionCaso::query()
            ->with('destinatario')
            ->where('estado', DerivacionCaso::ESTADO_PENDIENTE)
            ->where('created_at', '>=', $inicio)
            ->each(function (DerivacionCaso $derivacion) use ($puntaje, &$registradas): void {
                if ($puntaje->registrarDerivacionSinResponder($derivacion)?->wasRecentlyCreated) {
                    $registradas++;
                }
            });

        return $registradas;
    }

    /**
     * Un legajo abierto resta a su profesional principal cuando pasa el umbral de alerta de
     * su nivel de riesgo. Los días se cuentan desde la última intervención o la apertura,
     * pero nunca desde antes del inicio de las reglas.
     */
    private function legajosSinSeguimiento(PuntajeService $puntaje, CarbonImmutable $inicio, CarbonImmutable $hoy): int
    {
        $registradas = 0;

        $this->legajosAbiertos()
            ->withMax('intervenciones as ultima_intervencion', 'fecha_intervencion')
            ->each(function (Legajo $legajo) use ($puntaje, $inicio, $hoy, &$registradas): void {
                $profesional = $legajo->profesional;

                if (! $profesional instanceof User) {
                    return;
                }

                $desde = $this->maximo($this->referencia($legajo, $legajo->getAttribute('ultima_intervencion')), $inicio);
                $dias = (int) $desde->diffInDays($hoy);

                if ($dias >= $this->umbral($legajo)
                    && $puntaje->registrarLegajoSinSeguimiento($legajo, $profesional, $desde, $dias)?->wasRecentlyCreated) {
                    $registradas++;
                }
            });

        return $registradas;
    }

    /**
     * Bono del mes anterior: legajos abiertos todo el mes que no pasaron el umbral ni al
     * empezar ni al terminar el mes, y que no tuvieron resta por seguimiento en el mes.
     */
    private function seguimientoAlDia(PuntajeService $puntaje, CarbonImmutable $inicio, CarbonImmutable $hoy): int
    {
        $mes = $hoy->subMonthNoOverflow()->startOfMonth();
        $finDeMes = $mes->endOfMonth()->startOfDay();

        if ($mes->lt($inicio)) {
            return 0;
        }

        $legajos = $this->legajosAbiertos()
            ->where(fn (Builder $query) => $query
                ->where('fecha_apertura', '<=', $mes)
                ->orWhere(fn (Builder $query) => $query->whereNull('fecha_apertura')->where('creado_en', '<=', $mes)))
            ->withMax(['intervenciones as ultima_al_empezar' => fn (Builder $query) => $query->where('fecha_intervencion', '<=', $mes)], 'fecha_intervencion')
            ->withMax(['intervenciones as ultima_al_terminar' => fn (Builder $query) => $query->where('fecha_intervencion', '<=', $finDeMes)], 'fecha_intervencion')
            ->get();

        $conResta = $this->legajosConRestaEn($legajos, $mes, $finDeMes);
        $registradas = 0;

        foreach ($legajos as $legajo) {
            $profesional = $legajo->profesional;

            if (! $profesional instanceof User) {
                continue;
            }

            $umbral = $this->umbral($legajo);
            $alEmpezar = (int) $this->maximo($this->referencia($legajo, $legajo->getAttribute('ultima_al_empezar')), $inicio)->diffInDays($mes);
            $alTerminar = (int) $this->maximo($this->referencia($legajo, $legajo->getAttribute('ultima_al_terminar')), $inicio)->diffInDays($finDeMes);

            if ($alEmpezar >= $umbral || $alTerminar >= $umbral || in_array($legajo->id, $conResta, true)) {
                continue;
            }

            if ($puntaje->registrarSeguimientoAlDia($legajo, $profesional, $mes)?->wasRecentlyCreated) {
                $registradas++;
            }
        }

        return $registradas;
    }

    /**
     * @return Builder<Legajo>
     */
    private function legajosAbiertos(): Builder
    {
        return Legajo::query()
            ->with('profesional')
            ->where('estado', 'Abierto')
            ->whereNotNull('profesional_id');
    }

    /**
     * @param  Collection<int, Legajo>  $legajos
     * @return list<int>
     */
    private function legajosConRestaEn(Collection $legajos, CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        if ($legajos->isEmpty()) {
            return [];
        }

        return array_values(PuntajeMovimiento::query()
            ->where('evento', 'legajo.sin_seguimiento')
            ->where('origen_type', (new Legajo)->getMorphClass())
            ->whereIn('origen_id', $legajos->modelKeys())
            ->whereBetween('creado_en', [$desde, $hasta->endOfDay()])
            ->pluck('origen_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all());
    }

    private function referencia(Legajo $legajo, mixed $ultimaIntervencion): CarbonImmutable
    {
        $fecha = $ultimaIntervencion ?? $legajo->fecha_apertura ?? $legajo->creado_en ?? now();

        return CarbonImmutable::parse($fecha)->startOfDay();
    }

    private function maximo(CarbonImmutable $fecha, CarbonInterface $otra): CarbonImmutable
    {
        return $fecha->lt($otra) ? CarbonImmutable::parse($otra)->startOfDay() : $fecha;
    }

    private function umbral(Legajo $legajo): int
    {
        $nivel = array_key_exists((string) $legajo->nivel_riesgo, LegajoEstadisticasService::UMBRALES_SEGUIMIENTO)
            ? (string) $legajo->nivel_riesgo
            : 'Bajo';

        return LegajoEstadisticasService::UMBRALES_SEGUIMIENTO[$nivel]['alerta'];
    }
}
