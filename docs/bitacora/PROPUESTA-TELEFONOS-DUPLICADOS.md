# Propuesta · Qué hacer con los teléfonos repetidos

> **Estado:** decidida el 2026-12-10: **opción 2**, con el tipo B comparado y corregido por el administrador.
> Programada en D-040 (`2026-12-10-telefonos-repetidos.md`).
> Desde D-039 ya **no se crean** números repetidos nuevos; esto trata los que **ya existen**.

## 1. Lo que hay que saber antes de decidir

Un «teléfono repetido» no siempre es un error. En la base hay **tres tipos**, y cada uno pide algo distinto:

| Tipo | Qué es | Ejemplo | ¿Se pierde algo al unir? |
|---|---|---|---|
| **A · Copia exacta** | Mismo número, mismo caso y mismos datos. Viene de importar el mismo CSV varias veces. | `71234567` · caso X · ENTEL, tres veces igual | **No.** Es basura: se puede unir sin riesgo. |
| **B · Mismo caso, datos distintos** | Mismo número y caso, pero cada fila dice algo diferente. | `68256175` · EAL 1 MILLON · «RESPUESTA IMEI» / «RECIBE CRÉDITO DE 72558706» | **Sí**, si no se elige bien qué dato queda. Una persona debe decidir. |
| **C · Mismo número en varios casos** | El número aparece en investigaciones distintas, cada una con sus datos. | `77576665` en EAL MILLON, CELU BEJARANO y EAL 1 MILLON | **Sí, y mucho:** la tabla `telefono` tiene **un solo caso por fila**. Al unir, el número deja de aparecer en los otros casos. Además, que un número esté en tres casos es **información de inteligencia**, no un error. |

**En la copia local** (1.555 teléfonos): 0 grupos tipo A, 1 grupo tipo B y 18 números tipo C (21 filas). Según los
usuarios, en **producción** hay muchas copias de CSV importados varias veces, es decir, tipo A. Antes de decidir
conviene medirlo con la consulta del § 5.

## 2. Opciones

### Opción 1 · No unir nada; sólo mostrar mejor
El listado agrupa por número y muestra «aparece en N casos»; el detalle lista todas sus filas. No cambia ningún dato.
- ✅ Riesgo cero. ❌ Las copias exactas (tipo A) siguen ensuciando listados, búsquedas y reportes.

### Opción 2 · Unir por tipo, con una pantalla para el administrador ⭐ recomendada
Pantalla **Mantenimiento › Teléfonos repetidos** (permiso nuevo `telefonos.unir`, sólo administrador) con tres pestañas:

| Pestaña | Qué hace |
|---|---|
| **Copias exactas (A)** | Lista los grupos y cuántas filas sobran. Botón **«Unir todas»**: muestra antes lo que hará y pide confirmación. |
| **Mismo caso, datos distintos (B)** | Un grupo a la vez, con las filas lado a lado y las diferencias resaltadas. Por cada campo, el administrador elige qué valor queda, o «juntar ambos» si cabe en la columna. Botón **«Unir»**. |
| **En varios casos (C)** | **Sólo consulta: no se unen.** Muestra en qué casos aparece cada número, con enlace a cada fila. |

**Cómo se une un grupo** (igual en A y B, todo o nada en una transacción):
1. Queda como principal la fila **más antigua**.
2. Sus campos vacíos se completan con los de las otras filas (en B, con lo que eligió el administrador).
3. Los **IMEI** de las otras filas pasan a la principal, sin repetir vínculos.
4. Las otras filas se **eliminan de forma recuperable** (`deleted_at`): no se borra nada. La auditoría de cambios
   registra quién unió, cuándo y los valores anteriores.
5. **Deshacer:** restaurar las filas eliminadas desde la auditoría, si hiciera falta.

- ✅ Limpia lo que es basura sin pedir nada al usuario, deja a una persona las decisiones con riesgo y no destruye la
  información de los números que aparecen en varios casos. Sin cambios de esquema.
