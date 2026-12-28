<?php

namespace App\Models;

use Database\Factories\TipoVinculoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Vínculo del compareciente con el niño/a que se elige en las actas.
 */
class TipoVinculo extends Model
{
    /** @use HasFactory<TipoVinculoFactory> */
    use HasFactory;

    /** Único vínculo que se completa a mano en el acta. */
    public const OTRO = 'Otro';

    protected $table = 'tipos_vinculo';

    protected $attributes = [
        'activo' => true,
    ];

    protected $fillable = ['nombre', 'orden', 'activo'];

    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'activo' => 'boolean',
        ];
    }
}
