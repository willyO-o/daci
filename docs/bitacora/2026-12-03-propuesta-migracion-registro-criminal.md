# 2026-12-03 · Propuesta de migración del Registro Criminal desde el sistema Python

**Pedido:** diccionario de campos en CSV, lista de campos a migrar, forma de migrar las imágenes sin romper el sistema
anterior (Python) y propuesta para las tablas paramétricas de producción. Sin programar.

## Qué se hizo

- `PROPUESTA-MIGRACION-REGISTRO-CRIMINAL.md`: principios, paso 0 para conocer el sistema Python, reglas de
  transformación, paramétricas, imágenes, procedimiento, vuelta atrás, riesgos y preguntas.
- `migracion-registro-criminal/`: `01-diccionario-campos.csv`, `02-campos-a-migrar-mapeo.csv`,
  `03-homologacion-parametricas.csv`, `04-manifiesto-fotos.csv` (`;`, UTF-8 con BOM).
- Esquema y datos tomados de la copia local `felcc1` (sólo lecturas).

## Resultado

Sólo documentación. Ni el código ni la base cambiaron.

## Pendiente

- Paso 0 (estructura del Python) y respuestas de la propuesta § 10.
