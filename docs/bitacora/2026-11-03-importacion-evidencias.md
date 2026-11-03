# 2026-11-03 · Importación masiva de evidencias y separador automático (D-040)

**Pedido:** sección de importación masiva para Evidencias, tomando como referencia las anteriores, y que el separador
del CSV (`;` o `,`) se detecte solo.

## Pantalla

`Importar/Evidencias` (menú Importar › Importar Evidencias y botón «Importar» en el listado de Evidencias). Usa
`PanelImportacion`, como las demás, con la plantilla, la guía de columnas y una tabla de tipos de artículo con las
columnas que usa cada uno. Rutas `evidencias.importar.index|store|plantilla`, permiso nuevo **`importar.evidencias`**
(sólo el administrador; aplicado en `felccdepureba`).

## Formato

- **Una fila por artículo.** Las filas con el mismo CÓDIGO son una evidencia; sin código, se agrupan por N.° de acta +
  fecha, o por fecha + lugar + CUD + funcionario.
- Obligatorias: FECHA, LUGAR, TIPO. La cabecera se reconoce sin tildes, mayúsculas ni signos («N.° de acta»,
  «Tipo de artículo», «Fecha y hora»…: `ImportacionEvidencias::COLUMNAS`). Las no reconocidas se informan.
- FECHA `dd/mm/aaaa [hh:mm]`, `aaaa-mm-dd`, fecha de Excel o número de serie de Excel; hora en la celda o en HORA.
  Una fecha imposible (31/02) es un error, no se acomoda.
- TIPO por nombre (sin importar tildes); DIVISIÓN como figura en el sistema; el CUD se vincula con `Caso::resolver`
  (si no existe, se crea, como en las otras importaciones). CANTIDAD con coma o punto decimal.
- Plantilla CSV con `;` y BOM UTF-8 (Excel en español la abre en columnas y con tildes); la plantilla se importa tal cual.

## Reglas (para evitar errores)

- **Todo o nada:** se revisan todas las filas; si una tiene error no se guarda ninguna y se devuelven todos los
  errores por fila (número real de la fila en el archivo, contando las vacías), hasta 300.
- Lo que el formulario vaciaría en silencio (IMEI en un MATERIAL, MARCA en un OTRO) es un error.
- IMEI de 14 a 16 dígitos; uno en notación científica (`3,56938E+14`, Excel) se rechaza porque perdió dígitos; un IMEI
  repetido en el archivo, también.
- Filas de la misma evidencia con datos distintos (otro lugar, otra fecha) se rechazan en lugar de elegir uno; un dato
  que sólo trae una fila posterior se conserva.
- No duplica: un código existente (también eliminado: el índice único lo cuenta) o una evidencia con la misma fecha y
  hora y el mismo acta (o lugar) se rechaza como «ya importada».
- Hasta 3000 filas y 100 artículos por evidencia; `set_time_limit(300)`. Se guarda con `GuardadoEvidencia::guardar`
  (las mismas reglas que el formulario), en una transacción. Artículos sin publicar, sin fotos ni recojo.

## LectorTabular (todas las importaciones)

- **Separador automático mejorado:** antes sólo contaba la primera línea (también lo que estaba entre comillas). Ahora
  mira hasta 50 líneas, ignora el texto entre comillas (también con saltos de línea) y elige el candidato (`;`, `,`,
  tabulador, `|`) que aparece en la cabecera y se repite igual en las filas.
- **Codificación:** un CSV que no es UTF-8 se lee como Windows-1252 (Excel en español): la Ñ y las tildes salen bien.
  Se quita un BOM suelto en la cabecera.
- **Número real de fila** (`numeros`) y separador detectado (`separador`) en cada hoja; la cabecera es la primera fila
  con algo escrito.
- **Corrección:** las fechas y horas de un XLSX salían corridas 32 minutos (OpenSpout las arma desde 1899 en la zona
  por defecto y en America/La_Paz de 1899 regía la hora local antigua, −4:32:36). Ahora el XLSX se lee en UTC. Afectaba
  también a FECHA VENTA de los carguíos.
- `PanelImportacion` muestra los avisos (separador, columnas ignoradas) y la tabla de errores también cuando la
  importación se rechaza.

## Resultado

Pruebas: `tests/Feature/Evidencias/ImportacionEvidenciasTest.php` (7) y `tests/Feature/Importar/LectorTabularTest.php`
(10) — 238 en verde; `npm run build` OK. **No probado en el navegador.**
