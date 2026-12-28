<?php

use App\Exceptions\CorreoInstitucionalException;
use App\Exceptions\SincronizacionEnCursoException;
use App\Mail\MailboxMessage;
use App\Models\MailMessage;
use App\Models\User;
use App\Services\GoogleGmailService;
use App\Services\HostingerMailboxService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
    ]);

    config([
        'services.hostinger_mailbox.enabled' => true,
        'services.hostinger_mailbox.address' => 'institucional@example.test',
        'services.google_gmail.enabled' => true,
        'services.google_gmail.address' => 'cuenta.gmail@example.test',
    ]);

    $this->admin = User::factory()->create(['rol_id' => 1]);
});

function correoDeCuenta(string $proveedor, string $asunto, array $atributos = []): MailMessage
{
    return MailMessage::create([
        'provider' => $proveedor,
        'direction' => 'incoming',
        'folder' => 'inbox',
        'from_email' => 'remitente@example.test',
        'subject' => $asunto,
        'body_text' => 'Contenido ficticio.',
        'is_read' => false,
        ...$atributos,
    ]);
}

test('the mailbox opens the institutional account first and lists only its mail', function () {
    $institucional = correoDeCuenta('hostinger', 'Oficio institucional');
    correoDeCuenta('google', 'Correo de Gmail');
    correoDeCuenta('google', 'Otro de Gmail');

    $this->actingAs($this->admin)
        ->get(route('mailbox.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('cuentaActual', 'institucional')
            ->where('filtros.cuenta', 'institucional')
            ->has('mensajes.data', 1)
            ->where('mensajes.data.0.id', $institucional->id)
            ->where('carpetas.inbox', 1)
            ->where('noLeidos', 1)
            ->has('cuentas', 2)
            ->where('cuentas.0.clave', 'institucional')
            ->where('cuentas.0.direccion', 'institucional@example.test')
            ->where('cuentas.0.principal', true)
            ->where('cuentas.0.no_leidos', 1)
            ->where('cuentas.1.clave', 'gmail')
            ->where('cuentas.1.direccion', 'cuenta.gmail@example.test')
            ->where('cuentas.1.no_leidos', 2));
});

test('choosing the Gmail account lists only Gmail mail', function () {
    correoDeCuenta('hostinger', 'Oficio institucional');
    $gmail = correoDeCuenta('google', 'Correo de Gmail');

    $this->actingAs($this->admin)
        ->get(route('mailbox.index', ['cuenta' => 'gmail']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('cuentaActual', 'gmail')
            ->has('mensajes.data', 1)
            ->where('mensajes.data.0.id', $gmail->id)
            ->where('carpetas.inbox', 1));
});

test('an unknown or disabled account falls back to the main one', function () {
    config(['services.google_gmail.enabled' => false]);
    correoDeCuenta('google', 'Correo de Gmail');
    $institucional = correoDeCuenta('hostinger', 'Oficio institucional');

    $this->actingAs($this->admin)
        ->get(route('mailbox.index', ['cuenta' => 'gmail']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('cuentaActual', 'institucional')
            ->has('cuentas', 1)
            ->has('mensajes.data', 1)
            ->where('mensajes.data.0.id', $institucional->id));
});

test('a new email goes out from the selected account', function () {
    Mail::fake();
    $gmail = $this->mock(GoogleGmailService::class);
    $gmail->shouldReceive('isEnabled')->andReturnTrue();
    $gmail->shouldReceive('connectedEmail')->andReturnNull();
    $gmail->shouldReceive('send')->once();

    $datos = [
        'to_email' => 'destino@example.test',
        'subject' => 'Asunto ficticio',
        'body' => 'Contenido ficticio.',
    ];

    $this->actingAs($this->admin)
        ->post(route('mailbox.send'), [...$datos, 'cuenta' => 'institucional'])
        ->assertSessionHasNoErrors();

    Mail::assertQueued(MailboxMessage::class, 1);
    expect(MailMessage::query()->where('provider', 'hostinger')->where('direction', 'outgoing')->count())->toBe(1);

    $this->actingAs($this->admin)
        ->post(route('mailbox.send'), [...$datos, 'cuenta' => 'gmail'])
        ->assertSessionHasNoErrors();

    Mail::assertQueued(MailboxMessage::class, 1);
});

test('a reply goes out from the account that received the email', function () {
    Mail::fake();
    $gmail = $this->mock(GoogleGmailService::class);
    $gmail->shouldReceive('isEnabled')->andReturnTrue();
    $gmail->shouldReceive('connectedEmail')->andReturnNull();
    $gmail->shouldReceive('send')->once();

    $respuesta = ['subject' => 'Re: Oficio', 'body' => 'Respuesta ficticia.'];

    $this->actingAs($this->admin)
        ->post(route('mailbox.reply', correoDeCuenta('hostinger', 'Oficio')), $respuesta)
        ->assertSessionHasNoErrors();

    Mail::assertQueued(MailboxMessage::class, 1);

    $this->actingAs($this->admin)
        ->post(route('mailbox.reply', correoDeCuenta('google', 'Consulta')), $respuesta)
        ->assertSessionHasNoErrors();

    Mail::assertQueued(MailboxMessage::class, 1);
});

test('sync only brings mail for the selected account', function () {
    $imap = $this->mock(HostingerMailboxService::class);
    $imap->shouldReceive('sync')->once()->andReturn(2);

    $this->actingAs($this->admin)
        ->post(route('mailbox.sync'), ['cuenta' => 'institucional'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->admin)
        ->post(route('mailbox.sync'), ['cuenta' => 'gmail'])
        ->assertSessionHasErrors(['mailbox' => 'Vinculá la cuenta de Gmail antes de sincronizar.']);
});

test('the same email can be stored once per account', function () {
    correoDeCuenta('hostinger', 'Copia', ['message_id' => '<mismo@example.test>']);
    correoDeCuenta('google', 'Copia', ['message_id' => '<mismo@example.test>']);

    expect(MailMessage::query()->where('message_id', '<mismo@example.test>')->count())->toBe(2);
    expect(fn () => correoDeCuenta('google', 'Copia', ['message_id' => '<mismo@example.test>']))
        ->toThrow(QueryException::class);
});

test('the mailbox tells apart rejected credentials from an unreachable server', function (string $errorDelServidor, string $mensaje) {
    $imap = $this->mock(HostingerMailboxService::class);
    $imap->shouldReceive('sync')->once()->andThrow(
        CorreoInstitucionalException::desdeConexion(new Exception($errorDelServidor), 'correo.example.test'),
    );

    $this->actingAs($this->admin)
        ->post(route('mailbox.sync'), ['cuenta' => 'institucional'])
        ->assertSessionHasErrors(['mailbox' => $mensaje]);
})->with([
    'credenciales rechazadas' => [
        'NO [AUTHENTICATIONFAILED] Authentication failed.',
        'El servidor de correo rechazó el usuario o la contraseña de la casilla institucional.',
    ],
    'servidor inalcanzable' => [
        'connection failed',
        'No se pudo conectar con el servidor de correo correo.example.test. Revisá el nombre del servidor y el puerto.',
    ],
]);

test('manual sync brings a capped batch and says when there may be more', function () {
    $imap = $this->mock(HostingerMailboxService::class);
    $imap->shouldReceive('sync')
        ->once()
        ->with(null, HostingerMailboxService::MAXIMO_POR_ACTUALIZACION)
        ->andReturn(HostingerMailboxService::MAXIMO_POR_ACTUALIZACION);

    $this->actingAs($this->admin)
        ->post(route('mailbox.sync'), ['cuenta' => 'institucional'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Se sincronizaron 50 correos nuevos del correo institucional. Puede haber más: volvé a tocar Actualizar.');
});

test('manual sync answers right away when another sync of the same mailbox is running', function () {
    $imap = $this->mock(HostingerMailboxService::class);
    $imap->shouldReceive('sync')->once()->andThrow(new SincronizacionEnCursoException);

    $this->actingAs($this->admin)
        ->post(route('mailbox.sync'), ['cuenta' => 'institucional'])
        ->assertSessionHasErrors(['mailbox' => (new SincronizacionEnCursoException)->getMessage()]);
});

test('the scheduled sync skips quietly while a manual sync holds the mailbox lock', function () {
    config([
        'services.hostinger_mailbox.username' => 'casilla@example.test',
        'services.hostinger_mailbox.password' => 'clave-ficticia',
    ]);
    $candado = Cache::lock('mailbox-sync:hostinger:casilla@example.test', 60);
    $candado->get();

    $this->artisan('mailbox:sync')
        ->expectsOutput((new SincronizacionEnCursoException)->getMessage())
        ->assertSuccessful();

    $candado->release();
});

test('a mailbox lock can only be taken once at a time', function () {
    $primero = SincronizacionEnCursoException::tomarCandado('google');

    expect(fn () => SincronizacionEnCursoException::tomarCandado('google'))
        ->toThrow(SincronizacionEnCursoException::class);

    $primero->release();

    expect(SincronizacionEnCursoException::tomarCandado('google'))->not->toBeNull();
});
