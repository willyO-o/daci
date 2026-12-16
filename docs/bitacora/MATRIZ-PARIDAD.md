# Matriz de paridad FELCC → DACI

Cada ruta del sistema anterior (`felcc/routes/web.php`) con su equivalente en DACI. Las URL y los nombres de ruta se
conservaron para que los enlaces guardados sigan funcionando.

Leyenda: ✅ migrado igual · 🔧 migrado con corrección · ➖ no se migra (con motivo).

## Acceso y general

| Ruta anterior | Nombre | DACI | Permiso | Estado |
|---|---|---|---|---|
| `GET /` | — | redirige a `/login` | — | ✅ |
| `GET /login`, `POST /login`, `POST /logout` | `login`, `logout` | Breeze + `Auth/Login.vue` | — | 🔧 rechaza usuarios inactivos en el login (D-008) |
| `password/*` (reset, email, confirm) | `password.*` | Sólo `confirm-password`; recuperar contraseña quitado: la restablece el administrador en Usuarios | — | 🔧 D-035 |
| `GET /home` | `home` | redirige a `dashboard` | sesión | ✅ |
| `GET /dashboard` | `dashboard` | `Dashboard/Index` | sesión | 🔧 enlaces y «Nuevo Mandamiento» sólo si hay permiso |
| `GET /perfil`, `POST /perfil/password` | `perfil`, `perfil.password` | `Perfil/Index` | sesión | ✅ |
| `GET /velzon/{file}` | — | — | — | ➖ páginas de demostración de la plantilla |
| `GET /eliminar-duplicados` | `eliminar-duplicados.index` | comando `php artisan personas:eliminar-duplicados` | consola | 🔧 ya no es una URL web (D-012) |

## Seguridad

| Ruta anterior | Nombre | DACI | Permiso | Estado |
|---|---|---|---|---|
| `GET /usuarios` | `usuarios.index` | `Usuarios/Index` | `usuarios.listar` | ✅ |
| `POST /usuarios`, `PUT /usuarios/{id}`, `DELETE /usuarios/{id}` | `usuarios.store/update/destroy` | modal del listado | `usuarios.crear/editar/eliminar` | ✅ |
| `POST /usuarios/{id}/toggle-status` | `usuarios.toggle-status` | botón del listado | `usuarios.activar` | ✅ |
| `GET /usuarios/create`, `/{id}/edit`, `/{id}` | — | (el modal ya trae los datos) | — | ➖ no hacen falta |
| — | `roles.*` | `Roles/Index` (nuevo: roles dinámicos) | `roles.listar`, `roles.gestionar` | ✅ nuevo |
| `GET /auditar-consultas` + `/{id}` + `/filtros/modulos`, `/filtros/roles` | `auditar-consultas.*` | `AuditarConsultas/Index` (los filtros llegan como props) | `auditoria.consultas` | 🔧 accesos sin HTML crudo (D-013) |
| `GET /auditorias` + `/{id}` + `-filtros/modelos`, `-filtros/eventos` | `auditorias.*` | `Auditorias/Index` | `auditoria.cambios` | ✅ |

## Mandamientos y consultas

| Ruta anterior | Nombre | DACI | Permiso | Estado |
|---|---|---|---|---|
| `GET /mandamientos` (vista + AJAX) | `mandamientos.index` | `Mandamientos/Index` (scroll infinito, grid/lista) | `mandamientos.listar` | ✅ |
| `GET /mandamientos/create` | `mandamientos.create` | `Mandamientos/Registrar` | `mandamientos.crear` | ✅ |
| `POST /mandamientos` | `mandamientos.store` | JSON | `mandamientos.crear` | ✅ |
| `GET /mandamientos/{id}` | `mandamientos.show` | JSON para el modal | `mandamientos.ver` | ✅ |
| `GET /mandamientos/{id}/edit` | `mandamientos.edit` | (la tarjeta ya trae los datos) | — | ➖ |
| `PUT /mandamientos/{id}`, `DELETE` | `mandamientos.update/destroy` | JSON | `mandamientos.editar/eliminar` | ✅ |
| `GET /mandamiento/{codigo}` | `mandamientos.showByCodigo` | `Mandamientos/Ver` | `mandamientos.ver` | ✅ |
| `GET /consultas/mandamientos` | `consultas.mandamientos` | `Consultas/Mandamientos` | `consultas.mandamientos` | 🔧 filtro «encargado» corregido (decía «encargardo») |
| — | `consultas.mandamientos.estado` | `PATCH /consultas/mandamientos/{id}/estado` · modal `ModalEstadoMandamiento` | `consultas.mandamientos` + `mandamientos.estado` | nuevo (D-021) |
| `GET /consultas/registro-criminal` | `consultas.registro-criminal` | `Consultas/RegistroCriminal` | `consultas.registro_criminal` | ✅ 🔧 «Filtrar por»: los 12 filtros anteriores + 15 nuevos (edad por rango, nacionalidad, modus operandi, zonas…) (D-043) |
| `resource tipos-mandamientos`, `juzgados`, `delitos`, `paises`, `divisiones` (index + store) | `*.index`, `*.store` | JSON (los demás métodos estaban vacíos) | listar: sesión; alta: permiso del módulo que la usa | 🔧 alta protegida |
| `DELETE /multimedia/{id}` | `multimedia.destroy` | JSON | `personas/mandamientos/vehiculos.editar` | 🔧 antes sin control |

