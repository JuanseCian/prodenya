<?php

use App\Models\Intervencion;
use App\Models\Legajo;
use App\Models\Persona;
use App\Models\Problematica;
use App\Models\SubProblematica;
use App\Models\TipoIntervencion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
        ['id' => 2, 'nombre' => 'coordinador', 'descripcion' => 'Coordinación', 'creado_en' => now()],
        ['id' => 3, 'nombre' => 'profesional', 'descripcion' => 'Profesional', 'creado_en' => now()],
        ['id' => 4, 'nombre' => 'administrativo', 'descripcion' => 'Administrativo', 'creado_en' => now()],
        ['id' => 5, 'nombre' => 'consulta', 'descripcion' => 'Solo lectura', 'creado_en' => now()],
    ]);
    $provincia = DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $this->localidad = DB::table('localidades')->insertGetId([
        'nombre' => 'San Nicolás de los Arroyos',
        'provincia_id' => $provincia,
        'codigo_postal' => 2900,
    ]);
    $this->barrio = DB::table('barrios')->insertGetId(['nombre' => 'Barrio Ficticio', 'localidad_id' => $this->localidad]);
    $this->admin = User::factory()->create(['rol_id' => 1, 'name' => 'Admin Prueba']);
});

/**
 * Legajo ficticio abierto hoy, con la edad y el estado indicados.
 */
function legajoDetalle(object $test, int $edad = 10, string $estado = 'Abierto', ?int $profesionalId = null): Legajo
{
    static $numero = 0;
    $numero++;
    $persona = Persona::create([
        'nombre' => 'Nombre'.$numero,
        'apellido' => 'Ficticio',
        'dni' => (string) (40000000 + $numero),
        'fecha_nacimiento' => today()->subYears($edad)->subDay(),
        'genero' => 'F',
        'localidad_id' => $test->localidad,
        'barrio_id' => $test->barrio,
        'activo' => true,
    ]);

    return Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'FIC-'.$numero,
        'fecha_apertura' => today(),
        'fecha_cierre' => $estado === 'Abierto' ? null : today(),
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Prueba',
        'estado' => $estado,
        'profesional_id' => $profesionalId,
        'creado_por' => $test->admin->id,
    ]);
}

function intervencionDetalle(Legajo $legajo, TipoIntervencion $tipo, User $profesional): Intervencion
{
    return Intervencion::create([
        'legajo_id' => $legajo->id,
        'tipo_intervencion_id' => $tipo->id,
        'profesional_id' => $profesional->id,
        'fecha_intervencion' => today(),
        'hora_intervencion' => '10:00',
        'detalle' => 'Seguimiento ficticio.',
    ]);
}

test('the lazos comunitarios migration adds the problematica once', function () {
    expect(Problematica::query()->where('nombre', 'Lazos comunitarios')->count())->toBe(1);

    $migracion = require database_path('migrations/2026_12_25_122957_add_lazos_comunitarios_problematica.php');
    $migracion->up();

    expect(Problematica::query()->where('nombre', 'Lazos comunitarios')->count())->toBe(1);
});

test('the detail is not computed unless a topic is chosen, and unknown topics are ignored', function () {
    $this->actingAs($this->admin)
        ->get(route('estadisticas.legajos', ['preset' => 'mes_actual']))
        ->assertInertia(fn ($page) => $page
            ->where('detalle', null)
            ->where('temasDetalle', fn ($temas) => collect($temas)->pluck('value')->all() === ['medidas_abrigo', 'abuso_sexual', 'intento_suicidio', 'lazos_comunitarios']));

    $this->actingAs($this->admin)
        ->get(route('estadisticas.legajos', ['detalle' => 'tipo_intervencion']))
        ->assertInertia(fn ($page) => $page->where('detalle', null));

    $this->actingAs($this->admin)
        ->get(route('estadisticas.legajos', ['detalle' => 'cualquiera']))
        ->assertInertia(fn ($page) => $page->where('detalle', null));

    $this->actingAs($this->admin)
        ->get(route('estadisticas.problematicas', ['detalle' => 'abuso_sexual']))
        ->assertInertia(fn ($page) => $page->where('detalle', null)->where('temasDetalle', []));
});

