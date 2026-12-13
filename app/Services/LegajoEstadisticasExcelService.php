<?php

namespace App\Services;

use App\Support\MarcoNormativo;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Arma el Excel con las estadísticas de un legajo: una hoja por sección y, al final, el marco normativo.
 */
class LegajoEstadisticasExcelService
{
    private const COLOR_ENCABEZADO = 'DBEAFE';

    /**
     * Genera el archivo .xlsx en una ruta temporal y la devuelve.
     *
     * @param  array{numero_legajo: string, nombre: ?string, estado: string, nivel_riesgo: ?string}  $legajo
     * @param  array<string, mixed>  $estadisticas  Datos tal como los arma {@see LegajoEstadisticasService::calcular()}.
     */
    public function generar(array $legajo, array $estadisticas): string
    {
        $libro = new Spreadsheet;
        $libro->getProperties()->setCreator('PRODENYA')->setTitle("Estadísticas del legajo {$legajo['numero_legajo']}");
        $libro->removeSheetByIndex(0);

        $this->hojaResumen($libro, $legajo, $estadisticas);
        $this->hojaActividad($libro, $estadisticas['actividad']);

        if ($estadisticas['problematicas'] !== null) {
            $this->hojaProblematicas($libro, $estadisticas['problematicas']);
        }

        $this->hojaDerivaciones($libro, $estadisticas['circuito']);
        $this->hojaDocumentacion($libro, $estadisticas['documentacion'], $estadisticas['auditoria']);
        $this->hojaMarcoNormativo($libro);

        $libro->setActiveSheetIndex(0);
        $temporal = tempnam(sys_get_temp_dir(), 'estadisticas-legajo-');
        $ruta = $temporal.'.xlsx';
        rename($temporal, $ruta);
        (new Xlsx($libro))->save($ruta);

        return $ruta;
    }

    /**
     * @param  array{numero_legajo: string, nombre: ?string, estado: string, nivel_riesgo: ?string}  $legajo
     * @param  array<string, mixed>  $estadisticas
     */
    private function hojaResumen(Spreadsheet $libro, array $legajo, array $estadisticas): void
    {
        $resumen = $estadisticas['resumen'];
        $filas = [
            ['Indicador', 'Valor'],
            ['Legajo', $legajo['numero_legajo']],
            ['Persona', $legajo['nombre'] ?? 'Reservado'],
            ['Estado', $legajo['estado']],
            ['Nivel de riesgo', $legajo['nivel_riesgo'] ?? 'Reservado'],
            ['Fecha de apertura', $this->fecha($resumen['fecha_apertura'])],
            ['Días abierto', $resumen['dias_abierto']],
            ['Intervenciones', $resumen['intervenciones']],
            ['Intervenciones en los últimos 30 días', $resumen['intervenciones_ultimos_30_dias']],
            ['Última intervención', $this->fecha($resumen['ultima_intervencion'])],
            ['Días desde la última intervención', $resumen['dias_desde_ultima']],
            ['Derivaciones', $resumen['derivaciones']],
            ['Derivaciones pendientes', $resumen['derivaciones_pendientes']],
            ['Intervenciones firmadas', "{$resumen['firmas']['firmadas']} de {$resumen['firmas']['total']}"],
            ['Fecha de emisión', today()->format('d/m/Y')],
        ];
        $encabezados = [1];

        if ($estadisticas['alertas'] !== []) {
            $filas[] = [];
            $encabezados[] = count($filas) + 1;
            $filas[] = ['Alertas de seguimiento', 'Nivel'];

            foreach ($estadisticas['alertas'] as $alerta) {
                $filas[] = [$alerta['texto'], $alerta['nivel'] === 'alerta' ? 'Alerta' : 'Aviso'];
            }
        }

        $filas[] = [];
        $encabezados[] = count($filas) + 1;
        $filas[] = ['En resumen', ''];

        foreach ($estadisticas['puntos_clave'] as $punto) {
            $filas[] = [$punto['texto'], ''];
        }

        $filas[] = [];
        $filas[] = [MarcoNormativo::leyendaConfidencialidad(), ''];

        $this->hoja($libro, 'Resumen', $filas, $encabezados);
    }

    /**
     * @param  array<string, mixed>  $actividad
     */
    private function hojaActividad(Spreadsheet $libro, array $actividad): void
    {
        $porMes = array_map(
            fn (array $intervalo, int $valor): array => [$intervalo['label'], $valor],
            $actividad['por_mes']['intervalos'],
            $actividad['por_mes']['valores'],
        );

        $this->hoja($libro, 'Actividad', [
            ['Mes', 'Intervenciones'],
            ...$porMes,
            [],
            ['Tipo de intervención', 'Cantidad'],
            ...array_map(fn (array $item): array => [$item['nombre'], $item['total']], $actividad['por_tipo']),
            [],
            ['Profesional', 'Cantidad'],
            ...array_map(fn (array $item): array => [$item['nombre'], $item['total']], $actividad['por_profesional']),
            [],
            ['Tareas', 'Cantidad'],
            ['Pendientes', $actividad['tareas']['pendientes']],
            ['Completadas', $actividad['tareas']['completadas']],
            ['Canceladas', $actividad['tareas']['canceladas']],
        ], [
            1,
            count($porMes) + 3,
            count($porMes) + count($actividad['por_tipo']) + 5,
            count($porMes) + count($actividad['por_tipo']) + count($actividad['por_profesional']) + 7,
        ]);
    }

