<?php

namespace App\Models;

use Database\Factories\ZonaBarrioFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Zona de San Nicolás (Norte, Sur, Oeste, Centro, Delegaciones) que agrupa barrios.
 */
class ZonaBarrio extends Model
{
    /** @use HasFactory<ZonaBarrioFactory> */
    use HasFactory;

    protected $table = 'zonas_barrio';

    protected $fillable = ['nombre'];

    /**
     * @return HasMany<Barrio, $this>
     */
    public function barrios(): HasMany
    {
        return $this->hasMany(Barrio::class, 'zona_barrio_id');
    }
}
