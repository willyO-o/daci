# 2026-12-10 · Teléfonos sin duplicados (D-039)

**Pedido:** al registrar un número o teléfono nuevo, verificar que no exista antes, para evitar duplicados.

## Qué había

| Camino | Antes |
|---|---|
| Formulario «Registrar / editar teléfono» | `Rule::unique` exacto: `7123 4567` y `71234567` pasaban como distintos; un número eliminado daba «ya está registrado» sin aparecer en el listado. |
| Importación CSV de teléfonos | `Telefono::create` por fila, sin verificar (D-015): reimportar un archivo duplicaba todo. |
| Importación CSV de IMEIs | `firstOrCreate` exacto: no veía los teléfonos eliminados (creaba otro) y un IMEI eliminado rompía la clave única y abortaba toda la importación. |
| Registro criminal / Antecedentes (campo teléfono) | `firstOrCreate` exacto, con el mismo problema de formato y de eliminados. |
| `Telefono::idTelefonoNumero` | Condición invertida (creaba un duplicado si existía y fallaba si no). Sin uso. |

En la copia local: 1.555 teléfonos, 1.533 números distintos (22 filas repetidas exactas, venidas de importaciones);
todos son sólo dígitos, sin `+591`.

## Qué se hizo (sin tocar el esquema)

- `Telefono::normalizarNumero()`: quita espacios, guiones, puntos y paréntesis, y el `+591` / `00591` / `591` delante
  de 7 u 8 dígitos. **Sólo para comparar**: el número se sigue guardando como se escribió.
- `Telefono::scopeConNumero()`: la misma comparación hecha por la base (`REPLACE` anidados, parametrizado), y
  `buscarPorNumero()` (incluye eliminados; prefiere el vigente más antiguo).
- **Formulario:** «Este número ya está registrado.» (o «… registrado como 7123-4567.» si estaba escrito distinto);
  si es de un teléfono eliminado, lo dice. Al **editar** sólo se verifica si el número cambió, para no bloquear filas
  antiguas que ya estaban repetidas.
- **Importación de teléfonos:** carga una vez el índice de números (`indicePorNumero()`) y salta los ya registrados o
  repetidos dentro del mismo archivo; cada fila saltada sale en la tabla «Errores encontrados» de la pantalla (la
  respuesta ya traía `errores`; antes siempre vacío).
- **Importación de IMEIs:** reutiliza el número aunque esté escrito distinto; un teléfono o IMEI eliminado no se recrea
  (la fila se informa) en lugar de abortar todo.
- **Registro criminal / Antecedentes:** `Telefono::vincularAPersona()` reutiliza el número existente; si fue eliminado,
  no lo recrea ni lo restaura. Sigue pasando el número a la persona del formulario (como antes; ver pendiente).
- Se borró `idTelefonoNumero` (sin uso y con el error descrito).

## No se hizo

- **No se unen ni borran los duplicados que ya existen** (pueden corresponder a casos distintos). Para verlos en
  producción (sólo lectura):

  ```sql
  SELECT REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(numero_celular,' ',''),'-',''),'.',''),'(',''),')','') n, COUNT(*) c
  FROM telefono WHERE deleted_at IS NULL GROUP BY n HAVING c > 1 ORDER BY c DESC;
  ```

- Dos usuarios guardando el mismo número en el mismo instante podrían duplicarlo: sin índice único (no se agregan
  índices) no hay forma de impedirlo del todo. Es muy poco probable.

## Pendiente con el usuario

- ¿Un número puede pertenecer a una sola persona? Hoy Registro criminal / Antecedentes lo reasignan a la persona del
  formulario sin avisar (comportamiento heredado, se conservó).

## Pruebas

+6 (`TelefonosImeisTest` 3, `ImportacionesTest` 2, `RegistroCriminalTest` 1); la existente del número repetido pasa
sin cambios. Suite completa: 224 pruebas, todas pasan.
