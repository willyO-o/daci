# Estado actual

> Foto del presente. Se reescribe al cerrar cada ronda. Última actualización: 2026-11-02 (Bolivia).

## Resumen

**Toda la funcionalidad de FELCC está migrada a DACI** (ver `MATRIZ-PARIDAD.md`). La base `felcc1` sólo cambió en
roles y permisos (migración reversible aplicada). 96 pruebas automáticas en verde y prueba de humo de solo lectura
contra los datos reales sin errores. Revisión de bugs del 2026-10-22: 10 correcciones (D-017); las fotos se ven en FsLightbox como antes.
2026-10-23: `users.role_id` en espejo del rol de Spatie y migración de roles que se detiene o se deshace sola ante datos
inesperados (D-018). 100 pruebas en verde.
2026-10-24: segunda verificación de paridad; se agregaron el panel «Personalizar tema», «volver arriba», la pantalla de
carga y las páginas de error de la plantilla (D-019). 103 pruebas en verde.
2026-10-26: `PermisosSeeder` para actualizar permisos cada vez que se agregan, sin afectar el resto de la base (D-020).
2026-10-26: botón «Estado de ejecución» en Consultas › Mandamientos, permiso `mandamientos.estado` (D-021).
2026-10-26: páginas «Registrar Persona / Teléfono / IMEI / Vehículo» con el permiso «Registrar» y tarjetas de
registro rápido en el Dashboard (D-022).
2026-10-26: módulo **Faltas y Contravenciones**, igual a Registro Criminal, con sus propias tablas (sólo tablas
nuevas) y permisos (D-023).
2026-10-27: rol `pol_110` (consulta mandamientos y registra personas, teléfonos, IMEIs y vehículos sin ver los
listados) con `RolesSeeder` (D-024).
2026-10-27: rol `conciliacion_ciudadana`; Faltas y Contravenciones sólo para él y los administradores (D-025).
2026-10-27: al editar un registro se pueden actualizar estado civil y ocupación de la persona (D-026).
2026-10-27: al registrar se busca la persona por C.I. + complemento con COALESCE y se avisa si existe (D-027). 161 pruebas.
2026-10-27: pantalla «Cargando…» con el logo al navegar entre páginas (D-028).
2026-10-27: guía paso a paso (driver.js) con el ícono de ayuda en las tres consultas: Mandamientos, Registro Criminal y
Faltas y Contravenciones (D-029).
2026-10-27: guía resumida (ícono de ayuda) en todos los formularios de registro, usuarios y roles (D-030).
2026-10-27: buscadores sin botón esperan 900 ms desde la última tecla antes de consultar (D-031).
2026-10-27: la ficha de registro usa el texto estándar si la base no tiene plantilla (D-032).
2026-10-27: pantalla «Plantilla de la Ficha» para editar el texto de la ficha, con vista previa (D-033).
2026-10-27: la Auditoría de consultas registra búsquedas, detalles abiertos y exportaciones de todos los módulos
(D-034).
2026-10-27: sin «¿Olvidó su contraseña?»: la restablece el administrador (D-035). 177 pruebas.
2026-10-27: revisión final y ensayo del despliegue sobre una copia en estado de producción: sólo cambian roles y
permisos y se agregan las tablas de Faltas y Contravenciones; la vuelta atrás deja la base idéntica (D-036).
2026-11-01: **casos** (D-037, `PROPUESTA-CASOS.md`): tabla `caso` + `id_caso` en 5 tablas (fase 1), `casos:migrar`
(fase 2) y eliminación posterior de las columnas de texto con respaldo (fase 4, aparte). Ensayado en una copia de
`felcc1`; **no aplicado en ninguna base**.

> **Producción es otra base** (más información que la local). No se borra nada; sólo se tocan roles, permisos y sus
> controles. Su estado de migraciones se verifica allí antes de desplegar.

2026-11-02: módulo **Evidencias** (D-038): 4 tablas nuevas, publicación individual revisada, archivos privados,
permisos sólo del administrador. Ensayado en una copia de `felcc1`; **no aplicado en ninguna base**.
2026-11-03: Evidencias — el recojo por el ciudadano sale del registro y se registra después desde el detalle
(«Registrar recojo», permiso `evidencias.recojo`), sin cambiar el esquema (D-039). 220 pruebas. Guía paso a paso en el formulario de evidencia. Funcionario responsable opcional.
2026-11-03: **importación masiva de evidencias** (D-040, «todo o nada», permiso `importar.evidencias`) y separador
y codificación del CSV automáticos en todas las importaciones; corregido el desfase de 32 min en fechas de XLSX. 238 pruebas.
2026-11-03: **Consulta de evidencias** (D-041): artículos por IMEI, serie, CUD, código, descripción o recojo;
auditada (`consulta_evidencias`, `detalle_articulo_evidencia`); permiso `consultas.evidencias` sólo del administrador. 243 pruebas.
2026-11-03: Reportes › **Vehículos** (D-042): placa, personas por tipo (RUAT, BSISA, SOAT, ANH, ITB), CUD,
carguíos e inspecciones; reimportable. 245 pruebas.

2026-12-03: **propuesta** de migración del Registro Criminal desde el sistema Python
(`PROPUESTA-MIGRACION-REGISTRO-CRIMINAL.md` + CSV en `migracion-registro-criminal/`). Sólo documentación.

