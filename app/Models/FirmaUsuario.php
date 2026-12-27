<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una firma electrónica guardada de un usuario: un PNG en el disco privado, carpeta "firmas".
 * Cada usuario puede tener hasta {@see self::MAXIMO_POR_USUARIO}.
 *
 * @property int $id
 * @property int $user_id
 * @property string $path
 * @property string $origen
 * @property Carbon|null $creado_en
 */
class FirmaUsuario extends Model
{
    public const MAXIMO_POR_USUARIO = 2;

    public const ORIGEN_DIBUJO = 'dibujo';

    public const ORIGEN_IMAGEN = 'imagen';

    protected $table = 'firmas_usuario';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'path', 'origen'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'creado_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
