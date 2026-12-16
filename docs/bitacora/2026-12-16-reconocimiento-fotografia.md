# 2026-12-16 · Reconocimiento por fotografía (D-044)

**Pedido:** una pantalla «Reconocimiento por Fotografía» en el menú, debajo de Registro Criminal, con el modelo enviado
(fotos del sospechoso y datos básicos a la izquierda; filtros, tabla de resultados con miniaturas y paginación a la
derecha), usando los filtros de «Filtrar por» de D-043.

## Qué se hizo (sin tocar el esquema)

- **Ruta** `GET /registro-criminal/reconocimiento` (`registro-criminal.reconocimiento`): página Inertia
  `RegistroCriminal/Reconocimiento`; con `Accept: application/json`, la página de resultados.
  `POST /registro-criminal/{id}/reconocimiento` (`registro-criminal.reconocimiento.registrar`): la constancia.
- **Permiso nuevo** `registro_criminal.reconocimiento` («Reconocimiento por fotografía», módulo Registro criminal).
  Asignación inicial: administrador, técnico DACI y consultor DACI (los que ya consultaban registro criminal); el
  superadmin lo tiene siempre. **En producción: `php artisan acceso:sincronizar`.**
- **Menú:** EREBOR › «Reconocimiento por Fotografía» (`mdi-face-recognition`), debajo de Registro Criminal.
- **Filtros** (`ReconocimientoFotograficoController`):
  - «Filtrar por» de `BuscadorRegistros` (los 27 filtros; sin filtro, busca por nombre, C.I. o alias). Con texto se
    exigen 3 caracteres, como el listado.
  - Sexo (`persona.genero`) y edad aproximada por rangos rápidos (menor de 18, 18-25, 26-35, 36-45, 46-60, más de 60),
    aplicados con el mismo `BuscadorRegistros` (edad por fecha de nacimiento y, sin ella, `edad_aproximada`).
  - «Sólo con fotografía» (activado por defecto): registros con alguna fila en `fotos_registro`.
  - Todos se combinan (Y). Se aplican con «Aplicar Filtros» o Enter; un aviso indica cambios sin aplicar.
- **Tabla:** #, fotos (frontal y perfil), nombre / alias, C.I., sexo, edad («aprox.» si viene del registro),
  procedencia (lugar de nacimiento o nacionalidad) y «Ver» (el detalle de Registro Criminal, sólo con
  `registro_criminal.ver`). Paginada en el servidor con «Mostrar» 5, 10 o 20 (10 por defecto); sólo personas que
  existen (antes de paginar, así el total es exacto). Clic, Enter o flechas ↑ ↓ eligen la fila.
- **Panel «Fotografías del Sospechoso»** (`Components/RegistroCriminal/PanelSospechoso.vue`): vista frontal y de
  perfil en grande (clic = visor ampliado), C.I., nombre, alias, nombre supuesto, sexo, edad, procedencia,
  nacionalidad, estatura y peso, rasgos, señas particulares, delitos asociados (especialidades de **todos** los
  registros de la persona), modus operandi y zonas de operación. En pantallas anchas queda fijo al desplazarse.
- **«Registrar Reconocimiento»:** modal con persona que reconoce, CUD / caso y observaciones (todos opcionales). Se
  guarda en `auditar_consultas`, módulo `reconocimiento_registrado`: registro, Nro., persona, C.I., los tres datos y la
  búsqueda de la que salió (`consulta` = su identificador). La fila queda marcada «Reconocido» en la pantalla.
- **Auditoría:** cada búsqueda nueva → `reconocimiento_fotografico` (filtro, búsqueda, sexo, edad, sólo con
  fotografía, cantidad de resultados); cambiar de página o de tamaño no repite la fila; los detalles abiertos con «Ver»
  se suman a esa búsqueda. La pantalla de Auditoría de consultas muestra los criterios nuevos con nombre legible.
- **Guía paso a paso** (`guiaReconocimientoFotografico`) con el ícono de ayuda.

## Lo que no se hizo

- **Tabla propia de reconocimientos** (acta, listado, impresión): requiere crear una tabla y la regla es no tocar el
  esquema sin autorización. Hoy la constancia es consultable en Seguridad › Auditoría de consultas, filtrando por el
  módulo «Reconocimiento por fotografía registrado».
- «Tipo de delito» del modelo como lista: la especialidad es texto libre; se busca con «Filtrar por» › Especialidad /
  delito.
- Faltas y Contravenciones: no se pidió; el controlador podría extenderse igual que `AntecedenteController`.

## Archivos

- `app/Http/Controllers/ReconocimientoFotograficoController.php` (nuevo)
- `app/Models/AuditarConsultas.php` (`registrarReconocimiento()`, etiquetas de los dos módulos)
- `app/Support/Acceso/CatalogoPermisos.php`, `routes/web.php`, `resources/js/Navegacion/navegacion.js`
- `resources/js/Pages/RegistroCriminal/Reconocimiento.vue`, `resources/js/Components/RegistroCriminal/PanelSospechoso.vue` (nuevos)
- `resources/js/Utils/guias.js`, `resources/js/Pages/AuditarConsultas/Index.vue`
- Pruebas: `tests/Feature/RegistroCriminal/ReconocimientoFotograficoTest.php` (9) y la pantalla en `PaginasTest`.
  Suite: 285 pruebas.
