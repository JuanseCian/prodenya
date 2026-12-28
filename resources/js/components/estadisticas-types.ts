export type Periodo = 'dia' | 'mes' | 'anio';
export type Preset = 'hoy' | 'mes_actual' | 'anio_actual' | 'personalizado';

export interface Intervalo {
    key: string;
    label: string;
}

export interface NombreTotal {
    nombre: string;
    total: number;
}

/** Legajos activos en el período e intervenciones del período, según el estado actual del legajo. */
export interface DesgloseEstado {
    /** Legajos activos en el período (abiertos + cerrados). */
    total: number;
    abiertos: number;
    /** Cerrados y archivados. */
    cerrados: number;
    intervenciones: number;
    intervencionesAbiertos: number;
    intervencionesCerrados: number;
}

export interface Problematica extends DesgloseEstado {
    id: number;
    nombre: string;
}

export interface Catalogos {
    profesionales: Array<{
        id: number;
        name: string;
        profesion: string | null;
    }>;
    responsables: Array<{
        id: number;
        name: string;
        profesion: string | null;
    }>;
    tiposIntervencion: Array<{ id: number; nombre: string }>;
    barrios: Array<{ id: number; nombre: string }>;
    subProblematicas: Array<{
        id: number;
        nombre: string;
        problematica_id: number;
    }>;
    generos: Array<{ value: string; label: string }>;
    edades: Array<{ value: string; label: string }>;
}

export interface EstadisticasData {
    modulosDisponibles: Array<
        | 'resumen'
        | 'legajos'
        | 'problematicas'
        | 'intervenciones'
        | 'tareas'
        | 'agenda'
        | 'ranking'
    >;
    filtros: {
        preset: Preset;
        comparar: 'ninguno' | 'anterior' | 'anio_anterior';
        desde: string | null;
        hasta: string | null;
        periodo: Periodo;
        anio: number;
        mes: number;
        estado: string | null;
        problematica: number | null;
        sub_problematica: number | null;
        profesional: number | null;
        responsable: number | null;
        edad: string | null;
        genero: string | null;
        tipo_intervencion: number | null;
        barrio: number | null;
        poblacion: 'menores' | 'mayores18' | null;
        tarea_estado: string | null;
        agenda_estado: string | null;
    };
    rango: {
        desde: string;
        hasta: string;
        descripcion: string;
    };
    intervalos: Intervalo[];
    kpis: {
        personasAltas: number;
        /** Legajos con fecha de apertura dentro del período (flujo). */
        aperturas: number;
        /** Legajos con fecha de cierre dentro del período (flujo). */
        cierres: number;
        /** Legajos en estado Abierto hoy, sin importar el período (stock). */
        enSeguimiento: number;
        /** Legajos en seguimiento con riesgo crítico (stock). */
        casosRiesgoCritico: number;
        /** Legajos en seguimiento sin profesional asignado (stock). */
        casosSinAsignar: number;
        problematicasConCasos: number;
        intervenciones: number;
        tareas: number;
        tareasCompletadas: number;
        agenda: number;
        modificaciones: number;
    };
    legajosPorEstado: {
        abiertos: number;
        cerrados: number;
        archivados: number;
    };
    personasPorPeriodo: number[];
    legajosPorPeriodo: number[];
    bajasPorPeriodo: number[];
    modificacionesPorPeriodo: number[];
    intervencionesPorPeriodo: number[];
    tareasPorPeriodo: number[];
    agendaPorPeriodo: number[];
    problematicas: Problematica[];
    problematicaSeleccionada: { id: number; nombre: string } | null;
    subProblematicas: Array<
        DesgloseEstado & {
            id: number;
            nombre: string;
            problematica_id: number;
            problematica: string | null;
        }
    >;
    /** Legajos activos en el período de menores y de mayores de 18 (+18). */
    legajosPorPoblacion: Record<
        'menores' | 'mayores18',
        { total: number; abiertos: number; cerrados: number }
    >;
    totalesProblematicas: {
        legajos: number;
        abiertos: number;
        cerrados: number;
        intervenciones: number;
        intervencionesAbiertos: number;
        intervencionesCerrados: number;
    };
    medidasAbrigo: {
        vigentes: Record<'institucion' | 'familia_ampliada', number>;
        iniciadas: Record<'institucion' | 'familia_ampliada', number>;
        porDuracion: NombreTotal[];
        porPeriodo: Record<'institucion' | 'familia_ampliada', number[]>;
    };
    intervencionesPorTipo: Array<{ id: number; nombre: string; total: number }>;
    intervencionesPorProfesional: Array<{
        id: number | null;
        nombre: string;
        total: number;
    }>;
    tareasPorEstado: NombreTotal[];
    agendaPorTipo: NombreTotal[];
    agendaPorEstado: NombreTotal[];
    barrios: Array<{ id: number; nombre: string; total: number }>;
    /** Legajos abiertos en el período por zona de San Nicolás. */
    zonasBarrio: Array<{ id: number; nombre: string; total: number }>;
    mapaBarrios: {
        disponible: boolean;
        mensaje: string;
        barrios: BarrioMapa[];
    };
    /** Secciones y tablas exportables según los módulos del usuario. */
    exportacion: {
        secciones: SeccionExportable[];
        pdfDisponible: boolean;
    };
    modificacionesTimeline: TimelineItem[];
    agendaTimeline: TimelineItem[];
    comparacion: {
        rango: { desde: string; hasta: string };
        kpis: EstadisticasData['kpis'];
    } | null;
    catalogos: Catalogos;
    /** Temas del selector «Ver en detalle» (solo Legajos e Intervenciones). */
    temasDetalle: DetalleTema[];
    /** Detalle del tema elegido; null si no se eligió ninguno. */
    detalle: DetalleEstadistico | null;
}

