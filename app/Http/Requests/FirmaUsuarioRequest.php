<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Una firma electrónica nueva: una foto (PNG o JPG) o el dibujo del lienzo como data URL PNG.
 * Quién puede subirla lo controla la ruta; el máximo por usuario lo controla el servicio.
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
            'firma' => ['required_without:dibujo', 'prohibits:dibujo', 'nullable', 'file', 'image', 'mimes:png,jpg,jpeg', 'max:2048', 'dimensions:min_width=60,min_height=20,max_width=6000,max_height=6000'],
            'dibujo' => ['required_without:firma', 'nullable', 'string', 'starts_with:data:image/png;base64,', 'max:3000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'firma.required_without' => 'Dibujá la firma o elegí una foto.',
            'firma.prohibits' => 'Elegí una sola forma: dibujo o foto.',
            'dibujo.required_without' => 'Dibujá la firma o elegí una foto.',
            'dibujo.starts_with' => 'No se pudo leer la firma dibujada.',
            'dibujo.max' => 'La firma dibujada es demasiado grande.',
            'firma.image' => 'La firma tiene que ser una imagen.',
            'firma.mimes' => 'La firma tiene que ser PNG o JPG.',
            'firma.max' => 'La imagen de la firma puede pesar hasta 2 MB.',
            'firma.dimensions' => 'La imagen de la firma es demasiado chica o demasiado grande.',
        ];
    }
}
