<?php

namespace App\Services\Reuna;

use Carbon\CarbonInterface;

/**
 * Un documento de un legajo listo para cargar en REUNA: un archivo guardado
 * (acta, adjunto, archivo de AUH…) o uno que se genera al descargarlo (la ficha
 * de una intervención sin acta).
 */
final readonly class ReunaDocumento
{
    /**
     * @param  string|null  $ruta  ruta en el disco local; null si el documento se genera al descargarlo
     * @param  string  $extension  extensión del original (docx, pdf, jpg…)
     */
    public function __construct(
        public string $tipo,
        public int $id,
        public int $legajoId,
        public ?CarbonInterface $fecha,
        public string $titulo,
        public ?string $ruta,
        public string $extension,
    ) {}

    public function clave(): string
    {
        return "{$this->tipo}-{$this->id}";
    }

    public function esWord(): bool
    {
        return $this->extension === 'docx';
    }

    public function seGenera(): bool
    {
        return $this->ruta === null;
    }
}
