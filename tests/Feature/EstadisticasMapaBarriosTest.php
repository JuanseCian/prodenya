<?php

use App\Models\Barrio;
use App\Models\Intervencion;
use App\Models\Legajo;
use App\Models\Persona;
use App\Models\Problematica;
use App\Models\TipoIntervencion;
use App\Models\User;
use App\Models\ZonaBarrio;
use Database\Seeders\BarriosCoordenadasSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();

    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
    ]);

    $provincia = DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $this->localidadId = DB::table('localidades')->insertGetId([
        'nombre' => 'San Nicolás de los Arroyos',
        'provincia_id' => $provincia,
        'codigo_postal' => 2900,
    ]);
    $this->barrioNorte = Barrio::create([
        'nombre' => 'Barrio Ficticio Norte',
        'localidad_id' => $this->localidadId,
        'zona_barrio_id' => 1,
        'latitud' => -33.31,
        'longitud' => -60.24,
    ]);
    $this->barrioSur = Barrio::create([
        'nombre' => 'Barrio Ficticio Sur',
        'localidad_id' => $this->localidadId,
        'zona_barrio_id' => 2,
        'latitud' => -33.36,
        'longitud' => -60.2,
    ]);
    $this->barrioSinCoordenadas = Barrio::create([
        'nombre' => 'Barrio Ficticio Sin Ubicar',
        'localidad_id' => $this->localidadId,
        'zona_barrio_id' => 2,
    ]);
    $this->usuario = User::factory()->create(['rol_id' => 1]);
    $this->tipo = TipoIntervencion::create(['nombre' => 'Entrevista', 'activo' => true]);
});

/**
 * Crea una persona ficticia del barrio indicado con un legajo y devuelve el legajo.
 */
function legajoEnBarrio(object $test, Barrio $barrio, string $fechaApertura): Legajo
{
    static $secuencia = 0;
    $secuencia++;

    $persona = Persona::create([
        'nombre' => 'Persona',
        'apellido' => "Inventada {$secuencia}",
        'dni' => (string) (41000000 + $secuencia),
        'fecha_nacimiento' => '2012-05-05',
        'genero' => 'F',
        'localidad_id' => $test->localidadId,
        'barrio_id' => $barrio->id,
        'activo' => true,
    ]);

    return Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => "BARRIO-{$secuencia}",
        'fecha_apertura' => $fechaApertura,
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Prueba',
        'estado' => 'Abierto',
        'creado_por' => $test->usuario->id,
    ]);
}

function intervencionEnBarrio(object $test, Legajo $legajo, string $fecha): void
{
    Intervencion::create([
        'legajo_id' => $legajo->id,
        'tipo_intervencion_id' => $test->tipo->id,
        'profesional_id' => $test->usuario->id,
        'fecha_intervencion' => $fecha,
        'hora_intervencion' => '10:00',
        'detalle' => 'Seguimiento.',
    ]);
}

test('the migration creates the five neighbourhood zones and links barrios to them', function () {
    expect(ZonaBarrio::query()->orderBy('id')->pluck('nombre')->all())
        ->toBe(['Norte', 'Sur', 'Oeste', 'Centro', 'Delegaciones'])
        ->and($this->barrioNorte->zona->nombre)->toBe('Norte')
        ->and(ZonaBarrio::find(2)->barrios->pluck('nombre')->all())
        ->toBe(['Barrio Ficticio Sur', 'Barrio Ficticio Sin Ubicar']);
});

test('the coordinates seeder places each known barrio on its centre', function () {
    DB::table('barrios')->insert(['id' => 88, 'nombre' => 'Centro ficticio', 'localidad_id' => $this->localidadId, 'zona_barrio_id' => 4]);

    (new BarriosCoordenadasSeeder)->run();

    [$latitud, $longitud] = BarriosCoordenadasSeeder::COORDENADAS[88];

    expect(Barrio::find(88))
        ->latitud->toBe($latitud)
        ->longitud->toBe($longitud)
        ->geocodificacion_precision->toBe('centro_barrio_osm');
});

test('the map is unavailable while no barrio has coordinates', function () {
    Barrio::query()->update(['latitud' => null, 'longitud' => null]);
    legajoEnBarrio($this, $this->barrioNorte, today()->toDateString());

    $this->actingAs($this->usuario)
        ->get(route('estadisticas', ['preset' => 'hoy']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('mapaBarrios.disponible', false)
            ->where('mapaBarrios.barrios', []));
});

test('the map counts legajos and interventions of the period per barrio without external services', function () {
    $violencia = Problematica::create(['nombre' => 'Violencia familiar']);

    $conIntervenciones = legajoEnBarrio($this, $this->barrioNorte, today()->toDateString());
    $conIntervenciones->problematicas()->attach($violencia->id);
    intervencionEnBarrio($this, $conIntervenciones, today()->toDateString());
    intervencionEnBarrio($this, $conIntervenciones, today()->toDateString());
    intervencionEnBarrio($this, $conIntervenciones, today()->subMonths(2)->toDateString());
    legajoEnBarrio($this, $this->barrioNorte, today()->toDateString());

    // Legajo abierto antes del período: suma su intervención de hoy, pero no cuenta como apertura.
    $antiguo = legajoEnBarrio($this, $this->barrioNorte, today()->subYear()->toDateString());
    intervencionEnBarrio($this, $antiguo, today()->toDateString());

    legajoEnBarrio($this, $this->barrioSur, today()->toDateString());
    // Un barrio sin coordenadas no aparece en el mapa, pero sí cuenta para su zona.
    legajoEnBarrio($this, $this->barrioSinCoordenadas, today()->toDateString());

    $respuesta = $this->actingAs($this->usuario)
        ->get(route('estadisticas', ['preset' => 'hoy']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('mapaBarrios.disponible', true)
            ->where('mapaBarrios.barrios', [
                [
                    'id' => $this->barrioNorte->id,
                    'nombre' => 'Barrio Ficticio Norte',
                    'zonaId' => 1,
                    'zona' => 'Norte',
                    'latitud' => -33.31,
                    'longitud' => -60.24,
                    'legajos' => 2,
                    'intervenciones' => 3,
                    'problematicas' => [[
                        'id' => $violencia->id,
                        'nombre' => 'Violencia familiar',
                        'legajos' => 1,
                        'intervenciones' => 2,
                    ]],
                ],
                [
                    'id' => $this->barrioSur->id,
                    'nombre' => 'Barrio Ficticio Sur',
                    'zonaId' => 2,
                    'zona' => 'Sur',
                    'latitud' => -33.36,
                    'longitud' => -60.2,
                    'legajos' => 1,
                    'intervenciones' => 0,
                    'problematicas' => [],
                ],
            ])
            ->where('zonasBarrio', [
                ['id' => 1, 'nombre' => 'Norte', 'total' => 2],
                ['id' => 2, 'nombre' => 'Sur', 'total' => 2],
            ]));

    $mapa = json_encode($respuesta->viewData('page')['props']['mapaBarrios']);

    expect($mapa)->not->toContain('Inventada')
        ->not->toContain('41000')
        ->not->toContain('persona');

    Http::assertNothingSent();
});
