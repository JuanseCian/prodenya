<?php

namespace App\Services\Reuna;

use App\Models\CoberturaSalud;
use App\Models\Intervencion;
use App\Models\Legajo;
use App\Models\MedidaAbrigo;
use App\Models\SubProblematica;
use App\Models\User;
use PhpOffice\PhpWord\PhpWord;

/**
 * Ficha de carga para REUNA: los datos del legajo agrupados en el orden de Prodenya,
 * para copiarlos campo por campo en el formulario provincial. Respeta las secciones
 * que ve el usuario y nunca incluye datos de otros sistemas (Género, Entramados).
 */
class ReunaFichaService
{
    private const GENEROS = [
        'M' => 'Masculino',
        'F' => 'Femenino',
        'X' => 'X (no binario)',
        'NO_ESPECIFICA' => 'No especifica',
    ];

    private const TIPOS_COBERTURA = [
        'municipal' => 'Municipal',
        'obra_social' => 'Obra social',
        'prepaga' => 'Prepaga',
        'pami_publica' => 'PAMI / pública',
        'otra' => 'Otra',
        'sin_cobertura' => 'Sin cobertura',
    ];

    /** Intervenciones que entran en la ficha, de la más reciente a la más antigua. */
    private const MAXIMO_INTERVENCIONES = 100;

    /**
     * @return list<array{clave: string, titulo: string, campos: list<array{etiqueta: string, valor: string}>}>
     */
    public function datos(Legajo $legajo, User $usuario): array
    {
        $legajo->loadMissing([
            'persona.localidad.provincia',
            'persona.barrio',
            'problematicas',
            'responsablesActivos.usuario',
        ]);

        $grupos = [
            $this->grupoLegajo($legajo, $usuario),
            $usuario->puedeVerSeccionLegajo('persona') ? $this->grupoPersona($legajo) : null,
            $usuario->puedeVerSeccionLegajo('persona') ? $this->grupoSalud($legajo) : null,
            $usuario->puedeVerSeccionLegajo('medidas_abrigo') ? $this->grupoMedidas($legajo) : null,
            $usuario->puedeVerSeccionLegajo('auh') ? $this->grupoAuh($legajo) : null,
            ...($usuario->puedeVerSeccionLegajo('intervenciones') ? $this->gruposIntervenciones($legajo) : []),
        ];

        return array_values(array_filter(
            $grupos,
            fn (?array $grupo) => $grupo !== null && $grupo['campos'] !== [],
        ));
    }

    /**
     * La misma ficha en Word, para el paquete y la descarga.
     */
    public function documentoWord(Legajo $legajo, User $usuario): PhpWord
    {
        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(11);
        $section = $phpWord->addSection();
        $section->addText('Ficha de carga para REUNA', ['size' => 16, 'bold' => true], ['spaceAfter' => 60]);
        $section->addText("Legajo N.º {$legajo->numero_legajo} · generada el ".now()->format('d/m/Y'), ['size' => 9, 'color' => '5D6F78'], ['spaceAfter' => 240]);

        foreach ($this->datos($legajo, $usuario) as $grupo) {
            $section->addText($grupo['titulo'], ['size' => 13, 'bold' => true], ['spaceBefore' => 200, 'spaceAfter' => 100]);

            foreach ($grupo['campos'] as $campo) {
                $linea = $section->addTextRun(['spaceAfter' => 60]);
                $linea->addText("{$campo['etiqueta']}: ", ['bold' => true]);
                $linea->addText($campo['valor']);
            }
        }

        return $phpWord;
    }

    /**
     * @return array{clave: string, titulo: string, campos: list<array{etiqueta: string, valor: string}>}
     */
    private function grupoLegajo(Legajo $legajo, User $usuario): array
    {
        $campos = [
            'Número de legajo' => $legajo->numero_legajo,
            'Fecha de apertura' => $legajo->fecha_apertura?->format('d/m/Y'),
        ];

        if ($usuario->puedeVerSeccionLegajo('seguimiento')) {
            $campos['Estado'] = $legajo->estado;
            $campos['Nivel de riesgo'] = $legajo->nivel_riesgo;
            $campos['Institución que deriva'] = $legajo->origen_derivacion;
        }

        if ($usuario->puedeVerSeccionLegajo('situacion')) {
            $problematica = $legajo->problematicaVigente();
            $subId = $problematica?->pivot?->sub_problematica_id;

            $campos['Problemática'] = $problematica?->nombre;
            $campos['Sub-problemática'] = $subId ? SubProblematica::query()->whereKey($subId)->value('nombre') : null;
            $campos['Especificación'] = $problematica?->pivot?->detalle;
        }

        if ($usuario->puedeVerSeccionLegajo('derivaciones')) {
            $campos['Responsables'] = $legajo->responsablesActivos
                ->sortByDesc('es_principal')
                ->map(fn ($responsable) => $responsable->usuario?->name)
                ->filter()
                ->implode(', ');
        }

        return $this->grupo('legajo', 'Legajo', $campos);
    }

