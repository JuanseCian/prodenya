<?php

use App\Models\Acta;
use App\Models\AuditoriaEvento;
use App\Models\Legajo;
use App\Models\Persona;
use App\Models\PuntajeMovimiento;
use App\Models\Tarea;
use App\Models\User;
use App\Services\ActaService;
use App\Services\PuntajeService;
use App\Support\ValidacionActa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
        ['id' => 5, 'nombre' => 'profesional', 'descripcion' => 'Intervenciones', 'creado_en' => now()],
        ['id' => 7, 'nombre' => 'administrativo', 'descripcion' => 'Carga administrativa', 'creado_en' => now()],
    ]);
    Storage::fake('local');

    $this->profesional = User::factory()->create(['rol_id' => 5, 'name' => 'Paula Díaz']);
    $this->administrativo = User::factory()->create(['rol_id' => 7, 'name' => 'Ana Ruiz']);
});

function legajoDePuntaje(User $usuario, string $dni): Legajo
{
    $provincia = DB::table('provincias')->where('nombre', 'Buenos Aires')->value('id')
        ?? DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $localidad = DB::table('localidades')->where('nombre', 'San Nicolás')->value('id')
        ?? DB::table('localidades')->insertGetId(['nombre' => 'San Nicolás', 'provincia_id' => $provincia, 'codigo_postal' => 2900]);
    $persona = Persona::create([
        'nombre' => 'Luz',
        'apellido' => 'Pérez',
        'dni' => $dni,
        'fecha_nacimiento' => '2014-01-01',
        'genero' => 'F',
        'localidad_id' => $localidad,
        'activo' => true,
    ]);

    return Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'PTS-'.$dni,
        'fecha_apertura' => today(),
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Escuela',
        'estado' => 'Abierto',
        'creado_por' => $usuario->id,
    ]);
}

