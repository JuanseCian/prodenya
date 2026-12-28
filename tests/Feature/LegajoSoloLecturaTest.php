<?php

use App\Console\Commands\ControlarPuntaje;
use App\Http\Middleware\EnsureLegajoAbierto;
use App\Models\Acta;
use App\Models\DerivacionCaso;
use App\Models\Legajo;
use App\Models\Persona;
use App\Models\PuntajeMovimiento;
use App\Models\Tarea;
use App\Models\User;
use App\Models\VinculoFamiliar;
use App\Notifications\DerivacionCasoNotification;
use Database\Seeders\RolesSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
    $this->seed(RolesSeeder::class);
    $this->admin = usuarioDeRol('admin');
});

function usuarioDeRol(string $rol, array $datos = []): User
{
    return User::factory()->create([
        'rol_id' => DB::table('roles')->where('nombre', $rol)->value('id'),
        ...$datos,
    ]);
}

function legajoDePrueba(User $creador, array $datos = []): Legajo
{
    $provincia = DB::table('provincias')->where('nombre', 'Buenos Aires')->value('id')
        ?? DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $localidad = DB::table('localidades')->where('nombre', 'San Nicolás')->value('id')
        ?? DB::table('localidades')->insertGetId(['nombre' => 'San Nicolás', 'provincia_id' => $provincia, 'codigo_postal' => 2900]);
    $persona = Persona::create([
        'nombre' => 'Sol',
        'apellido' => 'Ficticia',
        'dni' => (string) random_int(40000000, 49999999),
        'fecha_nacimiento' => '2014-01-01',
        'genero' => 'F',
        'localidad_id' => $localidad,
        'activo' => true,
    ]);

    return Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'SOL-'.uniqid(),
        'fecha_apertura' => today(),
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Escuela',
        'estado' => Legajo::ESTADO_ABIERTO,
        'creado_por' => $creador->id,
        ...$datos,
    ]);
}

function legajoCerrado(User $creador): Legajo
{
    return legajoDePrueba($creador, [
        'estado' => Legajo::ESTADO_CERRADO,
        'fecha_cierre' => today()->subDay(),
        'motivo_cierre' => 'Cumplió los objetivos.',
        'cerrado_por' => $creador->id,
    ]);
}

test('a closed legajo rejects every write route', function (string $metodo, string $ruta, array $extra) {
    $legajo = legajoCerrado($this->admin);

    $respuesta = $this->actingAs($this->admin)
        ->from(route('legajos.show', $legajo))
        ->{$metodo}(route($ruta, ['legajo' => $legajo, ...$extra]), []);

    $respuesta->assertRedirect(route('legajos.show', $legajo))
        ->assertSessionHasErrors(['general' => EnsureLegajoAbierto::MENSAJE]);
})->with([
    'editar' => ['get', 'legajos.edit', []],
    'actualizar' => ['put', 'legajos.update', []],
    'cambiar problemática' => ['post', 'legajos.problematica.cambiar', []],
    'vincular Entramados' => ['post', 'legajos.entramados.vincular', []],
    'problemática de Entramados' => ['post', 'legajos.entramados.problematica', []],
    'CUD' => ['post', 'legajos.cud.store', []],
    'cobertura' => ['post', 'legajos.cobertura.store', []],
    'archivo AUH' => ['post', 'legajos.auh.archivos.store', []],
    'planilla AUH' => ['post', 'legajos.auh.planillas.generar', ['tipo' => 'nota_elevacion']],
    'firmar planilla AUH' => ['post', 'legajos.auh.planillas.firmar', ['tipo' => 'nota_elevacion']],
    'formulario de intervención' => ['get', 'legajos.intervenciones.create', []],
    'intervención' => ['post', 'legajos.intervenciones.store', []],
    'medida de abrigo' => ['post', 'legajos.medidas-abrigo.store', []],
    'familiar' => ['post', 'legajos.vinculos.store', []],
    'derivación' => ['post', 'legajos.derivaciones.store', []],
]);