    /**
     * @return array{clave: string, titulo: string, campos: list<array{etiqueta: string, valor: string}>}
     */
    private function grupoPersona(Legajo $legajo): array
    {
        $persona = $legajo->persona;

        if ($persona === null) {
            return $this->grupo('persona', 'Niña, niño o adolescente', []);
        }

        $cud = $legajo->cudActual()->first();

        return $this->grupo('persona', 'Niña, niño o adolescente', [
            'Apellido' => $persona->apellido,
            'Nombre' => $persona->nombre,
            'DNI' => $persona->dni ?: 'Sin DNI'.($persona->motivo_sin_dni ? " ({$persona->motivo_sin_dni})" : ''),
            'Fecha de nacimiento' => $persona->fecha_nacimiento?->format('d/m/Y'),
            'Edad' => $persona->edad !== null ? "{$persona->edad} años" : null,
            'Género' => self::GENEROS[$persona->genero] ?? $persona->genero,
            'Domicilio' => $persona->domicilio(),
            'Barrio' => $persona->barrio?->nombre,
            'Localidad' => $persona->localidad?->nombre,
            'Provincia' => $persona->localidad?->provincia?->nombre,
            'Teléfono' => $persona->telefono,
            'CUD' => $cud ? trim("N.º {$cud->numero_cud}".($cud->fecha_vencimiento ? ' · vence '.$cud->fecha_vencimiento->format('d/m/Y') : '')) : null,
        ]);
    }

    /**
     * @return array{clave: string, titulo: string, campos: list<array{etiqueta: string, valor: string}>}
     */
    private function grupoSalud(Legajo $legajo): array
    {
        /** @var CoberturaSalud|null $cobertura */
        $cobertura = $legajo->persona?->coberturaSaludActual()->latest('creado_en')->first();

        if ($cobertura === null) {
            return $this->grupo('salud', 'Cobertura de salud', []);
        }

        return $this->grupo('salud', 'Cobertura de salud', [
            'Tipo' => self::TIPOS_COBERTURA[$cobertura->tipo] ?? $cobertura->tipo,
            'Entidad' => $cobertura->entidad,
            'Plan' => $cobertura->plan,
            'Programa' => $cobertura->programa,
            'Número de afiliado' => $cobertura->numero_afiliado,
        ]);
    }

    /**
     * @return array{clave: string, titulo: string, campos: list<array{etiqueta: string, valor: string}>}
     */
    private function grupoMedidas(Legajo $legajo): array
    {
        $campos = $legajo->medidasAbrigo()->get()
            ->values()
            ->mapWithKeys(fn (MedidaAbrigo $medida, int $indice) => [
                'Medida '.($indice + 1) => implode(' · ', array_filter([
                    MedidaAbrigo::UBICACION_LABELS[$medida->ubicacion] ?? $medida->ubicacion,
                    $medida->fecha_inicio ? 'desde '.$medida->fecha_inicio->format('d/m/Y') : null,
                    $medida->fecha_fin ? 'hasta '.$medida->fecha_fin->format('d/m/Y') : null,
                    $medida->estado(),
                ])),
            ])
            ->all();

        return $this->grupo('medidas', 'Medidas de abrigo', $campos);
    }

    /**
     * @return array{clave: string, titulo: string, campos: list<array{etiqueta: string, valor: string}>}
     */
    private function grupoAuh(Legajo $legajo): array
    {
        $auh = $legajo->auhActual()->first();

        if ($auh === null) {
            return $this->grupo('auh', 'AUH', []);
        }

        return $this->grupo('auh', 'AUH', [
            'Estado' => $auh->estado,
            'Fecha de inicio' => $auh->fecha_inicio?->format('d/m/Y'),
            'Número de asignación' => $auh->numero_asignacion,
        ]);
    }

    /**
     * Una ficha por intervención, para copiarlas de a una.
     *
     * @return list<array{clave: string, titulo: string, campos: list<array{etiqueta: string, valor: string}>}>
     */
    private function gruposIntervenciones(Legajo $legajo): array
    {
        return $legajo->intervenciones()
            ->with(['tipo', 'profesional'])
            ->limit(self::MAXIMO_INTERVENCIONES)
            ->get()
            ->map(fn (Intervencion $intervencion) => $this->grupo(
                "intervencion-{$intervencion->id}",
                'Intervención del '.($intervencion->fecha_intervencion?->format('d/m/Y') ?? 'sin fecha'),
                [
                    'Fecha' => $intervencion->fecha_intervencion?->format('d/m/Y'),
                    'Tipo' => $intervencion->tipo?->nombre,
                    'Profesional' => $intervencion->profesional?->name,
                    'Detalle' => $intervencion->detalle,
                ],
            ))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, string|null>  $campos
     * @return array{clave: string, titulo: string, campos: list<array{etiqueta: string, valor: string}>}
     */
    private function grupo(string $clave, string $titulo, array $campos): array
    {
        return [
            'clave' => $clave,
            'titulo' => $titulo,
            'campos' => array_map(
                fn (string $etiqueta, ?string $valor) => ['etiqueta' => $etiqueta, 'valor' => trim((string) $valor)],
                array_keys(array_filter($campos, fn (?string $valor) => filled($valor))),
                array_values(array_filter($campos, fn (?string $valor) => filled($valor))),
            ),
        ];
    }
}
