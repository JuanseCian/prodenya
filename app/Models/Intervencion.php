<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Intervencion extends Model
{
    use Auditable;

    protected $table = 'intervenciones';

    const CREATED_AT = 'creado_en';

    const UPDATED_AT = 'actualizado_en';

    /**
     * Roles que registran y editan intervenciones (además necesitan la sección «Intervenciones» del legajo).
     */
    public const ROLES_GESTION = ['admin', 'operador', 'coordinador', 'profesional'];

    protected $fillable = [
        'legajo_id',
        'grupo_copia_id',
        'intervencion_origen_id',
        'tipo_intervencion_id',
        'profesional_id',
        'fecha_intervencion',
        'hora_intervencion',
        'detalle',
        'firma_nombre',
        'firma_aclaracion',
        'firmada_en',
        'firma_archivo_path',
        'firma_entrevistado_nombre',
        'firma_entrevistado_aclaracion',
        'firma_entrevistado_archivo_path',
        'firma_entrevistado_en',
        'creado_por',
        'actualizado_por',
    ];

    protected function casts(): array
    {
        return [
            'fecha_intervencion' => 'date',
            'firmada_en' => 'datetime',
            'firma_entrevistado_en' => 'datetime',
        ];
    }

    public function acta(): HasOne
    {
        return $this->hasOne(Acta::class, 'intervencion_id');
    }

    public function legajo(): BelongsTo
    {
        return $this->belongsTo(Legajo::class, 'legajo_id');
    }

    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoIntervencion::class, 'tipo_intervencion_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function profesional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profesional_id');
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function actualizadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actualizado_por');
    }

    public function origen(): BelongsTo
    {
        return $this->belongsTo(self::class, 'intervencion_origen_id');
    }

    public function copias(): HasMany
    {
        return $this->hasMany(self::class, 'intervencion_origen_id');
    }
}
