<?php

namespace App\Services;

use App\Models\MedidaAbrigo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;

/**
 * Exportación de estadísticas: arma las secciones (con sus tablas) una sola vez, respetando
 * los filtros aplicados, y las vuelca a Excel (una hoja por sección) o a Word.
 *
 * @phpstan-type Tabla array{titulo: string, filas: array<int, array<int, mixed>>}
 * @phpstan-type Seccion array{titulo: string, tablas: array<string, Tabla>}
 */
class EstadisticasExportService
{
    private const COLOR_ENCABEZADO = 'DBEAFE';

    private const COLOR_TITULO = '173247';

    /**
     * Secciones y tablas que se pueden exportar, en orden, con el módulo que requieren.
     *
     * @var array<string, array{titulo: string, modulo: string|null, tablas: array<string, string>}>
     */
    public const CATALOGO = [
        'resumen' => ['titulo' => 'Resumen', 'modulo' => null, 'tablas' => [
            'periodo' => 'Período y filtros',
            'indicadores' => 'Indicadores',
        ]],
        'evolucion' => ['titulo' => 'Evolución', 'modulo' => null, 'tablas' => [
            'series' => 'Evolución por período',
        ]],
        'problematicas' => ['titulo' => 'Problemáticas', 'modulo' => null, 'tablas' => [
            'desglose' => 'Legajos e intervenciones por problemática',
        ]],
        'subproblematicas' => ['titulo' => 'Subproblemáticas', 'modulo' => null, 'tablas' => [
            'desglose' => 'Legajos e intervenciones por subproblemática',
        ]],
        'medidas' => ['titulo' => 'Medidas de abrigo', 'modulo' => null, 'tablas' => [
            'vigentes' => 'Medidas vigentes hoy',
            'iniciadas' => 'Medidas iniciadas en el período',
            'duracion' => 'Duración de las medidas iniciadas',
        ]],
        'barrios' => ['titulo' => 'Barrios', 'modulo' => null, 'tablas' => [
            'legajos' => 'Legajos por barrio',
        ]],
        'intervenciones' => ['titulo' => 'Intervenciones', 'modulo' => null, 'tablas' => [
            'tipo' => 'Intervenciones por tipo',
            'profesional' => 'Intervenciones por profesional',
        ]],
        'tareas' => ['titulo' => 'Tareas', 'modulo' => 'tareas', 'tablas' => [
            'estado' => 'Tareas por estado',
        ]],
        'agenda' => ['titulo' => 'Agenda', 'modulo' => 'agenda', 'tablas' => [
            'estado' => 'Eventos por estado',
            'tipo' => 'Eventos por tipo',
        ]],
    ];

