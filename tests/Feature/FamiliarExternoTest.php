<?php

use App\Models\Legajo;
use App\Models\Persona;
use App\Models\Problematica;
use App\Models\User;
use App\Models\VinculoFamiliar;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
        ['id' => 3, 'nombre' => 'consulta', 'descripcion' => 'Solo lectura', 'creado_en' => now()],
    ]);

    $provincia = DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $this->localidad = DB::table('localidades')->insertGetId([
        'nombre' => 'San Nicolás de los Arroyos',
        'provincia_id' => $provincia,
        'codigo_postal' => 2900,
    ]);
    DB::table('barrios')->insert(['nombre' => 'Villa Pulmón', 'localidad_id' => $this->localidad]);

    $this->admin = User::factory()->create(['rol_id' => 1]);
    $this->legajo = legajoDeMenor($this, 'Luz', '45111222');
});

function legajoDeMenor($test, string $nombre, string $dni): Legajo
{
    $persona = Persona::create([
        'nombre' => $nombre,
        'apellido' => 'Pérez',
        'dni' => $dni,
        'fecha_nacimiento' => '2014-01-01',
        'genero' => 'F',
        'localidad_id' => $test->localidad,
        'activo' => true,
    ]);

    return Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'FAM-'.$dni,
        'fecha_apertura' => today(),
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Escuela',
        'estado' => 'Abierto',
        'creado_por' => $test->admin->id,
    ]);
}

/**
 * @param  array<string, mixed>  $familiar
 */
function registrarFamiliar($test, Legajo $legajo, array $familiar, string $tipo = 'madre')
{
    return $test->actingAs($test->admin)->post(route('legajos.vinculos.store', $legajo), [
        'tipo_vinculo' => $tipo,
        'familiar' => $familiar,
    ]);
}