test('shelter measures split into institution and extended family', function () {
    $medidas = Problematica::create(['nombre' => 'Medidas de abrigo']);
    $institucion = SubProblematica::create(['problematica_id' => $medidas->id, 'nombre' => 'Med. de abrigo en institución']);
    $ampliada60 = SubProblematica::create(['problematica_id' => $medidas->id, 'nombre' => 'Med. ampliada 60 días']);
    $ampliada180 = SubProblematica::create(['problematica_id' => $medidas->id, 'nombre' => 'Med. ampliada 180 días']);
    legajoDetalle($this)->asignarProblematica($medidas->id, $institucion->id);
    legajoDetalle($this, estado: 'Cerrado')->asignarProblematica($medidas->id, $ampliada60->id);
    legajoDetalle($this)->asignarProblematica($medidas->id, $ampliada180->id);
    legajoDetalle($this)->asignarProblematica($medidas->id);

    $this->actingAs($this->admin)
        ->get(route('estadisticas.legajos', ['preset' => 'mes_actual', 'detalle' => 'medidas_abrigo']))
        ->assertInertia(fn ($page) => $page
            ->where('detalle.disponible', true)
            ->where('detalle.titulo', 'Medidas de abrigo')
            ->where('detalle.kpis', ['total' => 4, 'abiertos' => 3, 'cerrados' => 1, 'aperturas' => 4])
            ->where('detalle.desglose', fn ($filas) => collect($filas)->mapWithKeys(fn ($fila) => [$fila['nombre'] => [$fila['total'], $fila['abiertos']]])->sortKeys()->all() === [
                'Familia ampliada' => [2, 1],
                'Institución' => [1, 1],
                'Sin subproblemática' => [1, 1],
            ]));
});

test('the legajos detail breaks the topic down by sub, age, gender, barrio and evolution', function () {
    $abuso = Problematica::create(['nombre' => 'Abuso sexual']);
    $grooming = SubProblematica::create(['problematica_id' => $abuso->id, 'nombre' => 'Grooming o ciberacoso']);
    $extrafamiliar = SubProblematica::create(['problematica_id' => $abuso->id, 'nombre' => 'Extrafamiliar']);
    legajoDetalle($this, edad: 4)->asignarProblematica($abuso->id, $grooming->id);
    legajoDetalle($this, edad: 15)->asignarProblematica($abuso->id, $extrafamiliar->id);
    legajoDetalle($this, edad: 15)->asignarProblematica(Problematica::create(['nombre' => 'Otra'])->id);

    $this->actingAs($this->admin)
        ->get(route('estadisticas.legajos', ['preset' => 'mes_actual', 'detalle' => 'abuso_sexual']))
        ->assertInertia(fn ($page) => $page
            ->where('detalle.titulo', 'Abuso sexual infantil')
            ->where('detalle.kpis.total', 2)
            ->where('detalle.desglose', fn ($filas) => collect($filas)->pluck('total', 'nombre')->sortKeys()->all() === ['Extrafamiliar' => 1, 'Grooming o ciberacoso' => 1])
            ->where('detalle.edades', fn ($edades) => collect($edades)->pluck('total', 'id')->all() === ['0-5' => 1, '6-12' => 0, '13-17' => 1, '18-21' => 0, '22+' => 0])
            ->where('detalle.generos', [['nombre' => 'Femenino', 'total' => 2]])
            ->where('detalle.barrios', [['id' => $this->barrio, 'nombre' => 'Barrio Ficticio', 'total' => 2]])
            ->where('detalle.evolucion.aperturas', fn ($serie) => collect($serie)->sum() === 2));
});

test('the suicide attempt topic counts only that sub-problematica and respects the general filters', function () {
    $salud = Problematica::create(['nombre' => 'Salud']);
    $intento = SubProblematica::create(['problematica_id' => $salud->id, 'nombre' => 'Autolesión - intento de suicidio']);
    $mental = SubProblematica::create(['problematica_id' => $salud->id, 'nombre' => 'Mental']);
    legajoDetalle($this)->asignarProblematica($salud->id, $intento->id);
    legajoDetalle($this, estado: 'Cerrado')->asignarProblematica($salud->id, $intento->id);
    legajoDetalle($this)->asignarProblematica($salud->id, $mental->id);

    $this->actingAs($this->admin)
        ->get(route('estadisticas.legajos', ['preset' => 'mes_actual', 'detalle' => 'intento_suicidio']))
        ->assertInertia(fn ($page) => $page
            ->where('detalle.kpis', ['total' => 2, 'abiertos' => 1, 'cerrados' => 1, 'aperturas' => 2])
            ->where('detalle.desglose', fn ($filas) => collect($filas)->pluck('nombre')->all() === ['Autolesión - intento de suicidio']));

    $this->actingAs($this->admin)
        ->get(route('estadisticas.legajos', ['preset' => 'mes_actual', 'detalle' => 'intento_suicidio', 'estado' => 'Cerrado', 'problematica' => 9999]))
        ->assertInertia(fn ($page) => $page->where('detalle.kpis.total', 1));
});

test('the lazos comunitarios topic uses the new problematica', function () {
    $lazos = Problematica::query()->where('nombre', 'Lazos comunitarios')->firstOrFail();
    legajoDetalle($this)->asignarProblematica($lazos->id);

    $this->actingAs($this->admin)
        ->get(route('estadisticas.legajos', ['preset' => 'mes_actual', 'detalle' => 'lazos_comunitarios']))
        ->assertInertia(fn ($page) => $page
            ->where('detalle.disponible', true)
            ->where('detalle.kpis.total', 1));
});