2026-12-10: **teléfonos sin duplicados** (D-039): el formulario, las importaciones de teléfonos e IMEIs y el teléfono
de Registro criminal / Antecedentes verifican el número antes de crearlo, aunque esté escrito distinto
(`7123 4567`, `+591 71234567`). Los duplicados que ya existen no se tocan. 224 pruebas.

2026-12-10: **Teléfonos repetidos** (D-040, opción 2 de `PROPUESTA-TELEFONOS-DUPLICADOS.md`): pantalla para que el
administrador una las copias y compare y corrija los grupos con datos distintos; el mismo número en varios casos sólo
se muestra. Permiso nuevo `telefonos.unir` (en producción: `php artisan acceso:sincronizar`). En Teléfonos se pueden
seleccionar varios y eliminarlos juntos (`telefonos.eliminar`). Las tres pantallas tienen guía paso a paso. 234 pruebas.

2026-12-16: **«Filtrar por» ampliado** en el listado y la consulta de Registro Criminal y de Faltas y Contravenciones
(D-043): se mantienen los 12 filtros anteriores y se suman edad por rango, nacionalidad, género, estado civil,
ocupación, lugar de nacimiento, domicilio, padre o madre, Nro. de registro, división, especialidad, modus operandi,
zonas de operación, características particulares, rasgos y observaciones. Una sola lista blanca
(`BuscadorRegistros`) para los dos módulos. Sin cambios de esquema ni de permisos. 275 pruebas.

2026-12-16: **Reconocimiento por fotografía** (D-044), en el menú EREBOR debajo de Registro Criminal: tabla de
registros con sus fotos frontal y de perfil, filtrada con el mismo «Filtrar por» más sexo, edad y «sólo con
fotografía»; panel con las fotos en grande y las señas, y «Registrar Reconocimiento» (quién reconoce, CUD,
observaciones). Sin tabla nueva: búsquedas y reconocimientos quedan en la Auditoría de consultas. Permiso nuevo
`registro_criminal.reconocimiento` (administrador, técnico DACI y consultor DACI; en producción:
`php artisan acceso:sincronizar`). 285 pruebas.

## Módulos

| Módulo | Estado |
|---|---|
| Acceso (login, usuario inactivo; la contraseña la restablece el administrador) | ✅ |
| Layout Velzon persistente, menú por permisos, modo oscuro | ✅ |
| Usuarios · Roles y permisos dinámicos (nuevo) · Perfil | ✅ |
| Dashboard | ✅ |
| Personas | ✅ |
| Mandamientos · Registrar · Consulta auditada · Vista por código | ✅ |
| Registro criminal · Consulta auditada · Vista por código · Ficha + PDF | ✅ |
| Faltas y Contravenciones (nuevo: mismo funcionamiento que Registro criminal) | ✅ (migrado en local; falta prueba manual y producción) |
| Teléfonos · IMEIs · Vehículos (carguíos, ITV) | ✅ |
| Importaciones (mandamientos, personas, teléfonos, IMEIs, vehículos, carguíos, ITV) | ✅ |
| Reportes CSV | ✅ |
| Auditoría de consultas · Auditoría de cambios | ✅ |
| Respaldo diario, verificación, eliminar duplicados (consola) | ✅ |

## Pendiente / a decidir con el usuario

1. **Prueba manual en el navegador** de cada pantalla (no se pudo abrir un navegador desde esta sesión). Arrancar con
   `composer run dev` o `php artisan serve` + `npm run dev` y entrar con un usuario superadmin.
2. ~~Importación de teléfonos: ¿debe actualizar un número existente?~~ Ahora salta los ya registrados y los informa
   (D-039). Los repetidos que ya existen se unen desde Teléfonos › Teléfonos repetidos (D-040). Queda decidir: ¿un
   número puede ser de una sola persona? (Registro criminal lo reasigna sin avisar).
3. Reportes PDF y filtros: el anterior los anunciaba pero no existían. ¿Se implementan?
4. Validar con usuarios reales los permisos de los roles base (traducción en la migración de roles).
5. Despliegue: seguir `DESPLIEGUE.md` (ZIP sin `vendor/` ni `node_modules/` + `build/` aparte; el servidor descarga dependencias con `composer install --no-dev`; sin git; **PHP 8.3+**). **Antes**, `php artisan migrate:status` en producción: si hay migraciones de
   FELCC pendientes (la copia local no tenía `create_audits_table` ni `remove_unique_from_ci_in_persona_table`),
   decidir con el usuario. Sin la tabla `audits`, DACI no puede guardar.
6. `.env` local: apunta a `felcc` (no `felcc1`) y `APP_NAME=Laravel`.
7. ~~Páginas de error propias~~ — hechas el 2026-10-24 (D-019).
8. ¿Layouts horizontal y de dos columnas en «Personalizar tema»? (D-019).
9. Login «propuesta 5»: confirmar el nombre de la sigla DACI («Dirección de Análisis de Información Criminal» en la propuesta vs. «Departamento de Análisis Criminal e Inteligencia» en la ficha).
10. **Casos (D-037):** responder `PROPUESTA-CASOS.md` § 8; desplegar fases 1–2 (`DESPLIEGUE.md` § E); programar la
    fase 3; la fase 4 sólo semanas después.

## Pruebas

`php artisan test` corre sobre **`felcc_pruebas`** (MariaDB; un candado impide usar `felcc1`).

## Cómo retomar

Leer este archivo, `PLAN-MIGRACION.md`, `DECISIONES.md` y las skills `.claude/skills/{convenciones-base-datos,
felcc-frontend-vue,felcc-permisos}`.
