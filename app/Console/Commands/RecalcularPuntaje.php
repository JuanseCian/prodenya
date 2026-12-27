<?php

namespace App\Console\Commands;

use App\Models\Acta;
use App\Models\AuditoriaEvento;
use App\Models\PuntajeMovimiento;
use App\Models\Tarea;
use App\Models\User;
use App\Services\ActaService;
use App\Services\PuntajeService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Corrige el puntaje ya registrado con las reglas actuales:
 *  - las copias de un acta en otros legajos de la familia no suman;
 *  - los puntos de un acta son de su profesional responsable;
 *  - un acta firmada después de guardarla suma sus puntos de firma;
 *  - una tarea completada tiene su completación vigente, y una reabierta no.
 *
 * Sin --aplicar corre todo dentro de una transacción que se descarta: muestra el resultado exacto sin guardar nada.
 */
#[Signature('puntaje:recalcular {--aplicar : Guarda los cambios. Sin esta opción solo muestra qué cambiaría}')]
#[Description('Corrige el puntaje histórico: copias de actas, responsable del acta, firmas posteriores y tareas completadas de nuevo')]
class RecalcularPuntaje extends Command
{
    /** @var array<string, int> */
    private array $cambios = [
        'Copias de actas que dejaron de sumar' => 0,
        'Puntos de actas pasados al profesional responsable' => 0,
        'Actas firmadas después que suman su firma' => 0,
        'Tareas con su puntaje vigente corregido' => 0,
    ];

    public function handle(PuntajeService $puntaje, ActaService $actas): int
    {
        $aplicar = (bool) $this->option('aplicar');
        $antes = $this->totalesPorUsuario();

        DB::beginTransaction();

        try {
            $this->corregirActas($puntaje, $actas);
            $this->sumarFirmasPosteriores($puntaje, $actas);
            $this->corregirTareas($puntaje);

            $despues = $this->totalesPorUsuario();

            if ($aplicar) {
                AuditoriaEvento::registrar('puntaje.recalculado', null, ['totales' => $antes], [
                    'totales' => $despues,
                    'cambios' => $this->cambios,
                ]);
                DB::commit();
            } else {
                DB::rollBack();
            }
        } catch (Throwable $exception) {
            DB::rollBack();
            report($exception);
            $this->error('No se pudo recalcular el puntaje: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->table(['Corrección', 'Movimientos'], collect($this->cambios)->map(fn (int $cantidad, string $correccion) => [$correccion, $cantidad])->values()->all());
        $this->mostrarDiferencias($antes, $despues);

        if ($aplicar) {
            $this->info('Puntaje recalculado y guardado.');
        } else {
            $this->warn('Simulación: no se guardó nada. Para aplicar los cambios, corré: php artisan puntaje:recalcular --aplicar');
        }

        return self::SUCCESS;
    }

    /**
     * Quita los puntos de las copias y pasa los del acta original a su responsable.
     */
    private function corregirActas(PuntajeService $puntaje, ActaService $actas): void
    {
        $movimientos = PuntajeMovimiento::query()
            ->where('origen_type', (new Acta)->getMorphClass())
            ->get();
        $actasPorId = Acta::query()
            ->whereIn('id', $movimientos->pluck('origen_id')->unique())
            ->get()
            ->keyBy('id');

        foreach ($movimientos as $movimiento) {
            $acta = $actasPorId->get($movimiento->origen_id);

            if (! $acta instanceof Acta) {
                continue;
            }

            if ($puntaje->esCopia($acta)) {
                $movimiento->delete();
                $this->cambios['Copias de actas que dejaron de sumar']++;

                continue;
            }

            $responsable = $actas->responsableDe($acta);

            if ($responsable && $movimiento->usuario_id !== $responsable->id) {
                $movimiento->update(['usuario_id' => $responsable->id]);
                $this->cambios['Puntos de actas pasados al profesional responsable']++;
            }
        }
    }

    /**
     * Actas que ya sumaban por registrarse y quedaron firmadas después, sin sus puntos de firma.
     */
    private function sumarFirmasPosteriores(PuntajeService $puntaje, ActaService $actas): void
    {
        $registradas = PuntajeMovimiento::query()->where('evento', 'acta.registrada')->select('origen_id');
        $firmadas = PuntajeMovimiento::query()->where('evento', 'acta.firmada')->select('origen_id');

        Acta::query()
            ->where('firmado', true)
            ->whereIn('id', $registradas)
            ->whereNotIn('id', $firmadas)
            ->each(function (Acta $acta) use ($puntaje, $actas) {
                $responsable = $actas->responsableDe($acta);
                $movimiento = $responsable ? $puntaje->registrarActaFirmada($acta, $responsable) : null;

                if ($movimiento?->wasRecentlyCreated) {
                    $movimiento->forceFill(['creado_en' => $acta->actualizado_en ?? $acta->creado_en])->save();
                    $this->cambios['Actas firmadas después que suman su firma']++;
                }
            });
    }

    /**
     * Solo revisa tareas que ya tienen puntaje: las completadas antes de que existiera el ranking no se premian ahora.
     */
    private function corregirTareas(PuntajeService $puntaje): void
    {
        $conPuntaje = PuntajeMovimiento::query()
            ->where('origen_type', (new Tarea)->getMorphClass())
            ->select('origen_id');

        Tarea::query()
            ->with('asignado')
            ->whereIn('id', $conPuntaje)
            ->each(function (Tarea $tarea) use ($puntaje) {
                $saldo = $puntaje->saldoDe($tarea);

                if ($tarea->estado === 'completada' && $saldo <= 0) {
                    $movimiento = $puntaje->registrarTareaCompletada($tarea);
                    $movimiento?->forceFill(['creado_en' => $tarea->completada_en ?? now()])->save();
                } elseif ($tarea->estado !== 'completada' && $saldo > 0) {
                    $movimiento = $puntaje->revertirTareaCompletada($tarea);
                } else {
                    return;
                }

                if ($movimiento) {
                    $this->cambios['Tareas con su puntaje vigente corregido']++;
                }
            });
    }

    /**
     * @return array<int, int>
     */
    private function totalesPorUsuario(): array
    {
        return PuntajeMovimiento::query()
            ->selectRaw('usuario_id, SUM(puntos) as total')
            ->groupBy('usuario_id')
            ->pluck('total', 'usuario_id')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    /**
     * Muestra solo el id y el rol de cada usuario, sin nombres.
     *
     * @param  array<int, int>  $antes
     * @param  array<int, int>  $despues
     */
    private function mostrarDiferencias(array $antes, array $despues): void
    {
        $usuarios = collect(array_keys($antes + $despues))
            ->filter(fn (int $id) => ($antes[$id] ?? 0) !== ($despues[$id] ?? 0))
            ->values();

        if ($usuarios->isEmpty()) {
            $this->line('Ningún usuario cambia de puntaje.');

            return;
        }

        $roles = User::query()->with('rol:id,nombre')->whereIn('id', $usuarios)->get()->mapWithKeys(fn (User $usuario) => [$usuario->id => $usuario->rol?->nombre]);

        $this->table(
            ['Usuario (id)', 'Rol', 'Antes', 'Después', 'Diferencia'],
            $usuarios->map(fn (int $id) => [
                $id,
                $roles[$id] ?? '-',
                $antes[$id] ?? 0,
                $despues[$id] ?? 0,
                sprintf('%+d', ($despues[$id] ?? 0) - ($antes[$id] ?? 0)),
            ])->all(),
        );
    }
}
