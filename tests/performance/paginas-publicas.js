/* global __ENV */
import { check, sleep } from 'k6';
import http from 'k6/http';

/**
 * Prueba de carga liviana de las páginas públicas.
 * Uso: k6 run tests/performance/paginas-publicas.js
 * Solo contra entornos locales o de prueba: nunca contra producción.
 */
const BASE_URL = __ENV.BASE_URL || 'https://prodenya.test';
const host = BASE_URL.replace(/^https?:\/\//, '').split(/[/:]/)[0];

if (!/(\.test|^localhost|^127\.0\.0\.1)$/.test(host)) {
    throw new Error(
        `BASE_URL apunta a "${host}". Solo se permiten entornos locales.`,
    );
}

export const options = {
    insecureSkipTLSVerify: true,
    vus: Number(__ENV.VUS || 5),
    duration: __ENV.DURATION || '30s',
    thresholds: {
        http_req_failed: ['rate<0.01'],
        http_req_duration: ['p(95)<800'],
    },
};

const rutas = [
    '/login',
    '/terminos-y-condiciones',
    '/privacidad',
    '/accesibilidad',
    '/contacto',
];

export default function () {
    for (const ruta of rutas) {
        const respuesta = http.get(`${BASE_URL}${ruta}`, { tags: { ruta } });
        check(respuesta, { 'responde 200': (r) => r.status === 200 });
    }

    sleep(1);
}