## EREBOR

| Ruta anterior | Nombre | DACI | Permiso | Estado |
|---|---|---|---|---|
| `resource personas` (index, store, show, update, destroy) | `personas.*` | `Personas/Index` + modales, `Personas/Ver` | `personas.listar/crear/ver/editar/eliminar` | 🔧 filtro CI agrupado; migración fallida ya no borra (D-011) |
| `PATCH /personas/{id}` sólo con `url_documento` | (dentro de update) | `PATCH /personas/{id}/documento` `personas.documento` | `personas.editar` | ✅ |
| `GET /personas/{id}/delete-modal` | `personas.showDeleteModal` | JSON | `personas.eliminar` | ✅ |
| `POST /personas-restore/{id}` | `personas.restore` | Inertia | `personas.restaurar` | ✅ |
| `GET /personas-search`, `GET /personas-check-ci` | `personas.search`, `personas.check-ci` | JSON | sesión | ✅ |
| `resource registro-criminal` | `registro-criminal.*` | `RegistroCriminal/Index`, `Formulario`, modal | `registro_criminal.*` | ✅ |
| `GET /registro/{codigo}` | `registro-criminal.showByCodigo` | `RegistroCriminal/Ver` | `registro_criminal.ver` | ✅ |
| — | `registro-criminal.reconocimiento` (+ `POST …/{id}/reconocimiento` `.registrar`) | `RegistroCriminal/Reconocimiento` | `registro_criminal.reconocimiento` | nuevo (D-044) |
| `GET /registro-vista-previa/{id}` | `registro.vista-previa` | JSON + `FichaRegistro.vue` | `registro_criminal.ficha` | 🔧 la división ya no sale vacía |
| `POST /ficha-registro`, `GET /ficha-registro/pdf/{codigo}` | `ficha-registro.store/pdf` | JSON / PDF | `registro_criminal.ficha` | 🔧 texto sin restos de HTML |
| `resource telefonos` | `telefonos.*` | `Telefonos/Index` | `telefonos.*` | 🔧 número repetido detectado aunque esté escrito distinto (D-039) |
| `POST /telefonos/{id}/vincular-persona` | `telefonos.vincular-persona` | Inertia | `telefonos.editar` | ✅ |
| `POST /telefonos/{id}/agregar-imei` | `telefonos.agregar-imei` | — | — | ➖ código muerto: columna `imeis_asociados` inexistente, botón oculto |
| `GET /telefonos-imeis-search` | `imeis.telefonos-search` | JSON (máx. 30) | `imeis.listar|crear|editar` | 🔧 acotado |
| `resource imeis`, `POST /imeis-vincular-telefono/{id}` | `imeis.*` | `Imeis/Index` | `imeis.*` | ✅ |
| `resource vehiculos` | `vehiculos.*` | `Vehiculos/Index` + `DetalleVehiculo` | `vehiculos.*` | 🔧 el caso de la persona se guarda; fotos no se pisan (D-014) |
| `POST /vehiculos/{id}/vincular-persona`, `DELETE …/desvincular-persona/{persona}` | `vehiculos.vincular/desvincular-persona` | Inertia | `vehiculos.vincular` | ✅ |

## Registro directo (nuevo, 2026-10-26)

