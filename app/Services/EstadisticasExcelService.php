<?php

namespace App\Services;

use App\Models\MedidaAbrigo;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Arma el Excel de estadísticas: una hoja por sección, respetando los filtros aplicados.
 */
class EstadisticasExcelService
{
    private const COLOR_ENCABEZADO = 'DBEAFE';

    /**
     * Genera el archivo .xlsx en una ruta temporal y la devuelve.
     *
     * @param  array<string, mixed>  $datos  Datos de estadísticas tal como los arma EstadisticasController.
     */
    public function generar(array $datos): string
    {
        $libro = new Spreadsheet;
        $libro->getProperties()->setCreator('PRODENYA')->setTitle('Estadísticas');
        $libro->removeSheetByIndex(0);
        $modulos = $datos['modulosDisponibles'];

        $this->hoja($libro, 'Resumen', $this->filasResumen($datos));
        $this->hoja($libro, 'Evolución', $this->filasEvolucion($datos));
        $columnas = ['Legajos abiertos', 'Legajos cerrados', 'Legajos total', 'Intervenciones en abiertos', 'Intervenciones en cerrados', 'Intervenciones total'];
        $desglose = fn (array $item): array => [
            $item['abiertos'], $item['cerrados'], $item['total'],
            $item['intervencionesAbiertos'], $item['intervencionesCerrados'], $item['intervenciones'],
        ];
        $totales = $datos['totalesProblematicas'];
        $problematicas = array_values(array_filter($datos['problematicas'], fn (array $item): bool => $item['total'] + $item['intervenciones'] > 0));

        $this->hoja($libro, 'Problemáticas', [
            ['Problemática', ...$columnas],
            ...array_map(fn (array $item): array => [$item['nombre'], ...$desglose($item)], $problematicas),
            ['Total', $totales['abiertos'], $totales['cerrados'], $totales['legajos'], $totales['intervencionesAbiertos'], $totales['intervencionesCerrados'], $totales['intervenciones']],
        ], [1, count($problematicas) + 2]);
        $this->hoja($libro, 'Subproblemáticas', [
            ['Problemática', 'Subproblemática', ...$columnas],
            ...array_map(fn (array $item): array => [$item['problematica'], $item['nombre'], ...$desglose($item)], $datos['subProblematicas']),
        ]);
        $this->hoja($libro, 'Medidas de abrigo', $this->filasMedidas($datos['medidasAbrigo']), [1, 5, 9]);
        $this->hoja($libro, 'Barrios', [
            ['Barrio', 'Legajos'],
            ...array_map(fn (array $item): array => [$item['nombre'], $item['total']], $datos['barrios']),
        ]);
        $this->hoja($libro, 'Intervenciones', [
            ['Tipo de intervención', 'Cantidad'],
            ...array_map(fn (array $item): array => [$item['nombre'], $item['total']], $datos['intervencionesPorTipo']),
            [],
            ['Profesional', 'Cantidad'],
            ...array_map(fn (array $item): array => [$item['nombre'], $item['total']], $datos['intervencionesPorProfesional']),
        ], [1, count($datos['intervencionesPorTipo']) + 3]);

        if (in_array('tareas', $modulos, true)) {
            $this->hoja($libro, 'Tareas', [
                ['Estado', 'Cantidad'],
                ...array_map(fn (array $item): array => [$item['nombre'], $item['total']], $datos['tareasPorEstado']),
            ]);
        }

        if (in_array('agenda', $modulos, true)) {
            $this->hoja($libro, 'Agenda', [
                ['Estado', 'Eventos'],
                ...array_map(fn (array $item): array => [$item['nombre'], $item['total']], $datos['agendaPorEstado']),
                [],
                ['Tipo', 'Eventos'],
                ...array_map(fn (array $item): array => [$item['nombre'], $item['total']], $datos['agendaPorTipo']),
            ], [1, count($datos['agendaPorEstado']) + 3]);
        }

        $libro->setActiveSheetIndex(0);
        $ruta = tempnam(sys_get_temp_dir(), 'estadisticas').'.xlsx';
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();

        return $ruta;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<int, array<int, mixed>>
     */
    private function filasResumen(array $datos): array
    {
        $kpis = $datos['kpis'];
        $filas = [
            ['Estadísticas PRODENYA', ''],
            ['Período', $datos['rango']['descripcion']],
            ['Desde', $datos['rango']['desde']],
            ['Hasta', $datos['rango']['hasta']],
        ];

        foreach ($this->filtrosLegibles($datos) as $filtro => $valor) {
            $filas[] = [$filtro, $valor];
        }

        return [
            ...$filas,
            [],
            ['Indicador', 'Valor'],
            ['Legajos en seguimiento (hoy)', $kpis['enSeguimiento']],
            ['Aperturas de legajos en el período', $kpis['aperturas']],
            ['Cierres de legajos en el período', $kpis['cierres']],
            ['Personas incorporadas', $kpis['personasAltas']],
            ['En seguimiento con riesgo crítico', $kpis['casosRiesgoCritico']],
            ['En seguimiento sin profesional', $kpis['casosSinAsignar']],
            ['Intervenciones', $kpis['intervenciones']],
            ['Tareas', $kpis['tareas']],
            ['Tareas completadas', $kpis['tareasCompletadas']],
            ['Eventos de agenda', $kpis['agenda']],
            ['Legajos activos de menores de 18', $datos['legajosPorPoblacion']['menores']['total']],
            ['Legajos activos de mayores de 18 (+18)', $datos['legajosPorPoblacion']['mayores18']['total']],
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<int, array<int, mixed>>
     */
    private function filasEvolucion(array $datos): array
    {
        $series = array_filter([
            'Personas incorporadas' => $datos['personasPorPeriodo'],
            'Aperturas' => $datos['legajosPorPeriodo'],
            'Cierres' => $datos['bajasPorPeriodo'],
            'Intervenciones' => $datos['intervencionesPorPeriodo'],
            'Tareas' => in_array('tareas', $datos['modulosDisponibles'], true) ? $datos['tareasPorPeriodo'] : null,
            'Agenda' => in_array('agenda', $datos['modulosDisponibles'], true) ? $datos['agendaPorPeriodo'] : null,
        ], fn (?array $valores): bool => $valores !== null);

        $filas = [['Período', ...array_keys($series)]];

        foreach ($datos['intervalos'] as $indice => $intervalo) {
            $filas[] = [$intervalo['label'], ...array_map(fn (array $valores): int => (int) ($valores[$indice] ?? 0), array_values($series))];
        }

        return $filas;
    }

    /**
     * @param  array{vigentes: array<string, int>, iniciadas: array<string, int>, porDuracion: array<int, array{nombre: string, total: int}>}  $medidas
     * @return array<int, array<int, mixed>>
     */
    private function filasMedidas(array $medidas): array
    {
        $etiquetas = MedidaAbrigo::UBICACION_LABELS;

        return [
            ['Medidas vigentes hoy', 'Cantidad'],
            ...array_map(fn (string $ubicacion): array => [$etiquetas[$ubicacion], $medidas['vigentes'][$ubicacion] ?? 0], MedidaAbrigo::UBICACIONES),
            [],
            ['Medidas iniciadas en el período', 'Cantidad'],
            ...array_map(fn (string $ubicacion): array => [$etiquetas[$ubicacion], $medidas['iniciadas'][$ubicacion] ?? 0], MedidaAbrigo::UBICACIONES),
            [],
            ['Duración (iniciadas en el período)', 'Cantidad'],
            ...array_map(fn (array $item): array => [$item['nombre'], $item['total']], $medidas['porDuracion']),
        ];
    }

    /**
     * Filtros aplicados con sus nombres legibles, para dejar constancia en el Excel.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, string>
     */
    private function filtrosLegibles(array $datos): array
    {
        $filtros = $datos['filtros'];
        $catalogos = $datos['catalogos'];
        $nombre = fn (iterable $items, ?int $id, string $campo = 'nombre'): ?string => $id === null
            ? null
            : collect($items)->firstWhere('id', $id)[$campo] ?? null;

        return array_filter([
            'Estado' => $filtros['estado'],
            'Problemática' => $datos['problematicaSeleccionada']['nombre'] ?? null,
            'Subproblemática' => $nombre($catalogos['subProblematicas'], $filtros['sub_problematica']),
            'Profesional' => $nombre($catalogos['profesionales'], $filtros['profesional'], 'name'),
            'Responsable' => $nombre($catalogos['responsables'], $filtros['responsable'], 'name'),
            'Barrio' => $nombre($catalogos['barrios'], $filtros['barrio']),
            'Tipo de intervención' => $nombre($catalogos['tiposIntervencion'], $filtros['tipo_intervencion']),
            'Población' => ['menores' => 'Menores de 18', 'mayores18' => 'Mayores de 18 (+18)'][$filtros['poblacion']] ?? null,
            'Edad' => collect($catalogos['edades'])->firstWhere('value', $filtros['edad'])['label'] ?? null,
            'Género' => collect($catalogos['generos'])->firstWhere('value', $filtros['genero'])['label'] ?? null,
            'Estado de tarea' => $filtros['tarea_estado'],
            'Estado de agenda' => $filtros['agenda_estado'],
        ], fn (?string $valor): bool => filled($valor));
    }

    /**
     * Agrega una hoja con las filas dadas; las filas indicadas como encabezado van en negrita con fondo.
     *
     * @param  array<int, array<int, mixed>>  $filas
     * @param  array<int, int>|null  $encabezados  Números de fila (desde 1) con encabezado; por defecto la primera.
     */
    private function hoja(Spreadsheet $libro, string $titulo, array $filas, ?array $encabezados = null): Worksheet
    {
        $hoja = $libro->createSheet();
        $hoja->setTitle($titulo);
        $hoja->fromArray($filas, null, 'A1', true);

        $encabezados ??= $titulo === 'Resumen'
            ? [1, (int) array_search(['Indicador', 'Valor'], $filas, true) + 1]
            : [1];

        foreach ($encabezados as $fila) {
            $estilo = $hoja->getStyle("A{$fila}:".$hoja->getHighestColumn()."{$fila}");
            $estilo->getFont()->setBold(true);
            $estilo->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::COLOR_ENCABEZADO);
        }

        foreach ($hoja->getColumnIterator() as $columna) {
            $hoja->getColumnDimension($columna->getColumnIndex())->setAutoSize(true);
        }

        $hoja->freezePane('A2');

        return $hoja;
    }
}
