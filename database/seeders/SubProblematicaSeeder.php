<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SubProblematicaSeeder extends Seeder
{
    /**
     * Subproblemáticas de Entramados (tabla `sub_problematica`), con sus mismos ids y
     * vinculadas a las problemáticas existentes. Solo se corrigió la ortografía de los nombres.
     * Se omiten las de problemáticas que todavía no están cargadas, y se puede ejecutar más de una vez.
     *
     * @var array<int, array{0: int, 1: string}>
     */
    public const SUB_PROBLEMATICAS = [
        1 => [1, 'Progenitor/a privado/a de libertad'],
        3 => [1, 'Progenitor/a con problemática de salud'],
        4 => [1, 'Progenitor/a con medida de prot. excepcional'],
        5 => [1, 'Abandono por parte del guardador'],
        6 => [1, 'Progenitora víctima de femicidio'],
        7 => [1, 'Niño hallado en la vía pública'],
        8 => [1, 'Bebé hallado en la vía pública'],
        9 => [1, 'Madre decide dar al bebé en adopción'],
        10 => [1, 'Situación de calle'],
        11 => [1, 'Progenitor/a fallecido/s'],
        12 => [3, 'Físico por parte de adulto/s responsable/s'],
        13 => [3, 'Físico entre pares'],
        14 => [3, 'Psicológico hacia el NNoA'],
        15 => [3, 'NNoA víctima de violencia de género hacia su madre'],
        16 => [3, 'NNoA víctima de violencia de género'],
        17 => [4, 'Negligencia'],
        18 => [6, 'Intrafamiliar del padre'],
        19 => [6, 'Intrafamiliar de la madre'],
        20 => [6, 'Intrafamiliar de la pareja de la madre'],
        21 => [6, 'Intrafamiliar del abuelo'],
        22 => [6, 'Intrafamiliar del hermano'],
        23 => [6, 'Intrafamiliar del tío/a'],
        24 => [6, 'Intrafamiliar por parte de otro/a'],
        25 => [6, 'Intrafamiliar, se desconoce el perpetrador'],
        26 => [6, 'Por parte de referente comunitario'],
        27 => [6, 'Extrafamiliar'],
        28 => [6, 'Sexting'],
        29 => [6, 'Grooming o ciberacoso'],
        30 => [7, 'Sexual sin calificación de trata'],
        31 => [7, 'Sexual con calificación de trata'],
        32 => [7, 'Laboral sin calificación de trata'],
        33 => [7, 'Laboral con calificación de trata'],
        34 => [8, 'Acceso a seguridad social'],
        35 => [8, 'Educación / deserción'],
        36 => [8, 'Educación / dificultades de acceso'],
        37 => [8, 'Alimentación'],
        38 => [8, 'Vivienda / inminente desalojo'],
        39 => [8, 'Vivienda / vivienda inadecuada'],
        40 => [8, 'Vivienda / familia en situación de calle'],
        41 => [8, 'Integración social / desarrollo de competencias laborales'],
        42 => [8, 'Integración social / recreación, cultura, deporte'],
        43 => [8, 'Niños/as en contexto de encierro'],
        44 => [9, 'Seguridad'],
        45 => [9, 'Educación'],
        46 => [9, 'Salud'],
        47 => [9, 'Poder judicial'],
        48 => [9, 'Organismos o dispositivos de protección'],
        49 => [10, 'Inscripción'],
        50 => [10, 'Documentación'],
        51 => [10, 'Género'],
        52 => [10, 'Origen'],
        53 => [11, 'Art. 63 Ley 13.634 (no punible)'],
        54 => [11, 'Art. 63 Ley 13.634 (punible c/medida)'],
        55 => [12, 'Consultas jurídicas'],
        56 => [13, 'Autolesión - intento de suicidio'],
        57 => [13, 'Consumo problemático de sustancias (adicciones)'],
        58 => [13, 'Mental'],
        59 => [13, 'Discapacidad'],
        60 => [13, 'Plan ENIA'],
        61 => [15, 'Med. de abrigo en institución'],
        62 => [15, 'Med. ampliada 60 días'],
        63 => [15, 'Med. ampliada 180 días'],
        64 => [8, 'Servicios - Educación'],
    ];

    public function run(): void
    {
        $existentes = DB::table('problematicas')->pluck('id')->all();
        $filas = [];

        foreach (self::SUB_PROBLEMATICAS as $id => [$problematicaId, $nombre]) {
            if (! in_array($problematicaId, $existentes, true)) {
                continue;
            }

            $filas[] = [
                'id' => $id,
                'problematica_id' => $problematicaId,
                'nombre' => $nombre,
                'created_at' => '2024-10-24 05:02:08',
                'updated_at' => null,
            ];
        }

        DB::table('sub_problematicas')->insertOrIgnore($filas);
    }
}