    /**
     * Catálogo visible para el usuario según sus módulos, para el diálogo de exportación.
     *
     * @param  array<int, string>  $modulos
     * @return array<int, array{id: string, titulo: string, tablas: array<int, array{id: string, titulo: string}>}>
     */
    public function catalogo(array $modulos): array
    {
        return collect(self::CATALOGO)
            ->filter(fn (array $seccion): bool => $seccion['modulo'] === null || in_array($seccion['modulo'], $modulos, true))
            ->map(fn (array $seccion, string $id): array => [
                'id' => $id,
                'titulo' => $seccion['titulo'],
                'tablas' => collect($seccion['tablas'])
                    ->map(fn (string $titulo, string $tabla): array => ['id' => "{$id}.{$tabla}", 'titulo' => $titulo])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Secciones con sus tablas armadas. Con $secciones se limita a esas; con $tabla
     * ("seccion.tabla") devuelve solo esa tabla dentro de su sección.
     *
     * @param  array<string, mixed>  $datos  Datos de estadísticas tal como los arma EstadisticasController.
     * @param  array<int, string>|null  $secciones
     * @return array<string, Seccion>
     */
    public function secciones(array $datos, ?array $secciones = null, ?string $tabla = null): array
    {
        $disponibles = array_column($this->catalogo($datos['modulosDisponibles']), 'id');
        [$seccionPuntual, $tablaPuntual] = $tabla !== null ? array_pad(explode('.', $tabla, 2), 2, null) : [null, null];
        $elegidas = match (true) {
            $seccionPuntual !== null => [$seccionPuntual],
            $secciones !== null => $secciones,
            default => $disponibles,
        };

        $resultado = [];

        foreach ($disponibles as $id) {
            if (! in_array($id, $elegidas, true)) {
                continue;
            }

            $tablas = $this->tablas($id, $datos);

            if ($tablaPuntual !== null) {
                $tablas = array_intersect_key($tablas, [$tablaPuntual => true]);
            }

            if ($tablas !== []) {
                $resultado[$id] = ['titulo' => self::CATALOGO[$id]['titulo'], 'tablas' => $tablas];
            }
        }

        return $resultado;
    }

    /**
     * Genera el .xlsx en una ruta temporal y la devuelve: una hoja por sección, con sus
     * tablas una debajo de otra y el encabezado de cada tabla resaltado.
     *
     * @param  array<string, Seccion>  $secciones
     */
    public function excel(array $secciones): string
    {
        $libro = new Spreadsheet;
        $libro->getProperties()->setCreator('PRODENYA')->setTitle('Estadísticas');
        $libro->removeSheetByIndex(0);

        foreach ($secciones as $seccion) {
            $hoja = $libro->createSheet();
            $hoja->setTitle(Str::limit($seccion['titulo'], 31, ''));
            $filas = [];
            $encabezados = [];

            foreach (array_values($seccion['tablas']) as $indice => $tabla) {
                if ($indice > 0) {
                    $filas[] = [];
                }

                $encabezados[] = count($filas) + 1;
                array_push($filas, ...$tabla['filas']);
            }

            $hoja->fromArray($filas, null, 'A1', true);

            foreach ($encabezados as $fila) {
                $estilo = $hoja->getStyle("A{$fila}:".$hoja->getHighestColumn()."{$fila}");
                $estilo->getFont()->setBold(true);
                $estilo->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::COLOR_ENCABEZADO);
            }

            foreach ($hoja->getColumnIterator() as $columna) {
                $hoja->getColumnDimension($columna->getColumnIndex())->setAutoSize(true);
            }

            $hoja->freezePane('A2');
        }

        $libro->setActiveSheetIndex(0);
        $ruta = tempnam(sys_get_temp_dir(), 'estadisticas').'.xlsx';
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();

        return $ruta;
    }

    /**
     * Genera el .docx en la ruta indicada: título, período y filtros, y cada sección con sus tablas.
     *
     * @param  array<string, mixed>  $datos
     * @param  array<string, Seccion>  $secciones
     */
    public function word(array $datos, array $secciones, string $ruta): void
    {
        $documento = new PhpWord;
        $documento->setDefaultFontName('Calibri');
        $documento->setDefaultFontSize(10);
        $documento->addTitleStyle(1, ['size' => 18, 'bold' => true, 'color' => self::COLOR_TITULO], ['spaceAfter' => 80]);
        $documento->addTitleStyle(2, ['size' => 13, 'bold' => true, 'color' => self::COLOR_TITULO], ['spaceBefore' => 240, 'spaceAfter' => 80]);
        $documento->addTitleStyle(3, ['size' => 11, 'bold' => true], ['spaceBefore' => 160, 'spaceAfter' => 60]);

        $hoja = $documento->addSection([
            'orientation' => 'landscape',
            'marginTop' => 850,
            'marginBottom' => 850,
            'marginLeft' => 850,
            'marginRight' => 850,
        ]);
        $hoja->addFooter()->addPreserveText('Página {PAGE} de {NUMPAGES}', ['size' => 8, 'color' => '64748B'], ['alignment' => Jc::END]);

        $hoja->addTitle('Estadísticas PRODENYA', 1);
        $hoja->addText(
            "{$datos['rango']['descripcion']} · del {$this->fecha($datos['rango']['desde'])} al {$this->fecha($datos['rango']['hasta'])}",
            ['color' => '475569'],
        );

        $filtros = $this->filtrosLegibles($datos);

        if ($filtros !== []) {
            $hoja->addText(
                'Filtros: '.collect($filtros)->map(fn (string $valor, string $filtro): string => "{$filtro}: {$valor}")->implode(' · '),
                ['color' => '475569'],
            );
        }

        foreach ($secciones as $seccion) {
            $hoja->addTitle($seccion['titulo'], 2);

            foreach ($seccion['tablas'] as $tabla) {
                if (count($seccion['tablas']) > 1) {
                    $hoja->addTitle($tabla['titulo'], 3);
                }

                $tablaWord = $hoja->addTable(['borderSize' => 4, 'borderColor' => 'CBD5E1', 'cellMargin' => 60, 'width' => 100 * 50, 'unit' => 'pct']);

                foreach ($tabla['filas'] as $numero => $fila) {
                    $tablaWord->addRow(null, $numero === 0 ? ['tblHeader' => true] : []);

                    foreach ($fila as $columna => $valor) {
                        $esNumero = is_int($valor) || is_float($valor);
                        $tablaWord->addCell(null, $numero === 0 ? ['bgColor' => self::COLOR_ENCABEZADO] : [])
                            ->addText(
                                (string) $valor,
                                $numero === 0 ? ['bold' => true] : [],
                                ['alignment' => $esNumero && $columna > 0 ? Jc::END : Jc::START, 'spaceAfter' => 0],
                            );
                    }
                }
            }
        }

        IOFactory::createWriter($documento, 'Word2007')->save($ruta);
    }

    /**
     * Filas de cada tabla de una sección; la primera fila es el encabezado.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, Tabla>
     */
    private function tablas(string $seccion, array $datos): array
    {
        $nombreTotal = fn (array $items, string $columna, string $valor): array => [
            [$columna, $valor],
            ...array_map(fn (array $item): array => [$item['nombre'], $item['total']], $items),
        ];
        $columnas = ['Legajos abiertos', 'Legajos cerrados', 'Legajos total', 'Intervenciones en abiertos', 'Intervenciones en cerrados', 'Intervenciones total'];
        $desglose = fn (array $item): array => [
            $item['abiertos'], $item['cerrados'], $item['total'],
            $item['intervencionesAbiertos'], $item['intervencionesCerrados'], $item['intervenciones'],
        ];

        $filas = match ($seccion) {
            'resumen' => [
                'periodo' => $this->filasPeriodo($datos),
                'indicadores' => $this->filasIndicadores($datos),
            ],
            'evolucion' => ['series' => $this->filasEvolucion($datos)],
            'problematicas' => (function () use ($datos, $columnas, $desglose): array {
                $totales = $datos['totalesProblematicas'];
                $problematicas = array_values(array_filter($datos['problematicas'], fn (array $item): bool => $item['total'] + $item['intervenciones'] > 0));

                return ['desglose' => [
                    ['Problemática', ...$columnas],
                    ...array_map(fn (array $item): array => [$item['nombre'], ...$desglose($item)], $problematicas),
                    ['Total', $totales['abiertos'], $totales['cerrados'], $totales['legajos'], $totales['intervencionesAbiertos'], $totales['intervencionesCerrados'], $totales['intervenciones']],
                ]];
            })(),
            'subproblematicas' => ['desglose' => [
                ['Problemática', 'Subproblemática', ...$columnas],
                ...array_map(fn (array $item): array => [$item['problematica'], $item['nombre'], ...$desglose($item)], $datos['subProblematicas']),
            ]],
            'medidas' => $this->filasMedidas($datos['medidasAbrigo']),
            'barrios' => ['legajos' => $nombreTotal($datos['barrios'], 'Barrio', 'Legajos')],
            'intervenciones' => [
                'tipo' => $nombreTotal($datos['intervencionesPorTipo'], 'Tipo de intervención', 'Cantidad'),
                'profesional' => $nombreTotal($datos['intervencionesPorProfesional'], 'Profesional', 'Cantidad'),
            ],
            'tareas' => ['estado' => $nombreTotal($datos['tareasPorEstado'], 'Estado', 'Cantidad')],
            'agenda' => [
                'estado' => $nombreTotal($datos['agendaPorEstado'], 'Estado', 'Eventos'),
                'tipo' => $nombreTotal($datos['agendaPorTipo'], 'Tipo', 'Eventos'),
            ],
            default => [],
        };

        return collect($filas)
            ->map(fn (array $filasTabla, string $id): array => ['titulo' => self::CATALOGO[$seccion]['tablas'][$id], 'filas' => $filasTabla])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<int, array<int, mixed>>
     */
    private function filasPeriodo(array $datos): array
    {
        $filas = [
            ['Estadísticas PRODENYA', ''],
            ['Período', $datos['rango']['descripcion']],
            ['Desde', $datos['rango']['desde']],
            ['Hasta', $datos['rango']['hasta']],
        ];

        foreach ($this->filtrosLegibles($datos) as $filtro => $valor) {
            $filas[] = [$filtro, $valor];
        }

        return $filas;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<int, array<int, mixed>>
     */
    private function filasIndicadores(array $datos): array
    {
        $kpis = $datos['kpis'];

        return [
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
     * @return array<string, array<int, array<int, mixed>>>
     */
    private function filasMedidas(array $medidas): array
    {
        $etiquetas = MedidaAbrigo::UBICACION_LABELS;

        return [
            'vigentes' => [
                ['Medidas vigentes hoy', 'Cantidad'],
                ...array_map(fn (string $ubicacion): array => [$etiquetas[$ubicacion], $medidas['vigentes'][$ubicacion] ?? 0], MedidaAbrigo::UBICACIONES),
            ],
            'iniciadas' => [
                ['Medidas iniciadas en el período', 'Cantidad'],
                ...array_map(fn (string $ubicacion): array => [$etiquetas[$ubicacion], $medidas['iniciadas'][$ubicacion] ?? 0], MedidaAbrigo::UBICACIONES),
            ],
            'duracion' => [
                ['Duración (iniciadas en el período)', 'Cantidad'],
                ...array_map(fn (array $item): array => [$item['nombre'], $item['total']], $medidas['porDuracion']),
            ],
        ];
    }

    private function fecha(string $fecha): string
    {
        return Carbon::parse($fecha)->format('d/m/Y');
    }

    /**
     * Filtros aplicados con sus nombres legibles, para dejar constancia en el archivo.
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
}
