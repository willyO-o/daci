# 2026-12-16 · «Filtrar por» ampliado en Registro Criminal y Faltas y Contravenciones (D-043)

**Pedido:** en el listado y la consulta de Registro Criminal y de Faltas y Contravenciones, poder buscar también por
nacionalidad, modus operandi, edad en rangos, zonas de operación, características particulares, cónyuge, nombre de los
padres «y cualquier otro campo». **Mantener los filtros anteriores.**

## Qué había

- Los 12 filtros heredados (`ci`, `nombres`, `apellidos`, `alias`, `nombre_supuesto`, `celular`, `cud`, `padre`,
  `madre`, `hijos`, `conyuge`, `nacimiento`) en `Utils/registroCriminal.js`, y el mismo `match` copiado en
  `RegistroCriminalController::buscar()` y `AntecedenteController::buscar()`.
- Todo filtro era un texto: la consulta exigía 4 caracteres a cualquiera. Un filtro desconocido caía en la búsqueda
  general (en la consulta también).
- «Cónyuge» buscaba sólo en el registro, no en la persona.

## Qué se hizo (sin tocar el esquema ni agregar índices)

- `App\Support\Antecedentes\BuscadorRegistros`: **única lista blanca** de filtros para los dos módulos (las dos tablas
  tienen las mismas columnas). Los controladores la reciben por constructor; se borraron los dos `buscar()` copiados.
  Las cuatro pantallas reciben la lista en la prop `filtrosBusqueda` (con las opciones de los que son una lista).
- **Los 12 filtros anteriores siguen con el mismo valor y la misma etiqueta** (la auditoría de consultas ya los tiene
  guardados). Única diferencia: «F. de Nacimiento» se elige con un selector de fecha; se sigue enviando dd-mm-aaaa.
- **Filtros nuevos**, agrupados en el combo:

  | Grupo | Filtro | Tipo | Dónde busca |
  |---|---|---|---|
  | Persona | Edad (rango) | desde / hasta en años | edad actual por `persona.fecha_nacimiento`; sin fecha, el número inicial de `edad_aproximada` del registro («33 AÑOS» → 33) |
  | Persona | Nacionalidad | lista (países) | `persona.id_pais` → `pais.pais` exacto |
  | Persona | Género · Estado civil | lista | `persona.genero` · `persona.estado_civil` exactos |
  | Persona | Ocupación · Lugar de nacimiento | texto | `persona` |
  | Persona | Domicilio | texto | registro **y** persona |
  | Familia | Padre o madre | texto | `persona.padre` o `persona.madre` |
  | Registro | Nro. de registro | número | `nro_registro` exacto |
  | Registro | División | lista | `division.division` exacto |
  | Registro | Especialidad / delito · Modus operandi · Zonas de operación · Características particulares · Rasgos · Observaciones | texto | columnas del registro |

- «Cónyuge» ahora busca en el registro **y** en la persona (`persona.nombre_conyuge`).
- **Consulta:** el filtro tiene que existir y el valor estar completo: 4 caracteres en los de texto (como antes); en los
  demás, una opción elegida, un rango con al menos un extremo, una fecha válida o un número. Un filtro desconocido ya no
  busca en todo: no devuelve nada. La auditoría guarda el valor legible («18-30», «Perú», «MASCULINO»).
- **Listado:** sigue buscando al escribir (texto desde 3 caracteres, 900 ms después de la última tecla); una opción o
  una fecha buscan al instante. No repite la misma búsqueda.
- Frontend: `Components/RegistroCriminal/BuscadorRegistros.vue` (combo con grupos + campo que cambia con el filtro),
  `Composables/useBusquedaRegistros.js` (búsqueda al escribir de los listados), `Utils/registroCriminal.js` (validez del
  valor por tipo). Guía de la consulta actualizada.

## Notas

- La búsqueda por edad y las de texto nuevas son `LIKE`/cálculos sin índice sobre `registro_criminal`, una tabla
  chica (no es `persona` ni `ciudadano`); la de edad filtra `persona` por su clave.
- Fecha de nacimiento inexistente (31-02-1990): antes Carbon la corría al mes siguiente; ahora no da resultados.

## Pruebas

`tests/Feature/RegistroCriminal/BuscadorRegistrosTest.php` (+14): cada campo de texto nuevo, cónyuge y domicilio en
registro y persona, padre o madre, listas exactas, rango de edad con sus bordes (cumpleaños hoy / mañana) y la edad
aproximada como respaldo, los filtros anteriores, la regla de la consulta, el listado, Faltas y Contravenciones sobre
su propia tabla y las opciones que recibe la pantalla. Suite completa: 275 en verde.
