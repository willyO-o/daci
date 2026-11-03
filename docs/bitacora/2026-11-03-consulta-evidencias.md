# 2026-11-03 · Consulta de evidencias (D-041)

**Pedido:** módulo de consulta de evidencias, permisos sólo para el administrador, seeder de permisos actualizado y
consultas auditadas.

## Pantalla

`Consultas/Evidencias` (menú Consultas › Consultar Evidencias), igual que las otras consultas: texto (mínimo 4
caracteres), «Filtrar por», resultados que se cargan al bajar, vista cuadrícula / lista (recordada), guía con el ícono
de ayuda (`guiaConsultaEvidencias`). Busca **artículos** (lo que se consulta es «¿este celular está secuestrado?»):

| Filtro | Busca en |
|---|---|
| Todos los campos (por defecto) | todo lo de abajo |
| IMEI o número de serie | `imei_1`, `imei_2`, `numero_serie` (espacios y guiones del IMEI se ignoran) |
| CUD / Caso | `caso.codigo` de la evidencia |
| Código o N.° de acta | `evidencia.codigo`, `evidencia.numero_acta` |
| Marca, modelo o descripción | marca + modelo + color + descripción (varias palabras, en orden) |
| Quien lo recogió | `funcionario_recoge` (nombre o CI del recojo) |
| Funcionario responsable · Lugar | de la evidencia (lugar y detalle) |

Más el estado de **recojo** (por entregar / recogidos). Lista blanca de filtros; `%` y `_` escritos se buscan como
texto (no devuelven todo). Las evidencias eliminadas no aparecen. Tarjeta `TarjetaArticuloConsulta` (foto, IMEI/serie,
recojo, publicación, evidencia, CUD, lugar y fecha); detalle en modal `DetalleArticuloConsulta` (artículo, recojo,
coincidencias del IMEI en otras evidencias y en la tabla de IMEIs, archivos, datos de la evidencia y «Abrir evidencia»
para quien tiene `evidencias.ver`).

## Auditoría

- Cada búsqueda nueva (otro texto, filtro o recojo) → `auditar_consultas` módulo **`consulta_evidencias`** con su
  identificador, criterios (`tipo_filtro`, `busqueda`, `estado_recojo`) y cantidad de resultados. Las páginas
  siguientes no se vuelven a registrar. `AuditarConsultas::registrar()` acepta criterios extra.
- Cada detalle abierto se suma a esa consulta (`ids_accedidos`, `EvidenciaArticulo`); sin consulta, queda como
  **`detalle_articulo_evidencia`**. La pantalla de auditoría lo describe («TIPO · MARCA MODELO · IMEI … — evidencia X»)
  con enlace a la evidencia (`AccesosConsultados`).

## Permisos

`consultas.evidencias` en el catálogo (módulo Consultas). Lo recibe sólo el administrador (`permisosDe('evidencias')`
suma la consulta del módulo); el superadmin tiene todo. `PermisosSeeder` / `acceso:sincronizar` lo crean (sólo
agregan); aplicado en `felccdepureba`. Las fotos de la consulta se sirven por `evidencias.archivos.show`, que ahora
pide `evidencias.ver` **o** `consultas.evidencias`; los documentos internos siguen pidiendo `evidencias.documentos`.

## Código

- `ConsultaEvidenciaController` (`index`: página o JSON; `show`: detalle JSON). Rutas `consultas.evidencias` y
  `consultas.evidencias.show`.
- Las coincidencias de IMEI / serie pasaron de `EvidenciaController` a `CoincidenciasEvidencia::de()` (las usan el
  detalle de la evidencia y la consulta).

## Resultado

Pruebas: `tests/Feature/Evidencias/ConsultaEvidenciasTest.php` (5) — 243 en verde; `npm run build` OK.
**No probado en el navegador.**
