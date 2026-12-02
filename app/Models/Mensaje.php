<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Mensaje extends Model
{
    use Auditable;

    protected $table = 'mensajes';

    protected $fillable = [
        'conversacion_id',
        'usuario_id',
        'cuerpo',
    ];

    protected function casts(): array
    {
        return [
            'entregado_en' => 'datetime',
        ];
    }

    public function conversacion(): BelongsTo
    {
        return $this->belongsTo(Conversacion::class, 'conversacion_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function recursos(): HasMany
    {
        return $this->hasMany(MensajeRecurso::class, 'mensaje_id');
    }

    public function archivos(): HasMany
    {
        return $this->hasMany(MensajeArchivo::class, 'mensaje_id');
    }
}
