import type {
    CambioProblematica,
    ProblematicaVigente,
} from '@/components/problematica-legajo';
import type { UbicacionDetalle } from '@/components/ubicacion-persona';

/** Lo que queda abierto al cerrar un legajo. Las derivaciones pendientes se cancelan al cerrar. */
export type PendientesAlCerrar = {
    derivaciones: number;
    tareas: number;
    medida_vigente_hasta: string | null;
};

export interface LegajoDetalle {
    id: number;
    numero_legajo: string;
    nivel_riesgo: string | null;
    estado: string | null;
    origen_derivacion: string | null;
    observaciones: string | null;
    fecha_apertura: string | null;
    fecha_cierre: string | null;
    motivo_cierre: string | null;
    cerrado_por: string | null;
    profesional: string | null;
    profesional_avatar?: string | null;
    problematicas: string[];
    problematica: ProblematicaVigente | null;
    historial_problematica: CambioProblematica[];
    tiene_penal_juvenil: boolean;
    persona: {
        id: number;
        nombre_completo: string;
        dni: string | null;
        motivo_sin_dni?: string | null;
        edad: number | null;
        ubicacion: UbicacionDetalle;
    } | null;
}

export interface Intervencion {
    id: number;
    fecha: string | null;
    hora: string | null;
    tipo: string | null;
    detalle: string;
    profesional: string | null;
    profesional_avatar?: string | null;
    creado_por: string | null;
    firma_nombre: string | null;
    firma_aclaracion: string | null;
    tiene_firma_responsable: boolean;
    firma_entrevistado_nombre: string | null;
    firma_entrevistado_aclaracion: string | null;
    tiene_firma_entrevistado: boolean;
    acta: {
        etiqueta: string;
        firmado: boolean;
        requiere_firma: boolean;
        descarga_url: string;
        vista_url: string;
        hoja_url: string;
    } | null;
}

export interface ResponsableDisponible {
    id: number;
    name: string;
    profesion: string | null;
    rol: string | null;
}

export interface Responsable {
    id: number;
    usuario_id: number;
    nombre: string | null;
    avatar?: string | null;
    profesion: string | null;
    rol: string | null;
    es_principal: boolean;
}

export interface Derivacion {
    id: number;
    estado: string;
    modo: string;
    motivo: string;
    detalle: string | null;
    fecha_limite: string | null;
    destinatario_id: number;
    destinatario: string | null;
    solicitante: string | null;
    motivo_rechazo: string | null;
}

export interface Secciones {
    persona: boolean;
    seguimiento: boolean;
    situacion: boolean;
    vinculos: boolean;
    intervenciones: boolean;
    derivaciones: boolean;
    medidas_abrigo: boolean;
    auh: boolean;
    estadisticas: boolean;
}
