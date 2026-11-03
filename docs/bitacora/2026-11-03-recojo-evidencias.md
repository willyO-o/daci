# 2026-11-03 · Evidencias: recojo del artículo por el ciudadano (D-039)

**Pedido:** el registro de evidencias no debe pedir los datos del recojo. Cuando un ciudadano recoge un artículo, se
busca el artículo y se registra el recojo en ese momento.

**Decisión del usuario:** reusar las columnas existentes, **sin cambiar el esquema** («Reusar y resumir»).

## Qué cambió

- **Formulario de evidencia:** se quitan «Funcionario que lo recogió» y «Fecha de recepción». El guardado ya no escribe
  `funcionario_recoge` ni `fecha_recepcion` (si llegan, se ignoran), así editar una evidencia conserva el recojo.
- **Registrar recojo** (detalle de la evidencia, botón por artículo; modal `ModalRecojo`): nombre y CI (obligatorios),
  celular, fecha (no futura ni anterior a la evidencia), funcionario que entrega, observaciones y acta de entrega
  (PDF o imagen, documento interno). Ruta `evidencias.recojo.store`, permiso nuevo `evidencias.recojo`.
- **Cómo se guarda (sin columnas nuevas):**
  - `funcionario_recoge` = `NOMBRE · CI … · CEL …` (máx. 200).
  - `fecha_recepcion` = fecha del recojo (sin hora). **Un artículo con `fecha_recepcion` está RECOGIDO**
    (`EvidenciaArticulo::recogido`).
  - El funcionario que entrega y las observaciones se agregan a `observaciones` del artículo:
    `RECOJO (dd/mm/aaaa): ENTREGÓ … . …`.
  - El acta va a `evidencia_archivo` con tipo nuevo `ACTA_ENTREGA` (privado, pide `evidencias.documentos`).
- **Portal:** al recogerse, PUBLICADO → RETIRADO y PENDIENTE → NO_PUBLICAR (motivo «Artículo recogido por el
  ciudadano.»). Uno recogido no se puede aprobar ni volver a solicitar desde el formulario.
- No se registra dos veces ni en una evidencia ANULADA.
- **Listado:** filtro «Recojo» (con artículos por entregar / con artículos recogidos) y contador «N recogido(s)». La
  búsqueda por funcionario busca ahora sólo el funcionario responsable.

## Permisos

`evidencias.recojo` — lo crea `PermisosSeeder` / `acceso:sincronizar` (sólo agrega) y se lo da al administrador
(el superadmin tiene todo). Aplicado en la base local `felccdepureba`.

## Pendiente / a tener en cuenta

- Si alguna base ya tuviera artículos guardados con el formulario anterior (que prellenaba `fecha_recepcion` con la
  fecha de la evidencia), aparecerían como RECOGIDOS. Revisar con
  `select count(*) from evidencia_articulo where fecha_recepcion is not null` antes de desplegar.
- No hay «deshacer recojo»: una corrección se hace a mano (queda en la Auditoría de cambios).
- Sin hora del recojo (la columna es `date`).

## Resultado

Pruebas: 2 nuevas en `tests/Feature/Evidencias/EvidenciasTest.php` — 220 en verde; `npm run build` OK.
**No probado en el navegador** desde esta sesión.
