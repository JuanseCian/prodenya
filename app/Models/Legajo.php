<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\RegistraAutor;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Legajo extends Model
{
    use Auditable, RegistraAutor;

    /**
     * Secciones de la vista de legajo que el administrador puede ocultar
     * por usuario (ver {@see User::puedeVerSeccionLegajo()}).
     *
     * @var array<string, string>
     */
    public const SECCIONES = [
        'persona' => 'Datos de la persona',
        'seguimiento' => 'Seguimiento del caso',
        'situacion' => 'Situación y problemáticas',
        'vinculos' => 'Vínculos familiares',
        'intervenciones' => 'Intervenciones y registros',
        'derivaciones' => 'Derivaciones y responsables',
        'medidas_abrigo' => 'Medidas de abrigo',
        'auh' => 'Asignación Universal por Hijo (AUH)',
        'estadisticas' => 'Estadísticas del legajo',
    ];

    public const ESTADO_ABIERTO = 'Abierto';

    public const ESTADO_CERRADO = 'Cerrado';

    /**
     * Roles que pueden cerrar y reabrir un legajo.
     *
     * @var list<string>
     */
    public const ROLES_CAMBIO_ESTADO = ['admin', 'operador', 'coordinador', 'administrativo'];

    protected $table = 'legajos';

    const CREATED_AT = 'creado_en';

    const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'persona_id',
        'numero_legajo',
        'nivel_riesgo',
        'origen_derivacion',
        'profesional_id',
        'fecha_apertura',
        'fecha_cierre',
        'motivo_cierre',
        'cerrado_por',
        'estado',
        'observaciones',
        'creado_por',
        'entramados_legajo_id',
        'entramados_notificado_en',
    ];

    protected function casts(): array
    {
        return [
            'fecha_apertura' => 'date',
            'fecha_cierre' => 'date',
            'entramados_notificado_en' => 'datetime',
            'retencion_hasta' => 'date',
            'archivado_legal_en' => 'datetime',
            'eliminacion_autorizada_en' => 'datetime',
        ];
    }

    /**
     * Conserva el legajo como mínimo hasta diez años después de cumplir 18.
     */
    public function fechaMinimaRetencion(): ?Carbon
    {
        return $this->persona?->fecha_nacimiento?->copy()->addYears(28);
    }

    /**
     * Un legajo cerrado o archivado queda en solo lectura hasta que se reabre.
     */
    public function estaAbierto(): bool
    {
        return $this->estado === self::ESTADO_ABIERTO;
    }

    /**
     * Lo que queda abierto al cerrar el legajo: las derivaciones pendientes se cancelan
     * al cerrar; las tareas y la medida de abrigo vigente solo se informan.
     *
     * @return array{derivaciones: int, tareas: int, medida_vigente_hasta: string|null}
     */
    public function pendientesAlCerrar(): array
    {
        $medidaVigente = MedidaAbrigo::query()
            ->where('legajo_id', $this->id)
            ->whereDate('fecha_fin', '>=', today())
            ->orderByDesc('fecha_fin')
            ->first(['id', 'fecha_fin']);

        return [
            'derivaciones' => DerivacionCaso::query()
                ->where('legajo_id', $this->id)
                ->where('estado', DerivacionCaso::ESTADO_PENDIENTE)
                ->count(),
            'tareas' => Tarea::query()
                ->where('legajo_id', $this->id)
                ->whereNull('completada_en')
                ->count(),
            'medida_vigente_hasta' => $medidaVigente?->fecha_fin?->format('d/m/Y'),
        ];
    }

    public function puedeEliminarse(): bool
    {
        $retencion = $this->retencion_hasta ?? $this->fechaMinimaRetencion();

        return $this->eliminacion_autorizada_en !== null
            && $retencion !== null
            && $retencion->isPast();
    }

    public function problematicas(): BelongsToMany
    {
        return $this->belongsToMany(
            Problematica::class,
            'legajo_problematica',
            'legajo_id',
            'problematica_id',
        )->withPivot('detalle', 'sub_problematica_id');
    }

    /**
     * Problemática vigente: cada legajo tiene una sola (con su subproblemática).
     */
    public function problematicaVigente(): ?Problematica
    {
        return $this->problematicas->first();
    }

    /**
     * Deja como vigente una sola problemática, con su subproblemática y la especificación de «Otros».
     */
    public function asignarProblematica(int $problematicaId, ?int $subProblematicaId = null, ?string $detalle = null): void
    {
        $this->problematicas()->sync([
            $problematicaId => [
                'sub_problematica_id' => $subProblematicaId,
                'detalle' => $problematicaId === Problematica::idOtros() && filled($detalle) ? $detalle : null,
            ],
        ]);
        $this->unsetRelation('problematicas');
    }

    /**
     * Cambia la problemática vigente y deja registrado qué tenía antes, cuándo, por qué y quién lo hizo.
     */
    public function cambiarProblematica(
        int $problematicaId,
        ?int $subProblematicaId,
        ?string $detalle,
        string $motivo,
        CarbonInterface $fecha,
        User $usuario,
    ): LegajoProblematicaCambio {
        $anterior = $this->problematicas()->first();
        $this->asignarProblematica($problematicaId, $subProblematicaId, $detalle);
        $nueva = $this->problematicas()->first();

        $cambio = $this->cambiosProblematica()->create([
            'problematica_anterior_id' => $anterior?->id,
            'sub_problematica_anterior_id' => $anterior?->pivot->sub_problematica_id,
            'detalle_anterior' => $anterior?->pivot->detalle,
            'problematica_nueva_id' => $nueva->id,
            'sub_problematica_nueva_id' => $nueva->pivot->sub_problematica_id,
            'detalle_nuevo' => $nueva->pivot->detalle,
            'fecha_cambio' => $fecha->toDateString(),
            'motivo' => $motivo,
            'registrado_por' => $usuario->id,
        ]);

        AuditoriaEvento::registrar(
            'legajo.problematica_cambiada',
            $this,
            ['problematica' => $anterior?->etiquetaEnLegajo()],
            ['problematica' => $nueva->etiquetaEnLegajo(), 'motivo' => $motivo, 'fecha' => $fecha->toDateString()],
        );

        return $cambio;
    }

    /**
     * Historial de cambios de problemática, del más reciente al más antiguo.
     */
    public function cambiosProblematica(): HasMany
    {
        return $this->hasMany(LegajoProblematicaCambio::class)->latest('fecha_cambio')->latest('id');
    }

    public function mailMessages(): BelongsToMany
    {
        return $this->belongsToMany(MailMessage::class, 'mail_message_legajo', 'legajo_id', 'mail_message_id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function profesional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profesional_id');
    }

    public function cerradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrado_por');
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(Documento::class, 'legajo_id');
    }

    public function cuds(): HasMany
    {
        return $this->hasMany(CudCertificado::class, 'legajo_id');
    }

    public function cudActual(): HasOne
    {
        return $this->hasOne(CudCertificado::class, 'legajo_id')->where('activo', true);
    }

    public function auhs(): HasMany
    {
        return $this->hasMany(Auh::class, 'legajo_id');
    }

    public function auhActual(): HasOne
    {
        return $this->hasOne(Auh::class, 'legajo_id')->where('activo', true);
    }

    public function medidasAbrigo(): HasMany
    {
        return $this->hasMany(MedidaAbrigo::class, 'legajo_id')
            ->with('actas')
            ->latest('fecha_inicio')
            ->latest('id');
    }

    public function intervenciones(): HasMany
    {
        return $this->hasMany(Intervencion::class, 'legajo_id')
            ->orderByDesc('fecha_intervencion')
            ->orderByDesc('hora_intervencion')
            ->orderByDesc('id');
    }

    public function accesos(): HasMany
    {
        return $this->hasMany(AuditoriaAccesoLegajo::class, 'legajo_id');
    }

    public function derivaciones(): HasMany
    {
        return $this->hasMany(DerivacionCaso::class, 'legajo_id')->latest();
    }

    public function responsables(): HasMany
    {
        return $this->hasMany(CasoResponsable::class, 'legajo_id');
    }

    public function responsablesActivos(): HasMany
    {
        return $this->responsables()->where('activo', true);
    }

    /**
     * Crea el legajo generando un número único. Si dos legajos se crean a la
     * vez y chocan en el índice UNIQUE de numero_legajo, reintenta con el
     * siguiente sufijo libre.
     *
     * $atributos son los campos del legajo, sin persona_id ni numero_legajo.
     */
    public static function crearConNumeroUnico(Persona $persona, array $atributos): static
    {
        $intentos = 0;

        while (true) {
            try {
                return DB::transaction(fn () => static::create($atributos + [
                    'persona_id' => $persona->id,
                    'numero_legajo' => static::generarNumero($persona),
                ]));
            } catch (UniqueConstraintViolationException $e) {
                if (++$intentos >= 5) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Formato: 3 primeras letras del apellido - 3 primeras del nombre -
     * últimos 3 dígitos del DNI. Ej: García, Juan, DNI 30111222 -> GAR-JUA-222
     *
     * Si el código ya existe, agrega un sufijo numérico incremental.
     */
    public static function generarNumero(Persona $persona): string
    {
        $apellido = static::soloLetras($persona->apellido);
        $nombre = static::soloLetras($persona->nombre);
        $dni = preg_replace('/\D/', '', (string) $persona->dni);

        $base = sprintf(
            '%s-%s-%s',
            str_pad(substr($apellido, 0, 3), 3, 'X'),
            str_pad(substr($nombre, 0, 3), 3, 'X'),
            str_pad(substr($dni, -3), 3, '0', STR_PAD_LEFT),
        );

        $numero = $base;
        $sufijo = 1;

        while (static::where('numero_legajo', $numero)->exists()) {
            $sufijo++;
            $numero = "{$base}-{$sufijo}";
        }

        return $numero;
    }

    private static function soloLetras(string $texto): string
    {
        return (string) Str::of($texto)
            ->ascii()
            ->upper()
            ->replaceMatches('/[^A-Z]/', '');
    }

    /**
     * Registra un acceso (vista o descarga) al legajo.
     */
    public function registrarAcceso(User $usuario, string $tipoAccion): AuditoriaAccesoLegajo
    {
        return $this->accesos()->create([
            'usuario_id' => $usuario->id,
            'tipo_accion' => $tipoAccion,
            'ip_origen' => request()->ip(),
            'user_agent' => mb_substr((string) request()->userAgent(), 0, 255),
        ]);
    }
}
