<?php

use App\Models\Legajo;
use App\Models\Persona;
use App\Models\Problematica;
use App\Models\SubProblematica;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
    ]);
});

function crearLegajoConProblematicas(array $nombresProblematicas, User $creador): Legajo
{
    $provincia = DB::table('provincias')->where('nombre', 'Buenos Aires')->value('id')
        ?? DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $localidad = DB::table('localidades')->where('nombre', 'San Nicolás de los Arroyos')->value('id')
        ?? DB::table('localidades')->insertGetId(['nombre' => 'San Nicolás de los Arroyos', 'provincia_id' => $provincia, 'codigo_postal' => 2900]);
    $persona = Persona::create([
        'nombre' => 'Juan',
        'apellido' => 'Causa',
        'dni' => (string) random_int(40000000, 49999999),
        'fecha_nacimiento' => '2008-01-01',
        'genero' => 'M',
        'localidad_id' => $localidad,
        'activo' => true,
    ]);

    $legajo = Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'CAU-'.uniqid(),
        'fecha_apertura' => today(),
        'nivel_riesgo' => 'Medio',
        'origen_derivacion' => 'Institución',
        'creado_por' => $creador->id,
    ]);

    $legajo->problematicas()->sync(
        collect($nombresProblematicas)
            ->map(fn (string $nombre) => Problematica::firstOrCreate(['nombre' => $nombre])->id)
            ->all(),
    );

    return $legajo;
}

function configurarEntramados(): void
{
    config([
        'services.entramados.url' => 'https://entramados.test/api',
        'services.entramados.key' => 'clave-de-prueba',
    ]);
}

/**
 * @return array<string, mixed>
 */
function respuestaEntramados(int $id = 77, ?string $dni = '45032239', ?int $problematicaId = null): array
{
    return [
        'existe' => true,
        'legajo' => [
            'id' => $id,
            'numero' => 'RPJ-77',
            'url' => 'https://entramados.test/legajo/'.$id.'/edit',
            'dni' => $dni,
            'nombre' => 'Juan',
            'apellido' => 'Causa',
            'fecha_nacimiento' => '2008-01-01',
            'telefono' => '3364 111111',
            'direccion' => 'Mitre 100',
            'provincia' => 'Buenos Aires',
            'localidad' => 'SAN NICOLÁS DE LOS ARROYOS',
            'barrio' => 'Un barrio que no existe en Prodenya',
            'problematica' => $problematicaId ? ['id' => $problematicaId, 'nombre' => 'Responsabilidad penal juvenil'] : null,
            'sub_problematica' => null,
            'prodenya' => null,
            'fecha_ingreso' => '2026-03-01',
            'organismo' => 'FISCALÍA DE RESP. PENAL JUVENIL',
            'detenido' => false,
            'continua_proceso_penal' => true,
            'fecha_aprehension' => null,
            'archivado' => false,
        ],
        'causas' => [['nombre' => 'Robo', 'articulo' => '164', 'ipp' => 'IPP-123', 'fecha' => '2026-02-10', 'descripcion' => 'Detalle']],
        'intervenciones' => [['fecha' => '2026-03-05', 'tipo' => 'ENTREVISTA->EN SEDE', 'derivacion' => null, 'descripcion' => 'Primera entrevista']],
    ];
}

test('the Entramados section stays hidden and the API is not called when the legajo is not tagged with juvenile criminal responsibility', function () {
    configurarEntramados();
    Http::fake();
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoConProblematicas(['Salud'], $admin);

    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->where('legajo.tiene_penal_juvenil', false)
            ->where('entramados', null));

    Http::assertNothingSent();
});

test('it brings the penal summary from the Entramados API with the key, and remembers the link', function () {
    configurarEntramados();
    Http::fake(['entramados.test/api/penal*' => Http::response(respuestaEntramados())]);
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoConProblematicas([Problematica::NOMBRE_PENAL_JUVENIL], $admin);

    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('entramados.estado', 'encontrado')
            ->where('entramados.legajo.numero', 'RPJ-77')
            ->where('entramados.causas.0.ipp', 'IPP-123')
            ->where('entramados.intervenciones.0.tipo', 'ENTREVISTA->EN SEDE'));

    Http::assertSent(fn ($request) => $request->hasHeader('API-KEY', 'clave-de-prueba')
        && ($request->data()['dni'] ?? null) === $legajo->persona->dni);
    expect($legajo->fresh()->entramados_legajo_id)->toBe(77);

    Cache::flush();
    $this->actingAs($admin)->get(route('legajos.show', $legajo))->assertOk();

    Http::assertSent(fn ($request) => (string) ($request->data()['id'] ?? '') === '77');
});

test('a failure of Entramados is shown as an error, not as a person without causes', function (Closure $respuesta) {
    configurarEntramados();
    Http::fake(['entramados.test/api/penal*' => $respuesta]);
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoConProblematicas([Problematica::NOMBRE_PENAL_JUVENIL], $admin);

    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('legajo.tiene_penal_juvenil', true)
            ->where('entramados.estado', 'error')
            ->where('entramados.causas', []));

    expect($legajo->fresh()->entramados_legajo_id)->toBeNull();
})->with([
    'server error' => [fn () => fn () => Http::response([], 500)],
    'wrong key' => [fn () => fn () => Http::response(['message' => 'No autorizado.'], 401)],
    'timeout' => [fn () => fn () => throw new ConnectionException('timeout')],
]);

