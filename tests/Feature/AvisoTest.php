<?php

use App\Models\AgendaEvento;
use App\Models\Aviso;
use App\Models\User;
use App\Notifications\AvisoPublicadoNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
        ['id' => 4, 'nombre' => 'coordinador', 'descripcion' => 'Supervisión', 'creado_en' => now()],
        ['id' => 5, 'nombre' => 'profesional', 'descripcion' => 'Intervenciones', 'creado_en' => now()],
    ]);
});

test('an admin can publish an aviso and it notifies every other active user', function () {
    Notification::fake();

    $admin = User::factory()->create(['rol_id' => 1]);
    $otro = User::factory()->create(['rol_id' => 5]);

    $this->actingAs($admin)
        ->post(route('admin.avisos.store'), [
            'titulo' => 'Corte de sistema programado',
            'mensaje' => 'El sistema estará en mantenimiento el viernes de 20 a 22hs.',
            'fecha_agenda' => '2026-12-11T20:00',
        ])
        ->assertRedirect(route('admin.avisos.index'));

    $aviso = Aviso::firstOrFail();
    expect($aviso->titulo)->toBe('Corte de sistema programado');
    expect($aviso->creado_por)->toBe($admin->id);
    expect($aviso->activo)->toBeTrue();

    Notification::assertSentTo($otro, AvisoPublicadoNotification::class, fn ($notification) => $notification->aviso->is($aviso));
    Notification::assertNotSentTo($admin, AvisoPublicadoNotification::class);
});

test('a coordinator can publish an aviso', function () {
    Notification::fake();

    $coordinador = User::factory()->create(['rol_id' => 4]);

    $this->actingAs($coordinador)
        ->post(route('admin.avisos.store'), [
            'titulo' => 'Recordatorio de agenda',
            'mensaje' => 'Revisen la agenda semanal antes del viernes.',
            'url' => 'https://prodenya.test/agenda',
            'fecha_agenda' => '2026-12-12T09:00',
        ])
        ->assertRedirect(route('admin.avisos.index'));

    expect(Aviso::firstOrFail()->url)->toBe('https://prodenya.test/agenda');
});

test('a user without admin or coordinator role cannot manage avisos', function () {
    $profesional = User::factory()->create(['rol_id' => 5]);

    $this->actingAs($profesional)
        ->get(route('admin.avisos.index'))
        ->assertForbidden();

    $this->actingAs($profesional)
        ->post(route('admin.avisos.store'), [
            'titulo' => 'No debería publicarse',
            'mensaje' => 'Contenido de prueba.',
        ])
        ->assertForbidden();

    expect(Aviso::count())->toBe(0);
});

test('publishing an aviso requires a title, message and agenda date', function () {
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->post(route('admin.avisos.store'), [])
        ->assertSessionHasErrors(['titulo', 'mensaje', 'fecha_agenda']);

    expect(Aviso::count())->toBe(0);
});

test('an admin can deactivate and reactivate an aviso without sending new notifications', function () {
    Notification::fake();

    $admin = User::factory()->create(['rol_id' => 1]);
    $aviso = Aviso::factory()->create(['creado_por' => $admin->id]);
    $aviso->sincronizarAgenda();

    $this->actingAs($admin)
        ->post(route('admin.avisos.desactivar', $aviso))
        ->assertRedirect();

    expect($aviso->fresh()->activo)->toBeFalse()
        ->and(AgendaEvento::where('aviso_id', $aviso->id)->exists())->toBeFalse();

    $this->actingAs($admin)
        ->post(route('admin.avisos.reactivar', $aviso))
        ->assertRedirect();

    expect($aviso->fresh()->activo)->toBeTrue()
        ->and(AgendaEvento::where('aviso_id', $aviso->id)->exists())->toBeTrue();
    Notification::assertNothingSent();
});

test('a published aviso appears in the agenda of every user on its date', function () {
    Notification::fake();

    $admin = User::factory()->create(['rol_id' => 1]);
    $profesional = User::factory()->create(['rol_id' => 5]);

    $this->actingAs($admin)
        ->post(route('admin.avisos.store'), [
            'titulo' => 'Reunión general',
            'mensaje' => 'Reunión de todo el equipo en el salón municipal.',
            'fecha_agenda' => '2026-12-11T10:00',
        ])
        ->assertRedirect(route('admin.avisos.index'));

    $evento = AgendaEvento::sole();
    expect($evento->tipo)->toBe('aviso')
        ->and($evento->visibilidad)->toBe('general')
        ->and($evento->fecha_inicio->format('Y-m-d H:i'))->toBe('2026-12-11 10:00');

    $this->actingAs($profesional)
        ->get(route('agenda.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('eventos.0.titulo', 'Reunión general')
            ->where('eventos.0.es_aviso', true)
            ->where('eventos.0.notas', 'Reunión de todo el equipo en el salón municipal.')
            ->where('eventos.0.puede_editar', false));
});

test('editing an aviso moves it in the agenda, and the agenda cannot change it', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $aviso = Aviso::factory()->create(['creado_por' => $admin->id]);
    $aviso->sincronizarAgenda();

    $this->actingAs($admin)
        ->put(route('admin.avisos.update', $aviso), [
            'titulo' => 'Reunión reprogramada',
            'mensaje' => 'Pasa al lunes.',
            'fecha_agenda' => '2026-12-14T09:30',
        ])
        ->assertRedirect(route('admin.avisos.index'));

    $evento = AgendaEvento::sole();
    expect($evento->titulo)->toBe('Reunión reprogramada')
        ->and($evento->fecha_inicio->format('Y-m-d H:i'))->toBe('2026-12-14 09:30');

    $this->actingAs($admin)
        ->delete(route('agenda.destroy', $evento))
        ->assertForbidden();

    expect($evento->fresh())->not->toBeNull();
});
