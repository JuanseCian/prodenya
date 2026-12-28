<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BarriosCoordenadasSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Punto central de cada barrio de San Nicolás, tomado una sola vez de OpenStreetMap
     * (límites de barrio y lugares con nombre). El mapa de estadísticas ubica los casos acá,
     * así no depende de ningún servicio externo ni usa domicilios.
     *
     * Sin coordenadas, hasta cargarlas a mano: 25 de Mayo (11), Malvinas (60),
     * Parque Córdoba (58) y Virgen de Luján (76).
     *
     * @var array<int, array{0: float, 1: float}>
     */
    public const COORDENADAS = [
        1 => [-33.2926018, -60.2630568], // Santa Teresita
        2 => [-33.2981618, -60.2638936], // Las Mellizas
        3 => [-33.2955612, -60.2582717], // Azopardo
        4 => [-33.2970319, -60.2564264], // Yaguaron
        5 => [-33.3045285, -60.2559757], // San Jorge
        6 => [-33.3063039, -60.2559328], // Castelli
        7 => [-33.3078820, -60.2499247], // San Martin
        8 => [-33.3115940, -60.2478862], // Suizo
        9 => [-33.3094421, -60.2458906], // Parque Norte
        10 => [-33.3061963, -60.2435518], // Parque Sarmiento
        12 => [-33.3157721, -60.2397215], // Santa Clara
        13 => [-33.3158976, -60.2524996], // Moreno
        14 => [-33.3185693, -60.2442169], // Bola de Oro
        15 => [-33.3204879, -60.2405691], // San Cayetano
        16 => [-33.3174038, -60.2293897], // Prado Español
        17 => [-33.3179059, -60.2330160], // Alto Verde
        18 => [-33.3245221, -60.2352262], // San Pablo
        19 => [-33.3263329, -60.2390886], // La Loma
        20 => [-33.3298111, -60.2344752], // Guena
        21 => [-33.3320880, -60.2397967], // Asonia
        22 => [-33.3304386, -60.2474785], // Fraga
        23 => [-33.3272832, -60.2485836], // Martinez
        24 => [-33.3345620, -60.2426934], // Lares
        25 => [-33.3338628, -60.2326083], // Jose Ingenieros
        27 => [-33.3396353, -60.2086831], // Urquiza
        28 => [-33.3446276, -60.2052605], // Don Bosco
        29 => [-33.3412576, -60.2015054], // Obrero
        30 => [-33.3373900, -60.1985067], // Cavalli
        31 => [-33.3403523, -60.1979005], // Padre D´Amico
        32 => [-33.3437717, -60.1933810], // Química
        33 => [-33.3446366, -60.1969886], // Belgrano
        34 => [-33.3466980, -60.2022779], // San Isidro
        35 => [-33.3494405, -60.1984209], // Ponce de León
        36 => [-33.3522388, -60.1945478], // Saavedra
        37 => [-33.3540094, -60.1906418], // Los Fresnos
        38 => [-33.3592983, -60.1863509], // Alcoholera
        39 => [-33.3640968, -60.1801068], // Astul Urquiaga
        40 => [-33.3594282, -60.1751004], // Super Usina
        41 => [-33.3651049, -60.1783419], // Golf Club
        42 => [-33.3430412, -60.2348185], // Oeste
        43 => [-33.3472447, -60.2389705], // Lanza
        44 => [-33.3500588, -60.2391100], // Garetto
        45 => [-33.3472447, -60.2431440], // Evita
        46 => [-33.3545487, -60.2438092], // Santa Cecilia
        47 => [-33.3509774, -60.2429107], // Ginés García
        48 => [-33.3566457, -60.2480471], // ITEC
        49 => [-33.3531865, -60.2494097], // San Francisco
        50 => [-33.3622195, -60.2532506], // La Florida
        51 => [-33.3716100, -60.2629280], // General Mosconi
        52 => [-33.3484187, -60.2273083], // Mitre
        53 => [-33.3507220, -60.2238643], // Irigoyen
        54 => [-33.3488400, -60.2326405], // Villa María
        55 => [-33.3542171, -60.2341533], // Los Viñedos
        57 => [-33.3564575, -60.2399790], // Don Americo
        59 => [-33.3596925, -60.2466309], // Colombo
        61 => [-33.3672464, -60.2554607], // Virgen del Rosario
        62 => [-33.3709649, -60.2584005], // Colombini
        63 => [-33.3514927, -60.2207530], // 21 de Septiembre
        64 => [-33.3561438, -60.2228236], // Las Viñas
        65 => [-33.3527384, -60.2169657], // Pezzi
        66 => [-33.3465187, -60.2155495], // Las Flores
        67 => [-33.3497810, -60.2106357], // Juan XXIII
        68 => [-33.3534733, -60.2087260], // Del Carmen
        69 => [-33.3512328, -60.2051854], // Primavera
        70 => [-33.3527026, -60.2026105], // Ponte
        71 => [-33.3568608, -60.2048528], // 17 de Octubre
        72 => [-33.3591369, -60.1998747], // Los Pinos
        73 => [-33.3767513, -60.1794655], // Savio
        74 => [-33.3613234, -60.1939631], // Santa Rosa
        75 => [-33.3670762, -60.1988125], // 9 de Julio
        77 => [-33.3716548, -60.2051103], // Trípoli
        78 => [-33.3848416, -60.2202111], // California
        79 => [-33.3798380, -60.2086276], // Parque Avamba´e
        80 => [-33.3756687, -60.2036834], // Avamba´e
        81 => [-33.3724657, -60.1904239], // 7 de Septiembre
        82 => [-33.3684359, -60.1970697], // San Eduardo
        83 => [-33.3641147, -60.1886255], // Guemes
        84 => [-33.3676138, -60.1828480], // Plastiversal
        85 => [-33.3797737, -60.1777418], // Somisa
        86 => [-33.3980962, -60.1864589], // Sironi
        87 => [-33.3820823, -60.1817570], // Ayres del Sur
        88 => [-33.3276184, -60.2170458], // CENTRO
        89 => [-33.3492433, -60.3167224], // La Emilia
        90 => [-33.3644597, -60.2939773], // Villa Riccio
        91 => [-33.3695313, -60.2954149], // Villa Canto
        92 => [-33.3610905, -60.2984619], // Villa Campi
        93 => [-33.4031072, -60.2382088], // Campos Salles
        94 => [-33.4729766, -60.2870035], // General Rojo
        95 => [-33.5957269, -60.3558532], // Conesa
        96 => [-33.5236691, -60.3175807], // Erezcano
        98 => [-33.3273549, -60.2289391], // 14 de Abril
        99 => [-33.3601585, -60.2404404], // 12 de Marzo
    ];

    public function run(): void
    {
        foreach (self::COORDENADAS as $id => [$latitud, $longitud]) {
            DB::table('barrios')->where('id', $id)->update([
                'latitud' => $latitud,
                'longitud' => $longitud,
                'geocodificacion_precision' => 'centro_barrio_osm',
                'geocodificado_en' => now(),
            ]);
        }
    }
}
