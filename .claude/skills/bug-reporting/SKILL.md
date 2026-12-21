---
name: bug-reporting
description: Formato estándar para reportar errores y hallazgos de QA en Prodenya: síntoma, pasos para reproducir con datos ficticios, evidencia, causa raíz, severidad, alcance y arreglo propuesto. Usar al documentar cualquier falla.
---

# Reporte de errores

## Plantilla
```
### [Severidad] Título corto en una línea
- **Dónde:** archivo:línea (y ruta o pantalla)
- **Síntoma:** qué ve el usuario o qué falla
- **Pasos para reproducir:** 1. … 2. … (con datos ficticios)
- **Resultado esperado / obtenido:**
- **Evidencia:** comando y salida, log, captura o traza (sin datos personales ni claves)
- **Causa raíz:** por qué pasa
- **Alcance:** qué más afecta; si es previo al cambio o lo introduce
- **Arreglo propuesto:** cambio mínimo
- **Test de regresión:** nombre del test que lo cubre o lo cubrirá
```

## Severidad
- **Crítica:** exposición de datos sensibles, acceso sin permiso, pérdida o corrupción de datos, sistema caído.
- **Alta:** una función principal no anda y no hay alternativa.
- **Media:** falla con alternativa, o afecta a un grupo de usuarios o a mobile.
- **Baja:** detalle visual o de texto.

## Reglas
- Investigar la causa raíz antes de proponer el arreglo (`systematic-debugging` de Superpowers).
- Redactar las evidencias sin DNIs, nombres ni claves reales.

## Criterios de aceptación
- Otra persona puede reproducir el error solo con el reporte.
- La severidad sigue la escala de arriba.
