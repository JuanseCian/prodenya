<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Imagen de la firma electrónica de un usuario. Quién puede subirla lo controla la ruta.
 */
class FirmaUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'firma' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg', 'max:2048', 'dimensions:min_width=60,min_height=20,max_width=6000,max_height=6000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'firma.required' => 'Elegí la imagen de la firma.',
            'firma.image' => 'La firma tiene que ser una imagen.',
            'firma.mimes' => 'La firma tiene que ser PNG o JPG.',
            'firma.max' => 'La imagen de la firma puede pesar hasta 2 MB.',
            'firma.dimensions' => 'La imagen de la firma es demasiado chica o demasiado grande.',
        ];
    }
}
