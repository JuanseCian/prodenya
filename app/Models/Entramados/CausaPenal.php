<?php

namespace App\Models\Entramados;

use Illuminate\Database\Eloquent\Model;

/**
 * Causa penal del sistema Entramados.
 *
 * Modelo de solo lectura sobre la conexión `entramados`.
 */
class CausaPenal extends Model
{
    protected $connection = 'entramados';

    protected $table = 'causa_penal';
}
