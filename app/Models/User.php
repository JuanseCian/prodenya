<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Concerns\HasTeams;
use App\Http\Controllers\UserAvatarController;
use App\Notifications\MensajePrivadoNotification;
use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string|null $profesion
 * @property string $email
 * @property string|null $avatar_path
 * @property string|null $firma_path
 * @property Carbon|null $firma_actualizada_en
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property int|null $rol_id
 * @property bool $activo
 * @property Carbon|null $ultimo_acceso
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property int|null $current_team_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Rol|null $rol
 * @property-read Team|null $currentTeam
 * @property-read Collection<int, Team> $ownedTeams
 * @property-read Collection<int, Membership> $teamMemberships
 * @property-read Collection<int, Team> $teams
 */
// rol_id y activo NO son fillable a propósito: no deben poder asignarse
// por mass assignment (por ejemplo desde un formulario de registro).
#[Fillable(['name', 'email', 'password', 'dni', 'telefono', 'profesion', 'current_team_id', 'avatar_path'])]
#[Hidden(['password', 'avatar_path', 'firma_path', 'firma_actualizada_en', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    protected $table = 'users';

    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_APROBADO = 'aprobado';

    public const ESTADO_RECHAZADO = 'rechazado';

    public const ESTADO_SUSPENDIDO = 'suspendido';

    public const ESTADO_ARCHIVADO = 'archivado';

    /** @var array<int, string> */
    public const PROFESIONES = [
        'ts',
        'psicologo',
        'abogado',
        'psicopedagogo',
        'acompanante terapeurico',
    ];

    /** @var array<int, string> */
    protected $appends = ['avatar'];

    /** @use HasFactory<UserFactory> */
    use HasFactory, HasTeams, MustVerifyEmailTrait, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'activo' => 'boolean',
            'ultimo_acceso' => 'datetime',
            'firma_actualizada_en' => 'datetime',
            'aprobado_en' => 'datetime',
            'rechazado_en' => 'datetime',
            'suspendido_en' => 'datetime',
            'archivado_en' => 'datetime',
            'secciones_legajo_visibles' => 'array',
        ];
    }

    public function estaHabilitado(): bool
    {
        return $this->activo
            && $this->estado_cuenta === self::ESTADO_APROBADO
            && $this->rol_id !== null;
    }

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class, 'rol_id');
    }

    public function puntajeMovimientos(): HasMany
    {
        return $this->hasMany(PuntajeMovimiento::class, 'usuario_id');
    }

    /**
     * true si el usuario está activo y su rol es alguno de los indicados.
     */
    public function tieneRol(string ...$roles): bool
    {
        $activo = $this->getAttribute('activo');
        $estado = $this->getAttribute('estado_cuenta');

        // Legacy databases may not have the post-pull `activo` column yet.
        return ($activo === null || $activo)
            && ($estado === null || $estado === self::ESTADO_APROBADO)
            && in_array($this->rol?->nombre, $roles, true);
    }

    /**
     * Profesionales que pueden figurar como responsables de una intervención o un acta:
     * rol profesional, cuenta activa y aprobada.
     *
     * @param  Builder<User>  $query
     */
    public function scopeProfesionalesActivos(Builder $query): void
    {
        $query->where('activo', true)
            ->where('estado_cuenta', self::ESTADO_APROBADO)
            ->whereHas('rol', fn (Builder $rol) => $rol->where('nombre', 'profesional'));
    }

    public function esAdmin(): bool
    {
        return $this->tieneRol('admin');
    }

    /**
     * Avisos del sistema (derivaciones, medidas, invitaciones…) sin leer.
     * Los mensajes privados tienen su propio contador y no se cuentan acá.
     */
    public function avisosSinLeer(): int
    {
        return $this->unreadNotifications()
            ->where('type', '!=', MensajePrivadoNotification::class)
            ->count();
    }

    /**
     * Cantidad de mensajes internos que otros usuarios le enviaron y todavía no leyó.
     */
    public function mensajesSinLeer(): int
    {
        return (int) DB::table('mensajes')
            ->join('conversacion_usuario', 'conversacion_usuario.conversacion_id', '=', 'mensajes.conversacion_id')
            ->where('conversacion_usuario.usuario_id', $this->id)
            ->where('mensajes.usuario_id', '!=', $this->id)
            ->where(function ($query) {
                $query->whereNull('conversacion_usuario.ultimo_leido_en')
                    ->orWhereColumn('mensajes.created_at', '>', 'conversacion_usuario.ultimo_leido_en');
            })
            ->count();
    }

    /**
     * Últimas notificaciones de base de datos del usuario, listas para mostrar
     * en la campana de notificaciones.
     *
     * @return array<int, array<string, mixed>>
     */
    public function notificacionesRecientes(int $limite = 10): array
    {
        return $this->notifications()
            ->where('type', '!=', MensajePrivadoNotification::class)
            ->latest()
            ->limit($limite)
            ->get()
            ->map(fn (DatabaseNotification $notification): array => [
                'id' => $notification->id,
                'titulo' => $notification->data['titulo'] ?? 'Notificación',
                'mensaje' => $notification->data['mensaje'] ?? '',
                'url' => $notification->data['url'] ?? null,
                'leida' => $notification->read_at !== null,
                'creada_en' => $notification->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * Debido a que los legajos contienen información sensible de menores, el
     * administrador puede restringir por usuario qué secciones del legajo son
     * visibles (ver {@see Legajo::SECCIONES}).
     *
     * `secciones_legajo_visibles` en null significa "sin restricción": el
     * usuario ve todas las secciones. Los administradores siempre ven todo.
     */
    public function puedeVerSeccionLegajo(string $seccion): bool
    {
        if ($this->esAdmin()) {
            return true;
        }

        $visibles = $this->secciones_legajo_visibles;

        return $visibles === null || in_array($seccion, $visibles, true);
    }

    /**
     * URL relativa de la foto de perfil, servida por {@see UserAvatarController}.
     * El parámetro "v" cambia con cada foto nueva para que el navegador no muestre la anterior.
     */
    protected function avatar(): Attribute
    {
        return Attribute::get(fn (): ?string => self::urlDeAvatar($this->getKey(), $this->avatar_path));
    }

    /**
     * Arma la URL de una foto de perfil a partir del id y la ruta guardada,
     * para consultas que no cargan el modelo completo (por ejemplo, la auditoría).
     */
    public static function urlDeAvatar(?int $usuarioId, ?string $avatarPath): ?string
    {
        if (! $usuarioId || ! $avatarPath) {
            return null;
        }

        return route('usuarios.avatar', ['user' => $usuarioId, 'v' => substr(md5($avatarPath), 0, 10)], absolute: false);
    }
}