test('a topic missing from the catalog is reported as unavailable', function () {
    $this->actingAs($this->admin)
        ->get(route('estadisticas.legajos', ['detalle' => 'medidas_abrigo']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('detalle.disponible', false)
            ->where('detalle.mensaje', 'Este tema no está cargado en las problemáticas del sistema.'));
});

test('the interventions detail covers a topic and a chosen intervention type', function () {
    $abuso = Problematica::create(['nombre' => 'Abuso sexual']);
    $otra = Problematica::create(['nombre' => 'Otra']);
    $entrevista = TipoIntervencion::create(['nombre' => 'Entrevista', 'activo' => true]);
    $visita = TipoIntervencion::create(['nombre' => 'Visita domiciliaria', 'activo' => true]);
    $abierto = legajoDetalle($this);
    $abierto->asignarProblematica($abuso->id);
    $cerrado = legajoDetalle($this, estado: 'Cerrado');
    $cerrado->asignarProblematica($abuso->id);
    $ajeno = legajoDetalle($this);
    $ajeno->asignarProblematica($otra->id);
    intervencionDetalle($abierto, $entrevista, $this->admin);
    intervencionDetalle($abierto, $visita, $this->admin);
    intervencionDetalle($cerrado, $entrevista, $this->admin);
    intervencionDetalle($ajeno, $entrevista, $this->admin);

    $this->actingAs($this->admin)
        ->get(route('estadisticas.intervenciones', ['preset' => 'mes_actual', 'detalle' => 'abuso_sexual']))
        ->assertInertia(fn ($page) => $page
            ->where('temasDetalle', fn ($temas) => collect($temas)->last()['value'] === 'tipo_intervencion')
            ->where('detalle.kpis', ['total' => 3, 'legajos' => 2, 'abiertos' => 2, 'cerrados' => 1])
            ->where('detalle.tipos', fn ($tipos) => collect($tipos)->pluck('total', 'nombre')->sortKeys()->all() === ['Entrevista' => 2, 'Visita domiciliaria' => 1])
            ->where('detalle.evolucion.intervenciones', fn ($serie) => collect($serie)->sum() === 3));

    $this->actingAs($this->admin)
        ->get(route('estadisticas.intervenciones', ['preset' => 'mes_actual', 'detalle' => 'tipo_intervencion', 'detalle_tipo' => $entrevista->id]))
        ->assertInertia(fn ($page) => $page
            ->where('detalle.titulo', 'Entrevista')
            ->where('detalle.tipo', $entrevista->id)
            ->where('detalle.kpis', ['total' => 3, 'legajos' => 3, 'abiertos' => 2, 'cerrados' => 1])
            ->where('detalle.tipos', null)
            ->where('detalle.problematicas', fn ($filas) => collect($filas)->pluck('total', 'nombre')->sortKeys()->all() === ['Abuso sexual' => 2, 'Otra' => 1])
            ->where('detalle.barrios', [['id' => $this->barrio, 'nombre' => 'Barrio Ficticio', 'total' => 3]]));

    $this->actingAs($this->admin)
        ->get(route('estadisticas.intervenciones', ['detalle' => 'tipo_intervencion']))
        ->assertInertia(fn ($page) => $page
            ->where('detalle.disponible', false)
            ->where('detalle.mensaje', 'Elegí un tipo de intervención.'));
});

test('only admin and coordination see the detail by professional in charge', function (int $rolId, bool $ve) {
    $abuso = Problematica::create(['nombre' => 'Abuso sexual']);
    $tipo = TipoIntervencion::create(['nombre' => 'Entrevista', 'activo' => true]);
    $profesional = User::factory()->create(['rol_id' => 3, 'name' => 'Profesional Ficticia']);
    $legajo = legajoDetalle($this, profesionalId: $profesional->id);
    $legajo->asignarProblematica($abuso->id);
    intervencionDetalle($legajo, $tipo, $profesional);
    $usuario = User::factory()->create(['rol_id' => $rolId]);

    $this->actingAs($usuario)
        ->get(route('estadisticas.legajos', ['preset' => 'mes_actual', 'detalle' => 'abuso_sexual']))
        ->assertOk()
        ->assertInertia(fn ($page) => $ve
            ? $page->where('detalle.profesionales', [['id' => $profesional->id, 'nombre' => 'Profesional Ficticia', 'total' => 1]])
            : $page->where('detalle.profesionales', null));

    $this->actingAs($usuario)
        ->get(route('estadisticas.intervenciones', ['preset' => 'mes_actual', 'detalle' => 'abuso_sexual']))
        ->assertOk()
        ->assertInertia(fn ($page) => $ve
            ? $page->where('detalle.profesionales.0.nombre', 'Profesional Ficticia')
            : $page->where('detalle.profesionales', null));
})->with([
    'admin' => [1, true],
    'coordinador' => [2, true],
    'profesional' => [3, false],
    'administrativo' => [4, false],
    'consulta' => [5, false],
]);
