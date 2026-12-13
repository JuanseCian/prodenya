<?php

use App\Models\User;
use App\Notifications\MensajePrivadoNotification;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
    ]);
});

function crearNotificacionPara(User $usuario): DatabaseNotification
{
    return DatabaseNotification::create([
        'id' => (string) Str::uuid(),
        'type' => 'derivacion_caso',
        'notifiable_type' => User::class,
        'notifiable_id' => $usuario->id,
        'data' => [
            'titulo' => 'Nueva derivación',
            'mensaje' => 'Recibiste una derivación.',
            'url' => '/legajos/1',
        ],
    ]);
}

test('a user can mark their own notification as read', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    $notificacion = crearNotificacionPara($usuario);

    $this->actingAs($usuario)
        ->patch(route('notificaciones.leer', $notificacion))
        ->assertRedirect();

    expect($notificacion->fresh()->read_at)->not->toBeNull();
});

test('a user can retrieve their notification inbox', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    $notificacion = crearNotificacionPara($usuario);

    $this->actingAs($usuario)
        ->getJson(route('notificaciones.index'))
        ->assertOk()
        ->assertJsonPath('notificaciones.0.id', $notificacion->id)
        ->assertJsonPath('notificacionesNoLeidas', 1);
});

test('a user cannot mark another users notification as read', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    $otroUsuario = User::factory()->create(['rol_id' => 1]);
    $notificacion = crearNotificacionPara($otroUsuario);

    $this->actingAs($usuario)
        ->patch(route('notificaciones.leer', $notificacion))
        ->assertForbidden();

    expect($notificacion->fresh()->read_at)->toBeNull();
});

test('the notices inbox leaves private messages to their own counter', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    $aviso = crearNotificacionPara($usuario);
    $usuario->notify(new MensajePrivadoNotification(1, 'Ana', 'Hola'));

    expect($usuario->avisosSinLeer())->toBe(1);

    $this->actingAs($usuario)
        ->getJson(route('notificaciones.index'))
        ->assertOk()
        ->assertJsonCount(1, 'notificaciones')
        ->assertJsonPath('notificaciones.0.id', $aviso->id)
        ->assertJsonPath('notificacionesNoLeidas', 1);

    $this->actingAs($usuario)
        ->patchJson(route('notificaciones.leer-todas'))
        ->assertOk();

    expect($usuario->avisosSinLeer())->toBe(0)
        ->and($usuario->unreadNotifications()->count())->toBe(1);
});

test('pending notifications group unread messages by conversation and list the rest one by one, newest first', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    $otroUsuario = User::factory()->create(['rol_id' => 1]);

    $usuario->notify(new MensajePrivadoNotification(5, 'Ana', 'Hola'));
    $this->travel(1)->minutes();
    $usuario->notify(new MensajePrivadoNotification(5, 'Ana', '¿Estás?'));
    $this->travel(1)->minutes();
    $aviso = crearNotificacionPara($usuario);
    $leida = crearNotificacionPara($usuario);
    $leida->markAsRead();
    crearNotificacionPara($otroUsuario);

    $this->actingAs($usuario)
        ->getJson(route('notificaciones.pendientes'))
        ->assertOk()
        ->assertJsonCount(2)
        ->assertJsonPath('0.id', $aviso->id)
        ->assertJsonPath('0.ids', [$aviso->id])
        ->assertJsonPath('0.titulo', 'Nueva derivación')
        ->assertJsonPath('0.url', '/legajos/1')
        ->assertJsonPath('1.evento', 'mensaje_privado')
        ->assertJsonCount(2, '1.ids')
        ->assertJsonPath('1.titulo', '2 mensajes nuevos de Ana')
        ->assertJsonPath('1.mensaje', '¿Estás?')
        ->assertJsonPath('1.url', route('comunicacion.show', 5));
});

test('guests cannot read pending notifications', function () {
    $this->get(route('notificaciones.pendientes'))
        ->assertRedirect(route('login'));
});
