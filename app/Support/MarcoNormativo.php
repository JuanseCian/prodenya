<?php

namespace App\Support;

/**
 * Marco normativo del sistema: leyes de protección integral de niñas, niños y adolescentes
 * que encuadran el trabajo del Servicio Local. Es la única fuente del texto legal que se
 * muestra en las estadísticas de cada legajo, en su exportación y en los términos y condiciones.
 *
 * Borrador pendiente de revisión del área legal.
 */
class MarcoNormativo
{
    /**
     * @return array<int, array{numero: string, titulo: string, jurisdiccion: string, anio: int, resumen: string, puntos: array<int, string>, url: string}>
     */
    public static function leyes(): array
    {
        return [
            [
                'numero' => '26.061',
                'titulo' => 'Ley de Protección Integral de los Derechos de las Niñas, Niños y Adolescentes',
                'jurisdiccion' => 'Nacional',
                'anio' => 2005,
                'resumen' => 'Garantiza el ejercicio y disfrute pleno, efectivo y permanente de los derechos de niñas, niños y adolescentes que se encuentren en el territorio de la República Argentina, y organiza el Sistema de Protección Integral.',
                'puntos' => [
                    'Interés superior de la niña, niño y adolescente como criterio rector de toda decisión (art. 3).',
                    'Derecho a la dignidad: prohíbe exponer, difundir o divulgar datos e imágenes que permitan identificarlos (art. 22).',
                    'Derecho a opinar y a ser oídos en los asuntos que les conciernen (art. 24).',
                    'Medidas de protección integral de derechos y, de forma subsidiaria y temporal, medidas excepcionales (arts. 33 a 41).',
                ],
                'url' => 'https://www.argentina.gob.ar/normativa/nacional/ley-26061-110778/texto',
            ],
            [
                'numero' => '13.298',
                'titulo' => 'Ley de la Promoción y Protección Integral de los Derechos de los Niños',
                'jurisdiccion' => 'Provincia de Buenos Aires',
                'anio' => 2005,
                'resumen' => 'Tiene por objeto la promoción y protección integral de los derechos de los niños, desde su concepción hasta los 18 años, y crea el Sistema de Promoción y Protección de Derechos de la provincia. Está reglamentada por el Decreto 300/05.',
                'puntos' => [
                    'Integra a los municipios al sistema a través de los Servicios Locales de Promoción y Protección de Derechos.',
                    'Toma el interés superior del niño como principio de interpretación y aplicación de la ley.',
                    'Prevé medidas de protección de derechos para restituir los derechos vulnerados, priorizando el fortalecimiento de los vínculos familiares.',
                ],
                'url' => 'https://normas.gba.gob.ar/ar-b/ley/2005/13298/3569',
            ],
        ];
    }

    /**
     * Leyenda que acompaña toda información de un legajo mostrada o exportada.
     */
    public static function leyendaConfidencialidad(): string
    {
        return 'Información confidencial. Su uso se limita a las funciones del Servicio Local de Promoción y Protección de Derechos; queda prohibida su difusión (Ley 26.061, art. 22; Ley 25.326 de Protección de Datos Personales).';
    }
}
