# 2026-12-10 · Pantalla «Teléfonos repetidos» (D-040)

**Pedido:** con la propuesta `PROPUESTA-TELEFONOS-DUPLICADOS.md`, el usuario eligió la **opción 2**: el administrador
compara las filas repetidas y corrige antes de unirlas.

## Qué se hizo (sin tocar el esquema)

**Pantalla Teléfonos › Teléfonos repetidos** (`telefonos.repetidos.index`, permiso nuevo **`telefonos.unir`**, que al
crearse se da sólo al administrador; el superadmin tiene todo). También se llega con el botón «Repetidos» del listado
de Teléfonos. Tres pestañas, con su cantidad:

| Pestaña | Grupo | Acción |
|---|---|---|
| Copias sin conflicto | mismo número y caso; ningún campo tiene dos valores distintos | «Revisar y unir» una a una, o **«Unir todas las copias»** (hasta 200 grupos por pulsación; avisa cuántos quedan) |
| Con datos distintos | mismo número y caso; algún campo dice cosas distintas | **«Comparar y unir»**: las filas lado a lado, los campos distintos resaltados; por campo se hace clic en el valor de una fila o se escribe el correcto |
| En varios casos | el mismo número en casos distintos | sólo consulta, con enlace a sus filas. **No se unen**: `telefono` tiene un caso por fila |

- **Grupo** = filas vigentes con el mismo número normalizado (sin espacios, guiones, puntos, paréntesis ni `+591`) y el
  mismo caso (`id_caso`; sin él, el texto `caso` sin espacios ni mayúsculas).
- **Unir** (todo o nada, con bloqueo de las filas): queda la fila **más antigua** con los valores elegidos; recibe los
  IMEI de las demás (sin repetir); las demás se eliminan **de forma recuperable**. Los vínculos IMEI de las filas
  eliminadas se conservan, así que al restaurar una vuelve con los suyos. Todo queda en la Auditoría de cambios.
- El número final sólo puede cambiar de formato, no ser otro número. La persona vinculada se elige entre las de las
  filas (o ninguna). Si el grupo cambió desde que se abrió (otra fila nueva o eliminada), no se une y pide reabrirlo.
- «Unir todas» vuelve a comprobar cada grupo en PHP; si encuentra diferencias que la base pasó por alto, no lo toca y
  lo informa para revisarlo uno por uno.
- Las búsquedas quedan en la Auditoría de consultas («Búsqueda en Teléfonos repetidos»); abrir un grupo, como
  «Detalle de teléfono».

## Código

- `App\Support\Telefonos\TelefonosRepetidos`: grupos (SQL), resumen, conflictos, valores sugeridos y la unión.
- `TelefonoRepetidoController` + 4 rutas `telefonos.repetidos.*`; página `Telefonos/Repetidos.vue` y modal
  `Components/Telefonos/ModalUnirTelefonos.vue`; ítem de menú «Teléfonos Repetidos».
- `Telefono::sqlNumeroNormalizado()`: la normalización en SQL, que ahora usa también `scopeConNumero()`. Antes se
  comparaba contra una lista de variantes; el resultado es el mismo.
- `Telefono::REGLAS_DATOS`: la validación de los datos del teléfono, compartida por el formulario y la unión. Se quitó
  la lista de campos duplicada de `TelefonoController`.

En la copia local: 0 copias sin conflicto, 1 grupo con datos distintos y 18 números en varios casos (39 filas).

## Al desplegar

- `php artisan acceso:sincronizar` crea el permiso `telefonos.unir` y se lo da al rol administrador.
- Antes de «Unir todas» en producción: `php artisan db:backup`.
- **Fase 4 de casos** (borrar `telefono.caso`): hay que cambiar `SQL_CLAVE_CASO` y `grupos()` para que usen sólo
  `id_caso`, como el resto del código que todavía lee esa columna.

## Pruebas

`tests/Feature/Telefonos/TelefonosRepetidosTest.php` (7): clasificación con números escritos distinto, detalle,
unión con valores elegidos e IMEI, rechazos (grupo cambiado, otro número, persona ajena), «Unir todas» que no toca
los otros tipos, el mismo número en otro caso que no se une, y permiso. Suite completa: 231 pruebas, todas pasan.

## Ajustes pedidos el mismo día

- **Textos:** en la pantalla se dice «Cantidad repetidos» y «Registro #…» en lugar de «Filas» y «Fila #…»; el botón
  de la pestaña «En varios casos» es «Ver repetidos». Las claves que recibe la pantalla también cambiaron
  (`repetidos` en lugar de `filas`; el formulario de unir envía `registros`).
- **Eliminar varios a la vez** en Teléfonos (la vista que abre «Ver repetidos»): casillas por fila y «seleccionar toda
  la página» (sólo con `telefonos.eliminar`); barra con la cantidad y «Eliminar seleccionados», con confirmación que
  nombra los números. Ruta `telefonos.destroy-many` (`POST /telefonos-eliminar-seleccionados`): hasta 100 por vez,
  todo o nada; si alguno ya estaba eliminado no se elimina ninguno. Eliminación recuperable y auditada, igual que la
  individual.
- El filtro **Número** de Teléfonos también encuentra el número escrito con otro formato («71234567» encuentra
  «7123 4567»), así «Ver repetidos» muestra todos los registros del número.

Pruebas: +3 en `TelefonosImeisTest` (eliminar varios, rechazo y permiso, búsqueda normalizada). Suite: 234.

## Guías paso a paso

Botón de ayuda («¿Necesita ayuda? Ver la guía», `useTour`) en las tres partes nuevas; los pasos están en
`resources/js/Utils/guias.js` y apuntan a elementos `data-tour`:

- **Teléfonos** (`guiaListadoTelefonos`): buscar, botón «Repetidos», nuevo teléfono, casillas de selección, barra
  «Eliminar seleccionados» (si no hay nada marcado, explica cómo aparece) y acciones de cada teléfono.
- **Teléfonos repetidos** (`guiaTelefonosRepetidos`): qué es un repetido, las tres pestañas, búsqueda, «Unir todas las
  copias», la tabla de grupos y el botón de cada grupo.
- **Comparar y unir** (`guiaUnirTelefonos`, en la cabecera del modal): resumen del grupo, registro que se conserva,
  campos en conflicto, elegir un valor, valor final, IMEIs y Unir.

Los pasos de botones que el usuario no ve (por permisos o porque no hay datos) se saltan solos. Sin cambios en el
servidor.
