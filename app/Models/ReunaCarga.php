<?php

namespace App\Models;

use Database\Factories\ReunaCargaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marca de que un elemento de un legajo (el legajo mismo, una intervención, un acta,
 * un archivo…) ya se cargó en REUNA. Sin fila, el elemento está pendiente.
 */
class ReunaCarga extends Model
{
    /** @use HasFactory<ReunaCargaFactory> */
    use HasFactory;

    protected $table = 'reuna_cargas';

    public $timestamps = false;

    protected $fillable = [
        'tipo',
        'cargable_id',
        'legajo_id',
        'cargado_por',
        'cargado_en',
    ];

    protected function casts(): array
    {
        return [
            'cargable_id' => 'integer',
            'legajo_id' => 'integer',
            'cargado_en' => 'datetime',
        ];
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
    public function cargadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cargado_por');
    }
}
