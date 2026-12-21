<?php

use App\Models\AuditoriaEvento;
use App\Models\GrupoFamiliar;
use App\Models\Legajo;
use App\Models\Persona;
use App\Models\User;
use App\Models\VinculoFamiliar;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
        ['id' => 5, 'nombre' => 'profesional', 'descripcion' => 'Intervenciones', 'creado_en' => now()],
    ]);
});

function configurarGenero(): void
{
    config([
        'services.genero.url' => 'https://genero.test/api',
        'services.genero.key' => 'clave-de-prueba',
    ]);
}

function personaParaGenero(string $dni, string $nombre = 'Luz'): Persona
{
    $provincia = DB::table('provincias')->where('nombre', 'Buenos Aires')->value('id')
        ?? DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $localidad = DB::table('localidades')->where('nombre', 'San Nicolás de los Arroyos')->value('id')
        ?? DB::table('localidades')->insertGetId(['nombre' => 'San Nicolás de los Arroyos', 'provincia_id' => $provincia, 'codigo_postal' => 2900]);

    return Persona::create([
        'nombre' => $nombre,
        'apellido' => 'Prueba',
        'dni' => $dni,
        'fecha_nacimiento' => '2012-01-01',
        'genero' => 'F',
        'localidad_id' => $localidad,
        'activo' => true,
    ]);
}

/**
 * Legajo de una niña con su madre en la red familiar.
 */
function legajoConMadre(User $creador): Legajo
{
    $nina = personaParaGenero('45111222');
    $madre = personaParaGenero('30111222', 'Ana');
    $legajo = Legajo::create([
        'persona_id' => $nina->id,
        'numero_legajo' => 'GEN-'.uniqid(),
        'fecha_apertura' => today(),
        'nivel_riesgo' => 'Medio',
        'origen_derivacion' => 'Institución',
        'creado_por' => $creador->id,
    ]);
    $grupo = GrupoFamiliar::create(['nombre' => 'Familia Prueba', 'creado_por' => $creador->id]);
    VinculoFamiliar::create([
        'grupo_familiar_id' => $grupo->id,
        'persona_id' => $nina->id,
        'persona_relacionada_id' => $madre->id,
        'tipo_vinculo' => 'madre',
        'creado_por' => $creador->id,
    ]);

    return $legajo;
}

/**
 * @return array<string, mixed>
 */
function marcasDeGenero(bool $iveMenor = false): array
{
    return ['personas' => [
        [
            'dni' => '30111222',
            'url' => 'https://genero.test/personas/9/edit',
            'victima' => ['casos' => 2, 'abiertos' => 1],
            'agresor' => ['genero' => false, 'masculinidades' => ['casos' => 0, 'abiertos' => 0]],
        ],
        [
            'dni' => '45111222',
            'url' => 'https://genero.test/personas/10/edit',
            'victima' => ['casos' => 0, 'abiertos' => 0],
            'agresor' => ['genero' => false, 'masculinidades' => ['casos' => 0, 'abiertos' => 0]],
            ...($iveMenor ? ['ive_menor' => true] : []),
        ],
    ]];
}

test('while creating a legajo, a DNI registered in Género is reported with only the personal data to preload', function () {
    configurarGenero();
    Http::fake(['genero.test/api/persona/30111222' => Http::response(['existe' => true, 'data' => [
        'dni' => '30111222',
        'nombre' => 'Ana',
        'apellido' => 'Prueba',
        'fecha_nacimiento' => '1990-04-02',
        'telefono' => '3364 222222',
        'sexo' => 'Femenino',
        'direccion' => 'Mitre 200',
        'provincia_id' => 1,
        'provincia' => 'BUENOS AIRES',
        'localidad' => 'San Nicolas de los Arroyos',
        'barrio' => 'centro',
    ]])]);
    $admin = User::factory()->create(['rol_id' => 1]);
    $localidad = personaParaGenero('10000001')->localidad;
    $barrio = DB::table('barrios')->insertGetId(['nombre' => 'Centro', 'localidad_id' => $localidad->id]);

    $this->actingAs($admin)
        ->getJson(route('legajos.genero.buscar', ['dni' => '30.111.222']))
        ->assertOk()
        ->assertExactJson(['estado' => 'encontrado', 'persona' => [
            'nombre' => 'Ana',
            'apellido' => 'Prueba',
            'fecha_nacimiento' => '1990-04-02',
            'telefono' => '3364 222222',
            'direccion' => 'Mitre 200',
            'genero' => 'F',
            'provincia_id' => $localidad->provincia_id,
            'localidad_id' => $localidad->id,
            'barrio_id' => $barrio,
        ]]);

    expect(AuditoriaEvento::where('evento', 'legajo.genero_consultado_alta')->sole())
        ->usuario_id->toBe($admin->id)
        ->datos_despues->toMatchArray(['dni' => '30111222', 'estado' => 'encontrado']);
});