| Anterior | Nombre | DACI | Permiso | Estado |
|---|---|---|---|---|
| — | `personas.create` | `Personas/Registrar` (`FormularioPersona`) | `personas.crear` | nuevo (D-022) |
| — | `telefonos.create` | `Telefonos/Registrar` (`FormularioTelefono`) | `telefonos.crear` | nuevo (D-022) |
| — | `imeis.create` | `Imeis/Registrar` (`FormularioImei`) | `imeis.crear` | nuevo (D-022) |
| — | `telefonos.repetidos.*` | `Telefonos/Repetidos` (`ModalUnirTelefonos`) | `telefonos.unir` | nuevo (D-040) |
| — | `telefonos.destroy-many` | `Telefonos/Index` (selección múltiple) | `telefonos.eliminar` | nuevo (D-040) |
| — | `vehiculos.create` | `Vehiculos/Registrar` (`FormularioVehiculo`) | `vehiculos.crear` | nuevo (D-022) |
| Botón «Nuevo Mandamiento» del dashboard | Tarjetas «Registro rápido» (mandamiento, persona, teléfono, IMEI, vehículo) | `*.crear` | 🔧 una tarjeta por módulo |

## Faltas y Contravenciones (nuevo, 2026-10-26)

| Registro Criminal | Faltas y Contravenciones | Permiso | Estado |
|---|---|---|---|
| `registro-criminal.index/create/store/show/edit/update/destroy` | `faltas-contravenciones.*` (mismas acciones) | `faltas_contravenciones.listar…eliminar` | nuevo (D-023) |
| `registro-criminal.showByCodigo` (`/registro/{codigo}`) | `faltas-contravenciones.showByCodigo` (`/faltas-contravenciones/codigo/{codigo}`) | `faltas_contravenciones.ver` | nuevo |
| `registro.vista-previa`, `ficha-registro.store`, `ficha-registro.pdf` | `faltas-contravenciones.vista-previa`, `.ficha.store`, `.ficha.pdf` | `faltas_contravenciones.ficha` | nuevo |
| `consultas.registro-criminal` (auditada `consulta_registros`) | `consultas.faltas-contravenciones` (auditada `consulta_faltas_contravenciones`) | `consultas.faltas_contravenciones` | nuevo |
| «Filtrar por» del listado y la consulta (`BuscadorRegistros`) | los mismos filtros, sobre `falta_contravencion` | — | 🔧 ampliado (D-043) |

## Importaciones y reportes

| Ruta anterior | Nombre | DACI | Permiso | Estado |
|---|---|---|---|---|
| `GET/POST /mandamientos/importar` | `importar.mandamientos.*` | `Importar/Mandamientos` | `importar.mandamientos` | ✅ |
| `GET/POST /personas/importar`, `GET …/plantilla` | `personas.importar.*` | `Importar/Personas` (oculto en el menú, como antes) | `importar.personas` | 🔧 detecta el delimitador |
| `GET/POST /telefonos/importar`, `POST /imeis/importar` | `telefonos.importar.*`, `imeis.importar.store` | `Importar/Telefonos` (pestañas) | `importar.telefonos` | 🔧 ignora filas sin número; salta e informa números ya registrados (D-039) |
| `GET/POST /vehiculos/importar`, `POST …/carguios/importar`, `POST …/inspecciones/importar` | `vehiculos.*.importar.*` | `Importar/Vehiculos` (pestañas) | `importar.vehiculos` | ✅ |
| (nuevo) `GET/POST /evidencias/importar`, `GET …/plantilla` | `evidencias.importar.*` | `Importar/Evidencias` | `importar.evidencias` | ✅ D-040 |
| (nuevo) Reporte de vehículos | `reportes.exportar?tipo=vehiculos` | `Reportes/Index` (tarjeta Vehículos) | `reportes.exportar` | ✅ D-042 |
| Todas: separador del CSV por la primera línea | Separador y codificación automáticos (varias líneas, sin contar lo que va entre comillas; Windows-1252) | — | 🔧 D-040 |
| `GET /reportes` | `reportes.index` | `Reportes/Index` | `reportes.exportar` | 🔧 sólo muestra lo que funciona (CSV) |
| `GET /reportes/exportar` | `reportes.exportar` | CSV en streaming | `reportes.exportar` | 🔧 «Registro criminal» y «Personas» fallaban en el anterior |
| `GET /reportes/formulario/{tipo}` | `reportes.formulario` | — | — | ➖ sin enlace y sin filtros implementados en el anterior |

