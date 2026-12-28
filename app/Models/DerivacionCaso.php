<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property CarbonInterface|null $fecha_limite
 * @property CarbonInterface|null $aceptada_en
 * @property CarbonInterface|null $rechazada_en
 * @property CarbonInterface|null $cancelada_en
 * @property CarbonInterface|null $rechazo_revisado_en
 */
class DerivacionCaso extends Model
{
    use Auditable;

    protected $table = 'derivaciones_caso';

    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_ACEPTADA = 'aceptada';

    public const ESTADO_RECHAZADA = 'rechazada';

    public const ESTADO_CANCELADA = 'cancelada';

    public const MODO_ADICIONAL = 'adicional';

    public const MODO_REEMPLAZO = 'reemplazo';

    public const VALORACION_VALIDO = 'valido';

    public const VALORACION_INVALIDO = 'invalido';

    public const VALORACION_PENDIENTE = 'pendiente';

    /** Días para responder cuando la derivación no tiene fecha límite. */
    public const DIAS_PLAZO_POR_DEFECTO = 7;

    public const MOTIVO_OTRO = 'otro';

    /**
     * Motivos de rechazo: los válidos no restan puntos, los no válidos sí, y «Otro»
     * queda pendiente hasta que coordinación lo revise.
     *
     * @var array<string, array{etiqueta: string, valoracion: string}>
     */
    public const MOTIVOS_RECHAZO = [
        'no_corresponde' => ['etiqueta' => 'No corresponde a mi área o profesión', 'valoracion' => self::VALORACION_VALIDO],
        'conflicto_interes' => ['etiqueta' => 'Conflicto de interés o vínculo con la familia', 'valoracion' => self::VALORACION_VALIDO],
        'licencia' => ['etiqueta' => 'Licencia o ausencia', 'valoracion' => self::VALORACION_VALIDO],
        'otro_equipo' => ['etiqueta' => 'Ya lo interviene otro equipo u organismo', 'valoracion' => self::VALORACION_VALIDO],
        'datos_incompletos' => ['etiqueta' => 'Derivación con datos incompletos', 'valoracion' => self::VALORACION_VALIDO],
        'falta_tiempo' => ['etiqueta' => 'Falta de tiempo', 'valoracion' => self::VALORACION_INVALIDO],
        'carga_trabajo' => ['etiqueta' => 'Carga de trabajo', 'valoracion' => self::VALORACION_INVALIDO],
        self::MOTIVO_OTRO => ['etiqueta' => 'Otro', 'valoracion' => self::VALORACION_PENDIENTE],
    ];

    protected $fillable = [
        'legajo_id',
        'solicitado_por',
        'destinatario_id',
        'modo',
        'estado',
        'motivo',
        'detalle',
        'responsables_reemplazados',
        'grupo_derivacion_id',
        'fecha_limite',
        'aceptada_en',
        'rechazada_en',
        'motivo_rechazo',
        'motivo_rechazo_codigo',
        'rechazo_valoracion',
        'rechazo_revisado_por',
        'rechazo_revisado_en',
        'cancelada_en',
        'mail_message_id',
    ];

    protected function casts(): array
    {
        return [
            'responsables_reemplazados' => 'array',
            'fecha_limite' => 'datetime',
            'aceptada_en' => 'datetime',
            'rechazada_en' => 'datetime',
            'cancelada_en' => 'datetime',
            'rechazo_revisado_en' => 'datetime',
        ];
    }

    /**
     * Cancela la derivación sin tocar los responsables del legajo.
     */
    public function marcarCancelada(): void
    {
        $this->update([
            'estado' => self::ESTADO_CANCELADA,
            'cancelada_en' => now(),
        ]);
    }

    /**
     * Último momento para responder a tiempo: el final del día de la fecha límite,
     * o siete días después de enviada si no tiene.
     */
    public function plazo(): CarbonInterface
    {
        $limite = $this->fecha_limite ?? $this->created_at?->addDays(self::DIAS_PLAZO_POR_DEFECTO) ?? now();

        return $limite->endOfDay();
    }

    public function etiquetaMotivoRechazo(): ?string
    {
        return self::MOTIVOS_RECHAZO[$this->motivo_rechazo_codigo]['etiqueta'] ?? null;
    }

    /**
     * Texto del rechazo para mostrar: la etiqueta del motivo y, si hay, la explicación.
     */
    public function textoRechazo(): ?string
    {
        $etiqueta = $this->etiquetaMotivoRechazo();

        if ($etiqueta === null) {
            return $this->motivo_rechazo;
        }

        return filled($this->motivo_rechazo) ? "{$etiqueta}: {$this->motivo_rechazo}" : $etiqueta;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rechazo_revisado_por');
    }

    /**
     * @return BelongsTo<Legajo, $this>
     */
    public function legajo(): BelongsTo
    {
        return $this->belongsTo(Legajo::class, 'legajo_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'solicitado_por');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function destinatario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'destinatario_id');
    }

    /**
     * @return BelongsTo<MailMessage, $this>
     */
    public function mail(): BelongsTo
    {
        return $this->belongsTo(MailMessage::class, 'mail_message_id');
    }

    /**
     * @return BelongsToMany<Conversacion, $this>
     */
    public function conversaciones(): BelongsToMany
    {
        return $this->belongsToMany(
            Conversacion::class,
            'derivacion_caso_conversacion',
            'derivacion_caso_id',
            'conversacion_id',
        )->withTimestamps();
    }
}