test('a person without a legajo in Entramados and an unconfigured API are reported as such', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoConProblematicas([Problematica::NOMBRE_PENAL_JUVENIL], $admin);
    Http::fake(['entramados.test/api/penal*' => Http::response(['existe' => false])]);

    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page->where('entramados.estado', 'sin_configurar'));

    configurarEntramados();

    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page->where('entramados.estado', 'sin_legajo'));
});

test('a legajo can be linked by hand with its Entramados number', function () {
    configurarEntramados();
    Http::fake([
        'entramados.test/api/penal?numero=NO-EXISTE*' => Http::response(['existe' => false]),
        'entramados.test/api/penal*' => Http::response(respuestaEntramados(91)),
    ]);
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoConProblematicas([Problematica::NOMBRE_PENAL_JUVENIL], $admin);

    $this->actingAs($admin)
        ->post(route('legajos.entramados.vincular', $legajo), ['numero_entramados' => 'NO-EXISTE'])
        ->assertInvalid(['numero_entramados' => 'No hay un legajo con ese número en Entramados.']);

    $this->actingAs($admin)
        ->post(route('legajos.entramados.vincular', $legajo), ['numero_entramados' => 'RPJ-77'])
        ->assertSessionHasNoErrors();

    expect($legajo->fresh()->entramados_legajo_id)->toBe(91);
});

test('only legajos of juvenile criminal responsibility can be linked, and only by admin or administrative staff', function () {
    configurarEntramados();
    Http::fake(['entramados.test/api/penal*' => Http::response(respuestaEntramados())]);
    DB::table('roles')->insert(['id' => 5, 'nombre' => 'profesional', 'descripcion' => 'Intervenciones', 'creado_en' => now()]);
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->post(route('legajos.entramados.vincular', crearLegajoConProblematicas(['Salud'], $admin)), ['numero_entramados' => 'RPJ-77'])
        ->assertForbidden();

    $this->actingAs(User::factory()->create(['rol_id' => 5]))
        ->post(route('legajos.entramados.vincular', crearLegajoConProblematicas([Problematica::NOMBRE_PENAL_JUVENIL], $admin)), ['numero_entramados' => 'RPJ-77'])
        ->assertForbidden();
});

/**
 * @return array<string, mixed>
 */
function datosAltaConEntramados(array $extra = []): array
{
    $provincia = DB::table('provincias')->where('nombre', 'Buenos Aires')->value('id')
        ?? DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $localidad = DB::table('localidades')->where('nombre', 'San Nicolás de los Arroyos')->value('id')
        ?? DB::table('localidades')->insertGetId(['nombre' => 'San Nicolás de los Arroyos', 'provincia_id' => $provincia, 'codigo_postal' => 2900]);

    return [
        'nombre' => 'Juan',
        'apellido' => 'Causa',
        'dni' => '45032239',
        'fecha_nacimiento' => '2008-01-01',
        'genero' => 'M',
        'provincia_id' => $provincia,
        'localidad_id' => $localidad,
        'abrir_legajo' => true,
        'legajo_problematica_id' => Problematica::firstOrCreate(['nombre' => Problematica::NOMBRE_PENAL_JUVENIL])->id,
        'legajo_nivel_riesgo' => 'Alto',
        'legajo_origen_derivacion' => 'Fiscalía',
        ...$extra,
    ];
}

test('while creating a legajo, a DNI with a legajo in Entramados is reported with what is needed to preload it', function () {
    configurarEntramados();
    $rpj = Problematica::firstOrCreate(['nombre' => Problematica::NOMBRE_PENAL_JUVENIL]);
    Http::fake(['entramados.test/api/penal*' => Http::response(respuestaEntramados(77, '45032239', $rpj->id))]);
    $admin = User::factory()->create(['rol_id' => 1]);
    crearLegajoConProblematicas(['Salud'], $admin);

    $respuesta = $this->actingAs($admin)
        ->getJson(route('legajos.entramados.buscar', ['dni' => '45.032.239']))
        ->assertOk()
        ->assertJsonPath('estado', 'encontrado')
        ->assertJsonPath('legajo.numero', 'RPJ-77')
        ->assertJsonPath('legajo.problematica.id', $rpj->id)
        ->assertJsonPath('legajo.telefono', '3364 111111')
        ->assertJsonPath('legajo.localidad_id', DB::table('localidades')->where('nombre', 'San Nicolás de los Arroyos')->value('id'))
        ->assertJsonPath('legajo.barrio_id', null);

    expect($respuesta->json('legajo'))->not->toHaveKeys(['causas', 'intervenciones', 'dni', 'prodenya']);
});