- ❌ Hay que programar una pantalla nueva (tamaño medio). Los números del tipo C siguen siendo varias filas, a propósito.

### Opción 3 · Un número con varios casos (cambio de modelo)
Una tabla nueva `telefono_caso` (un teléfono → varios casos, cada uno con su persona del caso, respuesta y demás). Así
cada número queda **una sola vez** y los tipos B y C se unen sin perder nada.
- ✅ Es el modelo correcto a largo plazo. ❌ Es **una tabla nueva** (requiere autorización, como D-037/D-038), una
  migración de datos y cambios en el formulario, la importación, las búsquedas y los reportes de Teléfonos. Tamaño grande.

### Opción 4 · Comando de consola que une todo automáticamente
Como `personas:eliminar-duplicados`. ❌ **No recomendada:** en los tipos B y C perdería datos de casos sin que nadie
lo note.

## 3. Recomendación

**Opción 2 ahora**, empezando por la pestaña de **copias exactas**: resuelve la queja de los usuarios sin riesgo. La
pestaña B va en el mismo trabajo y la C es sólo de consulta. La **opción 3** queda para más adelante, si se decide que
un número debe existir una sola vez aunque esté en varios casos.

**Cómo se aplicaría en producción:** respaldo (`php artisan db:backup`) → ensayo sobre una copia de producción → revisar
el resumen de la pestaña A → unir.

## 4. Lo que hay que decidir

1. ¿Se aprueba **unir automáticamente las copias exactas** (tipo A), conservando la fila más antigua y eliminando las
   demás de forma recuperable?
2. Tipo B: ¿pantalla para **elegir campo por campo**, o basta con **listarlos** para corregirlos a mano?
3. Tipo C: ¿se **dejan como están**, que es lo recomendado, o se quiere a futuro la **opción 3** (tabla nueva)?
4. ¿Sólo el **administrador** puede unir, o también otro rol?
5. Aparte: los nombres de caso varían («EAL MILLON» / «EAL 1 MILLON» son casos distintos en la base). Si son el mismo
   caso, eso se corrige en **Casos** y algunos tipo C pasarían a ser A o B.

## 5. Medir en producción antes de decidir (sólo lectura)

```sql
-- Tipos A y B (mismo número y mismo caso) y tipo C (mismo número en varios casos)
SELECT CASE WHEN versiones = 1 THEN 'A copia exacta' ELSE 'B mismo caso, datos distintos' END tipo,
       COUNT(*) grupos, SUM(c - 1) filas_sobrantes
FROM (
  SELECT n, k, COUNT(*) c, COUNT(DISTINCT d) versiones FROM (
    SELECT REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(numero_celular,' ',''),'-',''),'.',''),'(',''),')','') n,
           UPPER(TRIM(COALESCE(caso,''))) k,
           CONCAT_WS('|', COALESCE(persona_caso,''), COALESCE(empresa,''), COALESCE(respuesta_requerimiento,''),
                     COALESCE(persona_id,''), COALESCE(informacion,''), COALESCE(callapp,''),
                     COALESCE(truecall,''), COALESCE(uninet,'')) d
    FROM telefono WHERE deleted_at IS NULL
  ) t GROUP BY n, k HAVING c > 1
) g GROUP BY tipo
UNION ALL
SELECT 'C mismo numero en varios casos', COUNT(*), SUM(casos - 1) FROM (
  SELECT REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(numero_celular,' ',''),'-',''),'.',''),'(',''),')','') n,
         COUNT(DISTINCT UPPER(TRIM(COALESCE(caso,'')))) casos
  FROM telefono WHERE deleted_at IS NULL GROUP BY n HAVING casos > 1
) x;
```

Resultado en la copia local: A = 0 · B = 1 grupo (1 fila sobrante) · C = 18 números (21 filas).