export type DetalleTema = { value: string; label: string };

export type FilaDetalle = {
    id: number | string | null;
    nombre: string;
    total: number;
    abiertos: number;
    cerrados: number;
};

export type ItemDetalle = {
    id: number | string | null;
    nombre: string;
    total: number;
};

export type DetalleEstadistico = {
    tema: string;
    titulo: string;
    tipo: number | null;
} & (
    | { disponible: false; mensaje: string }
    | {
          disponible: true;
          kpis: {
              total: number;
              abiertos: number;
              cerrados: number;
              /** Legajos: aperturas del período. */
              aperturas?: number;
              /** Intervenciones: legajos alcanzados. */
              legajos?: number;
          };
          evolucion: {
              aperturas?: number[];
              cierres?: number[];
              intervenciones?: number[];
          };
          /** Legajos: por subproblemática (en medidas, por ubicación). */
          desglose?: FilaDetalle[];
          edades?: FilaDetalle[];
          generos?: NombreTotal[];
          barrios?: ItemDetalle[] | null;
          /** Solo para admin y coordinación; null para el resto. */
          profesionales: ItemDetalle[] | null;
          /** Intervenciones: por tipo (en los temas). */
          tipos?: ItemDetalle[] | null;
          /** Intervenciones: por problemática (en un tipo de intervención). */
          problematicas?: FilaDetalle[] | null;
      }
);

export interface TimelineItem {
    id: number | string;
    fecha: string | null;
    [key: string]: string | number | null | undefined;
}

export type SeccionExportable = {
    id: string;
    titulo: string;
    tablas: Array<{ id: string; titulo: string }>;
};

/** Barrio del mapa, ubicado en su punto central. Nunca trae domicilios ni personas. */
export type BarrioMapa = {
    id: number;
    nombre: string;
    zonaId: number | null;
    zona: string | null;
    latitud: number;
    longitud: number;
    legajos: number;
    intervenciones: number;
    problematicas: Array<{
        id: number;
        nombre: string;
        legajos: number;
        intervenciones: number;
    }>;
};
