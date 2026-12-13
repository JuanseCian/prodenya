<?php

namespace App\Models;

use Database\Factories\AvisoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Aviso extends Model
{
    /** @use HasFactory<AvisoFactory> */
    use HasFactory;

    protected $attributes = [
        'activo' => true,
    ];

    protected $fillable = [
        'titulo',
        'mensaje',
        'url',
        'fecha_agenda',
        'creado_por',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'fecha_agenda' => 'datetime',
        ];
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function agendaEvento(): HasOne
    {
        return $this->hasOne(AgendaEvento::class);
    }

    /**
     * Mantiene el aviso en la agenda general: activo, figura en su fecha para todos; inactivo, se quita.
     */
    public function sincronizarAgenda(): void
    {
        if (! $this->activo) {
            $this->agendaEvento?->delete();

            return;
        }

        $this->agendaEvento()->updateOrCreate([], [
            'titulo' => $this->titulo,
            'tipo' => 'aviso',
            'visibilidad' => 'general',
            'fecha_inicio' => $this->fecha_agenda ?? $this->created_at,
            'enlace' => $this->url,
            'notas' => $this->mensaje,
            'estado' => 'programado',
            'creado_por' => $this->creado_por,
        ]);
    }
}