    /**
     * @param  array{vigente: ?string, cambios: int, historial: array<int, array<string, ?string>>}  $problematicas
     */
    private function hojaProblematicas(Spreadsheet $libro, array $problematicas): void
    {
        $this->hoja($libro, 'Problemáticas', [
            ['Problemática vigente', $problematicas['vigente'] ?? 'Sin problemática cargada', '', '', ''],
            [],
            ['Fecha del cambio', 'Anterior', 'Nueva', 'Motivo', 'Registró'],
            ...array_map(fn (array $cambio): array => [
                $this->fecha($cambio['fecha']),
                $cambio['anterior'] ?? '—',
                $cambio['nueva'],
                $cambio['motivo'] ?? '',
                $cambio['registrado_por'] ?? '',
            ], $problematicas['historial']),
        ], [1, 3]);
    }

    /**
     * @param  array<string, mixed>  $circuito
     */
    private function hojaDerivaciones(Spreadsheet $libro, array $circuito): void
    {
        $porEstado = array_map(fn (array $item): array => [$item['nombre'], $item['total'], '', ''], $circuito['por_estado']);

        $this->hoja($libro, 'Derivaciones', [
            ['Estado', 'Cantidad', '', ''],
            ...$porEstado,
            ['Días promedio de respuesta', $circuito['dias_promedio_respuesta'], '', ''],
            [],
            ['Fecha', 'Destinatario', 'Estado', 'Días de respuesta'],
            ...array_map(fn (array $derivacion): array => [
                $this->fecha($derivacion['fecha']),
                $derivacion['destinatario'],
                ucfirst($derivacion['estado']),
                $derivacion['dias_respuesta'],
            ], $circuito['ultimas']),
            [],
            ['Responsable', 'Desde', 'Principal', ''],
            ...array_map(fn (array $responsable): array => [
                $responsable['nombre'],
                $this->fecha($responsable['desde']),
                $responsable['principal'] ? 'Sí' : 'No',
                '',
            ], $circuito['responsables']),
        ], [1, count($porEstado) + 4, count($porEstado) + count($circuito['ultimas']) + 6]);
    }

    /**
     * @param  array<string, mixed>  $documentacion
     * @param  array<string, mixed>  $auditoria
     */
    private function hojaDocumentacion(Spreadsheet $libro, array $documentacion, array $auditoria): void
    {
        $filas = [
            ['Indicador', 'Valor'],
            ['Intervenciones con firma del responsable', $documentacion['firmas']['responsable']],
            ['Intervenciones con firma del entrevistado', $documentacion['firmas']['entrevistado']],
            ['Intervenciones sin firma del responsable', $documentacion['firmas']['sin_firma']],
            ['Documentos adjuntos', $documentacion['documentos']],
            ['Correos vinculados', $documentacion['mensajes']],
        ];

        if ($documentacion['auh'] !== null) {
            $filas[] = ['AUH: documentos obligatorios cargados', "{$documentacion['auh']['cargados']} de {$documentacion['auh']['obligatorios']}"];
            $filas[] = ['AUH: planillas firmadas', "{$documentacion['auh']['planillas_firmadas']} de {$documentacion['auh']['planillas_total']}"];
        }

        $filas[] = ['Consultas al legajo', $auditoria['total']];
        $filas[] = ['Visualizaciones', $auditoria['visualizaciones']];
        $filas[] = ['Descargas', $auditoria['descargas']];
        $filas[] = ['Usuarios distintos', $auditoria['usuarios_distintos']];

        $this->hoja($libro, 'Documentación y accesos', $filas);
    }

    private function hojaMarcoNormativo(Spreadsheet $libro): void
    {
        $filas = [['Norma', 'Contenido']];

        foreach (MarcoNormativo::leyes() as $ley) {
            $filas[] = ["Ley {$ley['numero']} ({$ley['jurisdiccion']}, {$ley['anio']})", $ley['titulo']];
            $filas[] = ['', $ley['resumen']];

            foreach ($ley['puntos'] as $punto) {
                $filas[] = ['', "• {$punto}"];
            }

            $filas[] = ['', $ley['url']];
            $filas[] = [];
        }

        $filas[] = ['Confidencialidad', MarcoNormativo::leyendaConfidencialidad()];
        $filas[] = ['Términos y condiciones', route('legal.terminos')];

        $hoja = $this->hoja($libro, 'Marco normativo', $filas);
        $hoja->getColumnDimension('B')->setAutoSize(false)->setWidth(110);
        $hoja->getStyle('B:B')->getAlignment()->setWrapText(true);
    }

    private function fecha(?string $valor): string
    {
        return $valor ? date('d/m/Y', strtotime($valor)) : '—';
    }

    /**
     * @param  array<int, array<int, mixed>>  $filas
     * @param  array<int, int>  $encabezados  Filas (base 1) que llevan el estilo de encabezado.
     */
    private function hoja(Spreadsheet $libro, string $titulo, array $filas, array $encabezados = [1]): Worksheet
    {
        $hoja = $libro->createSheet();
        $hoja->setTitle($titulo);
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

        return $hoja;
    }
}