## Comandos

| Anterior | DACI | Estado |
|---|---|---|
| `db:backup` (programado 00:00) | igual, en `routes/console.php` | ✅ |
| `backup:verify` | igual | ✅ |
| — | `acceso:sincronizar` | nuevo |
| — | `PermisosSeeder` (`db:seed --class=PermisosSeeder`; `acceso:sincronizar` lo llama) | nuevo (2026-10-26): sólo agrega |
| — | `personas:eliminar-duplicados` | 🔧 reemplaza la URL |

## Comportamientos de pantalla revisados (2026-10-22 23:15)

| Anterior | DACI | Estado |
|---|---|---|
| Clic en la foto de una tarjeta (registro criminal, mandamientos, consultas) → FsLightbox 3.4.0-2 | `VisorImagenes` sobre la misma librería y versión | ✅ misma apariencia |
| Eliminar completo una persona / eliminar un registro criminal | `personas.destroy` · `registro-criminal.destroy` | 🔧 ya no fallan por claves foráneas (D-017) |
| Editar vehículo / IMEI | `vehiculos.update` · `imeis.update` | 🔧 conservan vínculos con personas / teléfonos eliminados (D-017) |

## Roles en la base (2026-10-23 11:05)

| Anterior | DACI | Estado |
|---|---|---|
| `users.role_id` → `roles` | Spatie (`model_has_roles`) + `users.role_id` → `roles_legado` en espejo (`User::asignarRol`) | 🔧 rollback a FELCC conserva el rol (D-019) |
| — | `acceso:sincronizar` repara `users.role_id` | nuevo |

## Layout (verificado 2026-10-24)

| Anterior | DACI | Estado |
|---|---|---|
| Theme Customizer de Velzon (engranaje) | `AppCustomizer` | 🔧 todos los ajustes salvo layout horizontal / dos columnas |
| Botón volver arriba · preloader | `BotonVolverArriba` · `#preloader` | ✅ |
| `errors/404.blade.php` | `Errores/Error` (403/404/419/500/503) | ✅ |
| Barra superior: pantalla completa, modo oscuro, usuario, perfil, salir | `AppTopbar` | ✅ (buscador móvil y notificaciones eran restos de la plantilla) |
| Login Velzon (fondo de partículas) | `AuthLayout` «propuesta 5» (foto del Palacio, tarjeta de vidrio) | 🔧 rediseño pedido; misma funcionalidad |

## Cambios de comportamiento (2026-10-27)

| Anterior | DACI | Estado |
|---|---|---|
| Editar registro criminal: los datos personales no se guardaban | Estado civil y ocupación se guardan en la persona; el resto, en Personas | 🔧 D-026 (también en Faltas y Contravenciones) |
| Registro criminal: «Filtrar por» con 12 filtros de texto; «Cónyuge» sólo en el registro | 12 anteriores + 15 nuevos (texto, lista, rango de edad, fecha); «Cónyuge» y «Domicilio» también en la persona; consulta con filtro desconocido ya no busca en todo | 🔧 D-043 (2026-12-16, también en Faltas y Contravenciones) |

## Evidencias (nuevo, sin equivalente anterior)

| Pantalla / acción | DACI | Permiso | Estado |
|---|---|---|---|
| Registrar artículo: funcionario que recogió y fecha de recepción | Quitados del formulario (2026-11-03) | `evidencias.crear` / `editar` | 🔧 D-039 |
| Registrar el recojo por el ciudadano | Detalle › «Registrar recojo» (nombre, CI, celular, fecha, funcionario, observaciones, acta) | `evidencias.recojo` | ✅ D-039 |
| Filtrar por recojo | Listado › «Recojo» (por entregar / recogidos) | `evidencias.listar` | ✅ D-039 |
| Guía del formulario de registro | Formulario › ícono de ayuda (`guiaFormularioEvidencia`) | `evidencias.crear` / `editar` | ✅ |
| Importación masiva | Importar › Importar Evidencias (CSV/XLSX, una fila por artículo, todo o nada) | `importar.evidencias` | ✅ D-040 |
| Consulta (auditada) | Consultas › Consultar Evidencias (artículos por IMEI, serie, CUD, código, descripción, recojo) | `consultas.evidencias` | ✅ D-041 |
