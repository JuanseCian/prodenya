import { rmSync } from 'node:fs';

import { CARPETA_AUTH, artisanDatosE2e } from './datos';

/** Borra los datos ficticios de las pruebas y las sesiones guardadas. */
export default function globalTeardown(): void {
    artisanDatosE2e(true);
    rmSync(CARPETA_AUTH, { recursive: true, force: true });
}