test('a relative who is not in the system can be registered and linked to the legajo', function () {
    registrarFamiliar($this, $this->legajo, [
        'apellido' => 'Pérez',
        'nombre' => 'Ana',
        'dni' => '22111222',
        'telefono' => '3364 111111',
        'direccion_calle' => 'Mitre',
        'direccion_numero' => '123',
        'barrio' => 'Villa Pulmón',
    ])->assertSessionHasNoErrors()->assertSessionHas('status', 'Familiar registrado y vinculado al legajo.');

    $madre = Persona::where('dni', '22111222')->sole();

    expect($madre->legajos()->exists())->toBeFalse()
        ->and($madre->fecha_nacimiento)->toBeNull()
        ->and($madre->edad)->toBeNull()
        ->and($madre->barrio->nombre)->toBe('Villa Pulmón')
        ->and($madre->localidad_id)->toBe($this->localidad)
        ->and(VinculoFamiliar::sole()->tipo_vinculo)->toBe('madre');

    $this->actingAs($this->admin)
        ->get(route('legajos.show', $this->legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->where('vinculos.0.tipo', 'madre')
            ->where('vinculos.0.persona.nombre', 'Pérez, Ana')
            ->where('vinculos.0.persona.externo', true)
            ->where('vinculos.0.persona.legajo', null)
            ->where('vinculos.0.persona.telefono', '3364 111111')
            ->where('vinculos.0.persona.barrio', 'Villa Pulmón')
            ->where('tiposVinculo', fn ($tipos) => collect($tipos)->contains('otro responsable'))
            ->where('barrios', ['Villa Pulmón']));
});

test('registering a relative requires a name and a known link, and does not duplicate a DNI', function () {
    registrarFamiliar($this, $this->legajo, ['apellido' => '', 'nombre' => ''], 'vecino')
        ->assertSessionHasErrors([
            'familiar.apellido' => 'Ingresá el apellido del familiar.',
            'familiar.nombre' => 'Ingresá el nombre del familiar.',
            'tipo_vinculo' => 'El tipo de vínculo no es válido.',
        ]);

    registrarFamiliar($this, $this->legajo, ['apellido' => 'Gómez', 'nombre' => 'Ana', 'dni' => '45111222'])
        ->assertSessionHasErrors(['familiar.dni' => 'Ya hay una persona registrada con ese DNI: buscala en «Buscar en el sistema».']);

    registrarFamiliar($this, $this->legajo, ['apellido' => 'Gómez', 'nombre' => 'Ana', 'barrio' => 'Inventado'])
        ->assertSessionHasErrors(['familiar.barrio' => 'Elegí un barrio de la lista.']);

    expect(Persona::count())->toBe(1);
});

test('a registered relative is reused for a sibling legajo instead of being loaded twice', function () {
    registrarFamiliar($this, $this->legajo, ['apellido' => 'Pérez', 'nombre' => 'Ana', 'dni' => '22111222'])->assertSessionHasNoErrors();
    $madre = Persona::where('dni', '22111222')->sole();
    $hermano = legajoDeMenor($this, 'Tomás', '47111222');

    $this->actingAs($this->admin)
        ->getJson(route('actas.personas', ['q' => '22111']))
        ->assertJsonPath('0.nombre', 'Pérez, Ana')
        ->assertJsonPath('0.legajo', null);

    $this->actingAs($this->admin)
        ->post(route('legajos.vinculos.store', $hermano), ['persona_relacionada_id' => $madre->id, 'tipo_vinculo' => 'madre'])
        ->assertSessionHasNoErrors();

    expect(Persona::where('dni', '22111222')->count())->toBe(1)
        ->and(VinculoFamiliar::where('persona_relacionada_id', $madre->id)->count())->toBe(2);
});

test('the data of a registered relative can be updated, but not the data of someone with a legajo', function () {
    registrarFamiliar($this, $this->legajo, ['apellido' => 'Pérez', 'nombre' => 'Ana'])->assertSessionHasNoErrors();
    $vinculo = VinculoFamiliar::sole();

    $this->actingAs($this->admin)
        ->patch(route('legajos.vinculos.familiar', [$this->legajo, $vinculo]), [
            'apellido' => 'Pérez',
            'nombre' => 'Ana María',
            'dni' => '22111222',
            'fecha_nacimiento' => '1985-04-02',
            'telefono' => '3364 222222',
        ])
        ->assertSessionHasNoErrors();

    $madre = $vinculo->personaRelacionada->fresh();
    expect($madre->nombre)->toBe('Ana María')
        ->and($madre->dni)->toBe('22111222')
        ->and($madre->edad)->toBe($madre->fecha_nacimiento->age);

    $hermano = legajoDeMenor($this, 'Tomás', '47111222');
    $this->actingAs($this->admin)
        ->post(route('legajos.vinculos.store', $this->legajo), ['persona_relacionada_id' => $hermano->persona_id, 'tipo_vinculo' => 'hermano/a'])
        ->assertSessionHasNoErrors();
    $conLegajo = VinculoFamiliar::where('persona_relacionada_id', $hermano->persona_id)->sole();

    $this->actingAs($this->admin)
        ->patch(route('legajos.vinculos.familiar', [$this->legajo, $conLegajo]), ['apellido' => 'X', 'nombre' => 'Y'])
        ->assertStatus(422);
});

test('registered relatives can fill the responsible adult of an AUH form', function () {
    registrarFamiliar($this, $this->legajo, ['apellido' => 'Pérez', 'nombre' => 'Ana', 'dni' => '22111222', 'telefono' => '3364 111111'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->admin)
        ->get(route('legajos.show', $this->legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auh.formulario.personas.0.nombre', 'Pérez, Ana')
            ->where('auh.formulario.personas.0.dni', '22111222')
            ->where('auh.formulario.personas.0.telefono', '3364 111111'));
});

test('read-only users cannot register relatives', function () {
    $consulta = User::factory()->create(['rol_id' => 3]);

    $this->actingAs($consulta)
        ->post(route('legajos.vinculos.store', $this->legajo), ['tipo_vinculo' => 'madre', 'familiar' => ['apellido' => 'A', 'nombre' => 'B']])
        ->assertForbidden();

    expect(Persona::count())->toBe(1);
});

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function datosAltaDeFamiliar($test, Persona $persona, array $extra = []): array
{
    return [
        'persona_id' => $persona->id,
        'nombre' => $persona->nombre,
        'apellido' => $persona->apellido,
        'dni' => $persona->dni,
        'fecha_nacimiento' => $persona->fecha_nacimiento?->toDateString(),
        'genero' => 'M',
        'provincia_id' => DB::table('localidades')->where('id', $test->localidad)->value('provincia_id'),
        'localidad_id' => $test->localidad,
        'abrir_legajo' => true,
        'legajo_problematica_id' => Problematica::firstOrCreate(['nombre' => 'Vulneración de derechos'])->id,
        'legajo_nivel_riesgo' => 'Medio',
        'legajo_origen_derivacion' => 'Escuela',
        ...$extra,
    ];
}

test('a minor relative registered as external is recognized when opening their own legajo and keeps the family network', function () {
    registrarFamiliar($this, $this->legajo, [
        'apellido' => 'Pérez',
        'nombre' => 'Tomás',
        'dni' => '50111222',
        'fecha_nacimiento' => '2016-05-05',
    ], 'primo/a')->assertSessionHasNoErrors();
    $tomas = Persona::where('dni', '50111222')->sole();
    $redEsperada = [['tipo' => 'primo/a', 'persona' => 'Pérez, Luz', 'numero_legajo' => 'FAM-45111222']];

    $this->actingAs($this->admin)
        ->getJson(route('legajos.coincidencias', ['dni' => '50.111.222']))
        ->assertOk()
        ->assertJsonPath('0.id', $tomas->id)
        ->assertJsonPath('0.red_familiar', $redEsperada);

    $this->actingAs($this->admin)
        ->get(route('legajos.create', ['persona' => $tomas->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('personaExistente.id', $tomas->id)
            ->where('personaExistente.dni', '50111222')
            ->where('personaExistente.fecha_nacimiento', '2016-05-05')
            ->where('personaExistente.red_familiar', $redEsperada));

    $personas = Persona::count();

    $this->actingAs($this->admin)
        ->post(route('legajos.store'), datosAltaDeFamiliar($this, $tomas))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', fn (string $mensaje) => str_contains($mensaje, 'conserva su red familiar'));

    $legajoTomas = $tomas->legajos()->sole();
    expect(Persona::count())->toBe($personas);

    $this->actingAs($this->admin)
        ->get(route('legajos.show', $legajoTomas))
        ->assertInertia(fn (Assert $page) => $page
            ->where('vinculos.0.tipo', 'primo/a')
            ->where('vinculos.0.persona.nombre', 'Pérez, Luz')
            ->where('vinculos.0.persona.legajo.numero_legajo', 'FAM-45111222'));

    $this->actingAs($this->admin)
        ->get(route('legajos.show', $this->legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->where('vinculos.0.persona.externo', false)
            ->where('vinculos.0.persona.legajo.id', $legajoTomas->id));
});

test('an external relative without DNI is suggested by name and birth date, and people with a legajo are never suggested', function () {
    registrarFamiliar($this, $this->legajo, ['apellido' => 'Pérez', 'nombre' => 'Mía', 'fecha_nacimiento' => '2020-01-01'], 'hermano/a');
    $mia = Persona::where('nombre', 'Mía')->sole();

    $this->actingAs($this->admin)
        ->getJson(route('legajos.coincidencias', ['apellido' => 'Pérez', 'nombre' => 'Mía', 'fecha_nacimiento' => '2020-01-01']))
        ->assertJsonPath('0.id', $mia->id);

    $this->actingAs($this->admin)
        ->getJson(route('legajos.coincidencias', ['apellido' => 'Pérez', 'nombre' => 'Mía', 'fecha_nacimiento' => '2019-01-01']))
        ->assertExactJson([]);

    $this->actingAs($this->admin)
        ->getJson(route('legajos.coincidencias', ['dni' => '45111222']))
        ->assertExactJson([]);
});

test('a legajo cannot be opened twice on the same person', function () {
    $this->actingAs($this->admin)
        ->post(route('legajos.store'), datosAltaDeFamiliar($this, $this->legajo->persona))
        ->assertInvalid(['persona_id' => 'Esta persona ya tiene un legajo.']);
});

test('each legajo shows the family link from its own side', function (string $tipo, string $visto) {
    $otro = legajoDeMenor($this, 'Sol', '46111222');

    $this->actingAs($this->admin)
        ->post(route('legajos.vinculos.store', $this->legajo), ['persona_relacionada_id' => $otro->persona_id, 'tipo_vinculo' => $tipo])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->admin)
        ->get(route('legajos.show', $this->legajo))
        ->assertInertia(fn (Assert $page) => $page->where('vinculos.0.tipo', $tipo));

    $this->actingAs($this->admin)
        ->get(route('legajos.show', $otro))
        ->assertInertia(fn (Assert $page) => $page->where('vinculos.0.tipo', $visto));
})->with([
    'nephew seen as aunt' => ['sobrino/a', 'tío/a'],
    'child seen as mother (by gender)' => ['hijo/a', 'madre'],
    'sibling stays the same' => ['hermano/a', 'hermano/a'],
    'guardian seen as ward' => ['tutor/a', 'persona a cargo'],
]);

test('suggestions show only what is needed to recognize the person, and the family network only to roles that see it', function () {
    DB::table('roles')->insert(['id' => 2, 'nombre' => 'operador', 'descripcion' => 'Carga', 'creado_en' => now()]);
    registrarFamiliar($this, $this->legajo, ['apellido' => 'Pérez', 'nombre' => 'Tomás', 'dni' => '50111222', 'telefono' => '3364 000000', 'observaciones' => 'Dato sensible'], 'primo/a');

    $respuesta = $this->actingAs($this->admin)
        ->getJson(route('legajos.coincidencias', ['dni' => '50111222']))
        ->assertOk()
        ->assertJsonPath('0.dni', '…222')
        ->assertJsonPath('0.red_familiar.0.tipo', 'primo/a');
    expect($respuesta->json('0'))->not->toHaveKeys(['telefono', 'observaciones', 'direccion_calle', 'email']);

    $this->actingAs(User::factory()->create(['rol_id' => 2]))
        ->getJson(route('legajos.coincidencias', ['dni' => '50111222']))
        ->assertOk()
        ->assertJsonPath('0.red_familiar', []);
});

test('users who cannot see personal data get no suggestions and no preloaded person', function () {
    DB::table('roles')->insert(['id' => 5, 'nombre' => 'profesional', 'descripcion' => 'Intervenciones', 'creado_en' => now()]);
    registrarFamiliar($this, $this->legajo, ['apellido' => 'Pérez', 'nombre' => 'Tomás', 'dni' => '50111222'], 'primo/a');
    $tomas = Persona::where('dni', '50111222')->sole();
    $profesional = User::factory()->create(['rol_id' => 5, 'secciones_legajo_visibles' => ['seguimiento']]);

    $this->actingAs($profesional)
        ->getJson(route('legajos.coincidencias', ['dni' => '50111222']))
        ->assertExactJson([]);

    $this->actingAs($profesional)
        ->get(route('legajos.create', ['persona' => $tomas->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('personaExistente', null)
            ->where('avisoPersona', fn (?string $aviso) => $aviso !== null));
});

test('invalid search parameters are rejected instead of failing', function (array $parametros) {
    $this->actingAs($this->admin)
        ->getJson(route('legajos.coincidencias', $parametros))
        ->assertUnprocessable();
})->with([
    'invalid date' => [['apellido' => 'Pérez', 'nombre' => 'Mía', 'fecha_nacimiento' => '2020-13-45']],
    'dni as array' => [['dni' => ['1']]],
    'surname as array' => [['apellido' => ['x'], 'nombre' => 'Mía']],
]);

test('a namesake with a different DNI is not suggested', function () {
    registrarFamiliar($this, $this->legajo, ['apellido' => 'Pérez', 'nombre' => 'Mía', 'dni' => '50999888'], 'hermano/a');

    $this->actingAs($this->admin)
        ->getJson(route('legajos.coincidencias', ['dni' => '50111222', 'apellido' => 'Pérez', 'nombre' => 'Mía']))
        ->assertExactJson([]);
});

test('opening a legajo on a registered person cannot change their identity or erase their data', function () {
    registrarFamiliar($this, $this->legajo, [
        'apellido' => 'Pérez', 'nombre' => 'Tomás', 'dni' => '50111222', 'fecha_nacimiento' => '2016-05-05', 'telefono' => '3364 000000',
    ], 'primo/a');
    $tomas = Persona::where('dni', '50111222')->sole();

    $this->actingAs($this->admin)
        ->post(route('legajos.store'), datosAltaDeFamiliar($this, $tomas, ['dni' => '30999888']))
        ->assertInvalid(['dni' => 'El DNI no coincide con el de la persona registrada.']);

    $this->actingAs($this->admin)
        ->post(route('legajos.store'), datosAltaDeFamiliar($this, $tomas, ['dni' => '', 'sin_dni' => true, 'motivo_sin_dni' => 'en_tramite']))
        ->assertInvalid(['sin_dni' => 'Esta persona ya tiene DNI cargado: no se puede marcar «sin DNI».']);

    $this->actingAs($this->admin)
        ->post(route('legajos.store'), datosAltaDeFamiliar($this, $tomas, [
            'nombre' => 'Otro', 'apellido' => 'Distinto', 'fecha_nacimiento' => '2010-01-01', 'telefono' => '',
        ]))
        ->assertSessionHasNoErrors();

    $tomas->refresh();
    expect($tomas->nombre)->toBe('Tomás')
        ->and($tomas->apellido)->toBe('Pérez')
        ->and($tomas->dni)->toBe('50111222')
        ->and($tomas->fecha_nacimiento->toDateString())->toBe('2016-05-05')
        ->and($tomas->telefono)->toBe('3364 000000')
        ->and($tomas->legajos()->count())->toBe(1);
});

test('a registered person without DNI can get it completed when opening the legajo', function () {
    registrarFamiliar($this, $this->legajo, ['apellido' => 'Pérez', 'nombre' => 'Mía'], 'hermano/a');
    $mia = Persona::where('nombre', 'Mía')->sole();

    $this->actingAs($this->admin)
        ->post(route('legajos.store'), datosAltaDeFamiliar($this, $mia, ['dni' => '51222333', 'fecha_nacimiento' => '2019-02-02']))
        ->assertSessionHasNoErrors();

    expect($mia->fresh()->dni)->toBe('51222333')
        ->and($mia->fresh()->fecha_nacimiento->toDateString())->toBe('2019-02-02');
});

test('opening a legajo is rejected if the person got one while the form was being filled', function () {
    registrarFamiliar($this, $this->legajo, ['apellido' => 'Pérez', 'nombre' => 'Tomás', 'dni' => '50111222', 'fecha_nacimiento' => '2016-05-05'], 'primo/a');
    $tomas = Persona::where('dni', '50111222')->sole();
    $admin = $this->admin;
    $otroLegajoCreado = false;

    // Otra alta gana la carrera: el legajo aparece después de validar, al empezar la transacción.
    Event::listen(TransactionBeginning::class, function () use (&$otroLegajoCreado, $tomas, $admin): void {
        if ($otroLegajoCreado || ! request()->routeIs('legajos.store')) {
            return;
        }

        $otroLegajoCreado = true;
        Legajo::create([
            'persona_id' => $tomas->id,
            'numero_legajo' => 'CARRERA-1',
            'fecha_apertura' => today(),
            'nivel_riesgo' => 'Bajo',
            'origen_derivacion' => 'Escuela',
            'estado' => 'Abierto',
            'creado_por' => $admin->id,
        ]);
    });

    $this->actingAs($this->admin)
        ->post(route('legajos.store'), datosAltaDeFamiliar($this, $tomas))
        ->assertInvalid(['persona_id' => 'Esta persona ya tiene un legajo.']);

    expect($otroLegajoCreado)->toBeTrue()
        ->and(Legajo::where('persona_id', $tomas->id)->where('numero_legajo', '!=', 'CARRERA-1')->exists())->toBeFalse();
});

test('the contact data and notes of a relative are preloaded only for roles that see the family network', function () {
    DB::table('roles')->insert(['id' => 2, 'nombre' => 'operador', 'descripcion' => 'Carga', 'creado_en' => now()]);
    registrarFamiliar($this, $this->legajo, ['apellido' => 'Pérez', 'nombre' => 'Tomás', 'dni' => '50111222', 'observaciones' => 'Dato sensible'], 'primo/a');
    $tomas = Persona::where('dni', '50111222')->sole();

    $this->actingAs($this->admin)
        ->get(route('legajos.create', ['persona' => $tomas->id]))
        ->assertInertia(fn (Assert $page) => $page->where('personaExistente.observaciones', 'Dato sensible'));

    $this->actingAs(User::factory()->create(['rol_id' => 2]))
        ->get(route('legajos.create', ['persona' => $tomas->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('personaExistente.id', $tomas->id)
            ->where('personaExistente.observaciones', '')
            ->where('personaExistente.red_familiar', []));
});

test('searching for matches does not use up the limit of other actions like changing the password', function () {
    foreach (range(1, 10) as $consulta) {
        $this->actingAs($this->admin)
            ->getJson(route('legajos.coincidencias', ['apellido' => 'Pérez', 'nombre' => "Nombre{$consulta}"]))
            ->assertOk();
    }

    $estado = $this->actingAs($this->admin)->put(route('user-password.update'), [])->status();

    expect($estado)->not->toBe(429);
})->skip(fn () => ! Route::has('user-password.update'), 'La ruta de cambio de contraseña no existe.');