test('users who cannot see personal data or the situation are not told about Género', function () {
    configurarGenero();
    Http::fake();
    $profesional = User::factory()->create(['rol_id' => 5, 'secciones_legajo_visibles' => ['persona', 'seguimiento']]);

    $this->actingAs($profesional)
        ->getJson(route('legajos.genero.buscar', ['dni' => '30111222']))
        ->assertExactJson(['estado' => 'sin_registro', 'persona' => null]);

    Http::assertNothingSent();
});

test('the legajo brings the Género marks of the child and the family network, deferred and audited', function () {
    configurarGenero();
    Http::fake(['genero.test/api/prodenya/marcas' => Http::response(marcasDeGenero(iveMenor: true))]);
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = legajoConMadre($admin);

    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('genero')
            ->loadDeferredProps(fn (Assert $recarga) => $recarga
                ->where('genero.estado', 'encontrado')
                ->has('genero.personas', 2)
                ->where('genero.personas.0.rol', 'Persona del legajo')
                ->where('genero.personas.0.ive_menor', true)
                ->where('genero.personas.1.rol', 'Madre')
                ->where('genero.personas.1.victima', ['casos' => 2, 'abiertos' => 1])
                ->where('genero.personas.1.url', 'https://genero.test/personas/9/edit')));

    Http::assertSent(fn ($request) => $request->hasHeader('API-KEY', 'clave-de-prueba')
        && $request['dnis'] === ['30111222', '45111222']);
    expect(AuditoriaEvento::where('evento', 'legajo.genero_consultado')->sole()->datos_despues)
        ->toMatchArray(['personas_consultadas' => 2, 'personas_con_marcas' => 2]);
});

test('the IVE mark only reaches admin and coordination, and the network only who sees the links', function () {
    configurarGenero();
    Http::fake(['genero.test/api/prodenya/marcas' => Http::response(marcasDeGenero(iveMenor: true))]);
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = legajoConMadre($admin);
    $profesional = User::factory()->create(['rol_id' => 5, 'secciones_legajo_visibles' => ['persona', 'seguimiento', 'situacion']]);
    $legajo->update(['profesional_id' => $profesional->id]);

    $this->actingAs($profesional)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $recarga) => $recarga
                ->has('genero.personas', 0)));

    Http::assertSent(fn ($request) => $request['dnis'] === ['45111222']);
});

test('a Género failure is shown as an error and the legajo still loads', function () {
    configurarGenero();
    Http::fake(fn () => throw new ConnectionException('Sin conexión'));
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = legajoConMadre($admin);

    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $recarga) => $recarga
                ->where('genero.estado', 'error')
                ->has('genero.personas', 0)));
});

test('without configuration or without the situation section, Género is not queried', function () {
    Http::fake();
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = legajoConMadre($admin);

    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page->where('genero', null));

    configurarGenero();
    $sinSituacion = User::factory()->create(['rol_id' => 5, 'secciones_legajo_visibles' => ['persona', 'seguimiento']]);
    $legajo->update(['profesional_id' => $sinSituacion->id]);

    $this->actingAs($sinSituacion)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page->where('genero', null));

    Http::assertNothingSent();
});

test('without the personal data section the child is listed only by role, and foreign links are dropped', function () {
    configurarGenero();
    $marcas = marcasDeGenero();
    $marcas['personas'][1]['victima'] = ['casos' => 1, 'abiertos' => 1];
    $marcas['personas'][1]['url'] = 'javascript:alert(1)';
    $marcas['personas'][0]['url'] = 'https://otro-sitio.test/personas/9/edit';
    Http::fake(['genero.test/api/prodenya/marcas' => Http::response($marcas)]);
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = legajoConMadre($admin);
    $profesional = User::factory()->create(['rol_id' => 5, 'secciones_legajo_visibles' => ['seguimiento', 'situacion']]);
    $legajo->update(['profesional_id' => $profesional->id]);

    $this->actingAs($profesional)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $recarga) => $recarga
                ->has('genero.personas', 1)
                ->where('genero.personas.0.nombre', 'Persona del legajo')
                ->where('genero.personas.0.url', null)));

    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $recarga) => $recarga
                ->where('genero.personas.1.rol', 'Madre')
                ->where('genero.personas.1.url', null)));
});

test('the Género autocomplete works with only the URL configured, and the marks still need the key', function () {
    config(['services.genero.url' => 'https://genero.test/api', 'services.genero.key' => null]);
    Http::fake(['genero.test/api/persona/30111222' => Http::response(['existe' => true, 'data' => ['nombre' => 'Ana', 'apellido' => 'Prueba']])]);
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->getJson(route('legajos.genero.buscar', ['dni' => '30111222']))
        ->assertJsonPath('estado', 'encontrado')
        ->assertJsonPath('persona.nombre', 'Ana');

    Http::assertSent(fn ($request) => ! $request->hasHeader('API-KEY'));

    $this->actingAs($admin)
        ->get(route('legajos.show', legajoConMadre($admin)))
        ->assertInertia(fn (Assert $page) => $page->where('genero', null));
});