function firmaDePuntaje(): string
{
    $imagen = imagecreatetruecolor(320, 80);
    imagefill($imagen, 0, 0, imagecolorallocate($imagen, 255, 255, 255));
    imageline($imagen, 10, 60, 300, 20, imagecolorallocate($imagen, 44, 74, 94));
    ob_start();
    imagepng($imagen);

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

/**
 * @return array<int, int>
 */
function puntosPorUsuario(): array
{
    return PuntajeMovimiento::query()
        ->selectRaw('usuario_id, SUM(puntos) as total')
        ->groupBy('usuario_id')
        ->pluck('total', 'usuario_id')
        ->map(fn ($total) => (int) $total)
        ->all();
}

test('an acta copied to other legajos of the family scores only once', function () {
    $principal = legajoDePuntaje($this->profesional, '45111222');
    $hermano = legajoDePuntaje($this->profesional, '45111333');
    $hermana = legajoDePuntaje($this->profesional, '45111444');

    $this->actingAs($this->profesional)
        ->post(route('actas.store', 'telefonica'), [
            'profesional_id' => $this->profesional->id,
            'legajo_id' => $principal->id,
            'legajos_adicionales' => [$hermano->id, $hermana->id],
            'relato' => 'Llamado de seguimiento.',
        ])
        ->assertSessionHasNoErrors();

    expect(Acta::count())->toBe(3)
        // Registrada (2) + vinculada a un legajo (2), sin firmas: una sola vez para las tres copias.
        ->and(puntosPorUsuario())->toBe([$this->profesional->id => 4]);
});

test('acta points go to the professional responsible, not to who loaded it', function () {
    $legajo = legajoDePuntaje($this->administrativo, '45111222');

    $this->actingAs($this->administrativo)
        ->post(route('actas.store', 'telefonica'), [
            'profesional_id' => $this->profesional->id,
            'legajo_id' => $legajo->id,
            'relato' => 'Llamado de seguimiento.',
            'firmas' => ['equipo' => ['nombre' => 'Paula Díaz', 'dibujo' => firmaDePuntaje()]],
        ])
        ->assertSessionHasNoErrors();

    expect(puntosPorUsuario())->toBe([$this->profesional->id => 6]);
});

test('signing an acta after saving it awards the signature points once', function () {
    $this->actingAs($this->profesional)
        ->post(route('actas.store', 'telefonica'), [
            'profesional_id' => $this->profesional->id,
            'relato' => 'Llamado de seguimiento.',
        ])
        ->assertSessionHasNoErrors();

    $acta = Acta::sole();
    expect($acta->firmado)->toBeFalse()
        ->and(puntosPorUsuario())->toBe([$this->profesional->id => 2]);

    $firmas = ValidacionActa::firmas('telefonica', ['firmas' => ['equipo' => ['nombre' => 'Paula Díaz', 'dibujo' => firmaDePuntaje()]]]);
    $actas = app(ActaService::class);
    $actas->actualizar($acta, $acta->datos, $firmas, $this->profesional);
    $actas->actualizar($acta->refresh(), $acta->datos, $firmas, $this->profesional);

    expect($acta->refresh()->firmado)->toBeTrue()
        ->and(PuntajeMovimiento::query()->where('evento', 'acta.firmada')->count())->toBe(1)
        ->and(puntosPorUsuario())->toBe([$this->profesional->id => 4]);
});

test('a task completed again after being reopened scores again, and never twice at once', function () {
    $tarea = Tarea::create([
        'titulo' => 'Revisar derivación',
        'tipo' => 'derivacion',
        'prioridad' => 'normal',
        'estado' => 'pendiente',
        'asignado_a' => $this->profesional->id,
        'creado_por' => $this->profesional->id,
    ]);
    $cambiar = fn (string $estado) => $this->actingAs($this->profesional)
        ->patch(route('tareas.update', $tarea), ['estado' => $estado])
        ->assertRedirect();

    $cambiar('completada');
    $cambiar('pendiente');
    $cambiar('completada');
    expect(puntosPorUsuario())->toBe([$this->profesional->id => 3]);

    $cambiar('completada');
    expect(puntosPorUsuario())->toBe([$this->profesional->id => 3]);

    $cambiar('en_progreso');
    expect(puntosPorUsuario())->toBe([$this->profesional->id => 0]);

    $cambiar('cancelada');
    expect(puntosPorUsuario())->toBe([$this->profesional->id => 0]);
});

/**
 * Historial con los errores anteriores a la corrección.
 *
 * @return array{tarea: Tarea, pendiente: Tarea, antigua: Tarea}
 */
function historialConErrores(User $profesional, User $administrativo): array
{
    $principal = legajoDePuntaje($administrativo, '45111222');
    $hermano = legajoDePuntaje($administrativo, '45111333');

    test()->actingAs($administrativo)
        ->post(route('actas.store', 'telefonica'), [
            'profesional_id' => $profesional->id,
            'legajo_id' => $principal->id,
            'legajos_adicionales' => [$hermano->id],
            'relato' => 'Llamado.',
        ])
        ->assertSessionHasNoErrors();

    // Antes: el acta sumaba para quien la cargaba y cada copia sumaba otra vez.
    PuntajeMovimiento::query()->update(['usuario_id' => $administrativo->id]);
    $copia = Acta::query()->latest('id')->first();
    foreach (['registrada', 'vinculada'] as $paso) {
        PuntajeMovimiento::create([
            'usuario_id' => $administrativo->id, 'puntos' => 2, 'evento' => "acta.{$paso}", 'clave' => "acta:{$copia->id}:{$paso}",
            'descripcion' => 'Histórico.', 'origen_type' => $copia->getMorphClass(), 'origen_id' => $copia->id,
        ]);
    }

    // Antes: firmar un acta después de guardarla no sumaba.
    Acta::query()->oldest('id')->first()->forceFill(['firmado' => true])->save();

    // Antes: completar, reabrir y completar dejaba la tarea en 0.
    $tarea = Tarea::create(['titulo' => 'Visita', 'tipo' => 'seguimiento', 'prioridad' => 'urgente', 'estado' => 'completada', 'asignado_a' => $profesional->id, 'creado_por' => $profesional->id, 'completada_en' => now()->subDay()]);
    foreach ([['completada', 5], ['reabierta', -5]] as [$paso, $puntos]) {
        PuntajeMovimiento::create([
            'usuario_id' => $profesional->id, 'puntos' => $puntos, 'evento' => "tarea.{$paso}", 'clave' => "tarea:{$tarea->id}:{$paso}",
            'descripcion' => 'Histórico.', 'origen_type' => $tarea->getMorphClass(), 'origen_id' => $tarea->id,
        ]);
    }

    // Una tarea reabierta que conservaba sus puntos.
    $pendiente = Tarea::create(['titulo' => 'Informe', 'tipo' => 'seguimiento', 'prioridad' => 'normal', 'estado' => 'pendiente', 'asignado_a' => $profesional->id, 'creado_por' => $profesional->id]);
    PuntajeMovimiento::create([
        'usuario_id' => $profesional->id, 'puntos' => 3, 'evento' => 'tarea.completada', 'clave' => "tarea:{$pendiente->id}:completada",
        'descripcion' => 'Histórico.', 'origen_type' => $pendiente->getMorphClass(), 'origen_id' => $pendiente->id,
    ]);

    // Completada antes de que existiera el ranking: no se premia ahora.
    $antigua = Tarea::create(['titulo' => 'Antigua', 'tipo' => 'seguimiento', 'prioridad' => 'normal', 'estado' => 'completada', 'asignado_a' => $profesional->id, 'creado_por' => $profesional->id, 'completada_en' => now()->subYear()]);

    return ['tarea' => $tarea, 'pendiente' => $pendiente, 'antigua' => $antigua];
}

test('the recalculation only previews the changes unless asked to apply them', function () {
    historialConErrores($this->profesional, $this->administrativo);
    $antes = puntosPorUsuario();

    $this->artisan('puntaje:recalcular')
        ->expectsOutputToContain('Simulación: no se guardó nada')
        ->assertSuccessful();

    expect(puntosPorUsuario())->toBe($antes)
        ->and(AuditoriaEvento::query()->where('evento', 'puntaje.recalculado')->exists())->toBeFalse();
});

test('the recalculation fixes the history and running it again changes nothing', function () {
    $tareas = historialConErrores($this->profesional, $this->administrativo);

    expect(puntosPorUsuario())->toBe([$this->profesional->id => 3, $this->administrativo->id => 8]);

    $this->artisan('puntaje:recalcular', ['--aplicar' => true])
        ->expectsOutputToContain('Puntaje recalculado y guardado.')
        ->assertSuccessful();

    // Acta: registrada 2 + vinculada 2 + firmada después 2, solo la original. Tarea urgente recompletada: 5. Tarea reabierta: 0.
    expect(puntosPorUsuario())->toBe([$this->profesional->id => 11])
        ->and(app(PuntajeService::class)->saldoDe($tareas['tarea']))->toBe(5)
        ->and(app(PuntajeService::class)->saldoDe($tareas['pendiente']))->toBe(0)
        ->and(app(PuntajeService::class)->saldoDe($tareas['antigua']))->toBe(0)
        ->and(AuditoriaEvento::query()->where('evento', 'puntaje.recalculado')->count())->toBe(1);

    $movimientos = PuntajeMovimiento::count();

    $this->artisan('puntaje:recalcular', ['--aplicar' => true])
        ->expectsOutputToContain('Ningún usuario cambia de puntaje.')
        ->assertSuccessful();

    expect(PuntajeMovimiento::count())->toBe($movimientos)
        ->and(puntosPorUsuario())->toBe([$this->profesional->id => 11]);
});
