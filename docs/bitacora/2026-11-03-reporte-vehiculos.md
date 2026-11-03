# 2026-11-03 · Reporte de vehículos (D-042)

**Pedido:** agregar a Reportes el de vehículos, basado en los anteriores.

## Qué hace

Nueva tarjeta **Vehículos** en Reportes (mismo permiso `reportes.exportar`, misma descarga CSV en streaming con
`lazyById(500)`, misma auditoría: `exportar_reporte` con `{reporte: vehiculos}` y el total).

Columnas:

| Columna | De dónde |
|---|---|
| Nro., PLACA, CARACTERISTICAS, RESPONSABLE, CASO RELACIONADO | `vehiculo` (`descripcion` = características, como en la importación) |
| CUD | código del caso vinculado (`id_caso`, D-037) |
| RUAT / CI RUAT, BSISA, SOAT, ANH, ITB (y sus C.I.) | personas de `vehiculo_caso` por tipo; varias, separadas por « / » (el C.I. en el mismo orden); el tipo sin importar mayúsculas |
| OTRAS VINCULACIONES | tipos fuera de esa lista: «TIPO: NOMBRE (C.I. …)» |
| CARGUIOS, ULTIMO CARGUIO | conteo y fecha del último carguío (subconsultas en la base, no se cargan los carguíos) |
| INSPECCIONES, ULTIMA INSPECCION | conteo y año de la última ITV |
| FECHA REGISTRO | `vehiculo.created_at` |

Las primeras columnas son las de **Importar Vehículos**: el reporte se puede volver a importar (las placas que ya
existen no se duplican). Los vehículos eliminados no se exportan.

La pantalla de Reportes acomoda las 5 tarjetas (`row-cols`: 2, 3 o 5 por fila según el ancho).

## Resultado

Pruebas: `tests/Feature/Vehiculos/ReporteVehiculosTest.php` (2) — 245 en verde; `npm run build` OK.
**No probado en el navegador.**