test('an open legajo passes the read-only check', function () {
    $legajo = legajoDePrueba($this->admin);

    $this->actingAs($this->admin)
        ->post(route('legajos.vinculos.store', $legajo), [])
        ->assertSessionHasErrors('tipo_vinculo')
        ->assertSessionDoesntHaveErrors('general');
});

test('a closed legajo can still be viewed and its family links listed, without write permissions', function () {
    $legajo = legajoCerrado($this->admin);

    $this->actingAs($this->admin)
        ->get(route('legajos.show', $legajo))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('estaAbierto', false)
            ->where('pendientesAlCerrar', null)
            ->where('puedeCambiarEstado', true)
            ->where('puedeGestionarIntervenciones', false)
            ->where('puedeIniciarDerivaciones', false)
            ->where('puedeEditarLegajo', false)
            ->where('puedeGestionarAuh', false)
            ->where('puedeGestionarCud', false)
            ->where('puedeGestionarCoberturaSalud', false)
            ->where('puedeGestionarVinculos', false)
            ->where('puedeVerVinculos', true));
});

test('an acta cannot be linked to a closed legajo', function () {
    $legajo = legajoCerrado($this->admin);
    $acta = Acta::factory()->create(['creado_por' => $this->admin->id]);

    $this->actingAs($this->admin)
        ->patch(route('actas.vincular', $acta), ['legajo_id' => $legajo->id])
        ->assertSessionHasErrors('legajo_id');

    expect($acta->fresh()->estaVinculadaA($legajo->id))->toBeFalse();
});

test('a professional cannot reopen a legajo', function () {
    $profesional = usuarioDeRol('profesional');
    $legajo = legajoCerrado($this->admin);

    $this->actingAs($profesional)
        ->patch(route('legajos.reabrir', $legajo))
        ->assertForbidden();

    expect($legajo->fresh()->estado)->toBe(Legajo::ESTADO_CERRADO);
});

test('closing an already closed legajo keeps the original closure data', function () {
    $otro = usuarioDeRol('coordinador');
    $legajo = legajoCerrado($this->admin);
    $fecha = $legajo->fecha_cierre->toDateString();

    $this->actingAs($otro)
        ->patch(route('legajos.cerrar', $legajo), ['motivo_cierre' => 'Otro motivo.'])
        ->assertSessionHasErrors(['general' => 'El legajo ya está cerrado.']);

    $legajo->refresh();
    expect($legajo->cerrado_por)->toBe($this->admin->id)
        ->and($legajo->fecha_cierre->toDateString())->toBe($fecha)
        ->and($legajo->motivo_cierre)->toBe('Cumplió los objetivos.');
});

test('reopening an open legajo is rejected', function () {
    $legajo = legajoDePrueba($this->admin);

    $this->actingAs($this->admin)
        ->patch(route('legajos.reabrir', $legajo))
        ->assertSessionHasErrors(['general' => 'El legajo ya está abierto.']);
});

test('family links require the family section', function () {
    $profesional = usuarioDeRol('profesional', ['secciones_legajo_visibles' => ['persona', 'intervenciones']]);
    $legajo = legajoDePrueba($this->admin);
    $otro = legajoDePrueba($this->admin);
    $this->actingAs($this->admin)
        ->post(route('legajos.vinculos.store', $legajo), [
            'persona_relacionada_id' => $otro->persona_id,
            'tipo_vinculo' => 'hermano/a',
        ])
        ->assertRedirect();
    $vinculo = VinculoFamiliar::query()->sole();

    $this->actingAs($profesional)
        ->post(route('legajos.vinculos.store', $legajo), [
            'persona_relacionada_id' => $otro->persona_id,
            'tipo_vinculo' => 'primo/a',
        ])
        ->assertForbidden();

    $this->actingAs($profesional)
        ->delete(route('legajos.vinculos.destroy', [$legajo, $vinculo]))
        ->assertForbidden();

    $this->actingAs($profesional)
        ->patch(route('legajos.vinculos.familiar', [$legajo, $vinculo]), [])
        ->assertForbidden();

    expect($vinculo->fresh()->desvinculado_en)->toBeNull();
});