test('while creating a legajo, the problematica and sub-problematica of Entramados are sent to preload them', function () {
    configurarEntramados();
    $rpj = Problematica::firstOrCreate(['nombre' => Problematica::NOMBRE_PENAL_JUVENIL]);
    $sub = SubProblematica::create(['nombre' => 'Delito contra la propiedad', 'problematica_id' => $rpj->id]);
    $respuesta = respuestaEntramados(77, '45032239', $rpj->id);
    $respuesta['legajo']['sub_problematica'] = ['id' => $sub->id, 'nombre' => 'DELITO CONTRA LA PROPIEDAD'];
    Http::fake(['entramados.test/api/penal*' => Http::response($respuesta)]);
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->getJson(route('legajos.entramados.buscar', ['dni' => '45032239']))
        ->assertOk()
        ->assertJsonPath('legajo.problematica', ['id' => $rpj->id, 'nombre' => 'Responsabilidad penal juvenil'])
        ->assertJsonPath('legajo.sub_problematica.id', $sub->id);
});

test('users who cannot see personal data or the situation are not told about Entramados', function () {
    configurarEntramados();
    Http::fake();
    DB::table('roles')->insert(['id' => 5, 'nombre' => 'profesional', 'descripcion' => 'Intervenciones', 'creado_en' => now()]);
    $profesional = User::factory()->create(['rol_id' => 5, 'secciones_legajo_visibles' => ['persona', 'seguimiento']]);

    $this->actingAs($profesional)
        ->getJson(route('legajos.entramados.buscar', ['dni' => '45032239']))
        ->assertExactJson(['estado' => 'sin_legajo']);

    Http::assertNothingSent();
});

test('a legajo created with its Entramados legajo is linked in both systems', function () {
    configurarEntramados();
    Http::fake([
        'entramados.test/api/penal/77/prodenya' => Http::response(['vinculado' => true]),
        'entramados.test/api/penal*' => Http::response(respuestaEntramados(77)),
    ]);
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->post(route('legajos.store'), datosAltaConEntramados(['entramados_legajo_id' => 77]))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', fn (string $mensaje) => str_contains($mensaje, 'vinculado con su legajo de Entramados'));

    $legajo = Legajo::sole();
    expect($legajo->entramados_legajo_id)->toBe(77)
        ->and($legajo->entramados_notificado_en)->not->toBeNull();

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && str_ends_with($request->url(), '/penal/77/prodenya')
        && $request['numero'] === $legajo->numero_legajo
        && $request['url'] === route('legajos.show', $legajo)
        && $request->hasHeader('API-KEY', 'clave-de-prueba'));
});

test('a legajo is not linked to an Entramados legajo of another person', function () {
    configurarEntramados();
    Http::fake(['entramados.test/api/penal*' => Http::response(respuestaEntramados(77))]);
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->post(route('legajos.store'), datosAltaConEntramados(['entramados_legajo_id' => 999]))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.type', 'warning');

    expect(Legajo::sole()->entramados_legajo_id)->toBeNull();
    Http::assertNotSent(fn ($request) => $request->method() === 'POST');
});

test('if Entramados could not be told about the link, it is retried the next time the legajo is opened', function () {
    configurarEntramados();
    Http::fakeSequence('entramados.test/api/penal/77/prodenya')
        ->push([], 500)
        ->push(['vinculado' => true]);
    Http::fake(['entramados.test/api/penal*' => Http::response(respuestaEntramados(77))]);
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)->post(route('legajos.store'), datosAltaConEntramados(['entramados_legajo_id' => 77]));
    $legajo = Legajo::sole();
    expect($legajo->entramados_legajo_id)->toBe(77)
        ->and($legajo->entramados_notificado_en)->toBeNull();

    $this->actingAs($admin)->get(route('legajos.show', $legajo))->assertOk();

    expect($legajo->fresh()->entramados_notificado_en)->not->toBeNull();
});

test('a different problematica in Entramados is reported and can be copied, leaving it in the history', function () {
    configurarEntramados();
    $rpj = Problematica::firstOrCreate(['nombre' => Problematica::NOMBRE_PENAL_JUVENIL]);
    Http::fake([
        'entramados.test/api/penal/*/prodenya' => Http::response(['vinculado' => true]),
        'entramados.test/api/penal*' => Http::response(respuestaEntramados(77, null, $rpj->id)),
    ]);
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoConProblematicas(['Salud'], $admin);
    $legajo->forceFill(['entramados_legajo_id' => 77, 'entramados_notificado_en' => now()])->save();

    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->where('entramados.estado', 'encontrado')
            ->where('entramados.problematica_distinta', true)
            ->where('puedeVincularEntramados', true));

    $this->actingAs($admin)
        ->post(route('legajos.entramados.problematica', $legajo))
        ->assertSessionHasNoErrors();

    $legajo->refresh()->unsetRelation('problematicas');
    expect($legajo->problematicaVigente()->id)->toBe($rpj->id)
        ->and($legajo->cambiosProblematica()->first()->motivo)->toBe('Actualizada para coincidir con Entramados.');

    Cache::flush();
    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page->where('entramados.problematica_distinta', false));
});