test('starting a derivation requires the derivations section', function () {
    $coordinador = usuarioDeRol('coordinador', ['secciones_legajo_visibles' => ['persona', 'seguimiento']]);
    $destinatario = usuarioDeRol('profesional');
    $legajo = legajoDePrueba($this->admin);

    $this->actingAs($coordinador)
        ->post(route('legajos.derivaciones.store', $legajo), [
            'destinatario_id' => $destinatario->id,
            'motivo' => 'Seguimiento',
            'modo' => DerivacionCaso::MODO_ADICIONAL,
        ])
        ->assertForbidden();

    expect(DerivacionCaso::query()->count())->toBe(0);
});

test('the close dialog receives what is still pending', function () {
    $profesional = usuarioDeRol('profesional');
    $legajo = legajoDePrueba($this->admin);
    DerivacionCaso::create([
        'legajo_id' => $legajo->id,
        'solicitado_por' => $this->admin->id,
        'destinatario_id' => $profesional->id,
        'modo' => DerivacionCaso::MODO_ADICIONAL,
        'estado' => DerivacionCaso::ESTADO_PENDIENTE,
        'motivo' => 'Seguimiento',
    ]);
    Tarea::create([
        'titulo' => 'Visita', 'tipo' => 'seguimiento', 'prioridad' => 'normal', 'estado' => 'pendiente',
        'legajo_id' => $legajo->id, 'asignado_a' => $profesional->id, 'creado_por' => $this->admin->id,
    ]);

    $this->actingAs($this->admin)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->where('estaAbierto', true)
            ->where('pendientesAlCerrar.derivaciones', 1)
            ->where('pendientesAlCerrar.tareas', 1)
            ->where('pendientesAlCerrar.medida_vigente_hasta', null));
});

test('closing a legajo cancels its pending derivations and they no longer lose points', function () {
    config(['puntaje.reglas_desde' => today()->subMonth()->toDateString()]);
    $profesional = usuarioDeRol('profesional');
    $legajo = legajoDePrueba($this->admin);
    $derivacion = DerivacionCaso::create([
        'legajo_id' => $legajo->id,
        'solicitado_por' => $this->admin->id,
        'destinatario_id' => $profesional->id,
        'modo' => DerivacionCaso::MODO_ADICIONAL,
        'estado' => DerivacionCaso::ESTADO_PENDIENTE,
        'motivo' => 'Seguimiento',
    ]);
    $tarea = Tarea::create([
        'titulo' => 'Visita', 'tipo' => 'seguimiento', 'prioridad' => 'normal', 'estado' => 'pendiente',
        'legajo_id' => $legajo->id, 'asignado_a' => $profesional->id, 'creado_por' => $this->admin->id,
    ]);

    $this->actingAs($this->admin)
        ->patch(route('legajos.cerrar', $legajo), ['motivo_cierre' => 'Cumplió los objetivos.'])
        ->assertSessionHas('status', "Legajo {$legajo->numero_legajo} cerrado. Se canceló 1 derivación pendiente.");

    expect($legajo->fresh()->estado)->toBe(Legajo::ESTADO_CERRADO)
        ->and($derivacion->fresh()->estado)->toBe(DerivacionCaso::ESTADO_CANCELADA)
        ->and($tarea->fresh()->completada_en)->toBeNull();

    Notification::assertSentTo(
        $profesional,
        DerivacionCasoNotification::class,
        fn (DerivacionCasoNotification $notificacion) => str_contains($notificacion->toArray($profesional)['mensaje'] ?? '', 'porque se cerró el legajo'),
    );

    $this->travel(10)->days();
    $this->artisan(ControlarPuntaje::class)->assertSuccessful();

    expect(PuntajeMovimiento::query()->where('evento', 'derivacion.sin_responder')->count())->toBe(0);
});
