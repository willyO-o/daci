# Propuesta · Migrar el Registro Criminal del sistema Python a DACI

> **Estado:** propuesta, nada programado ni aplicado. Fecha: 2026-12-03 (Bolivia).
> Archivos: `docs/bitacora/migracion-registro-criminal/` (CSV separados por `;`, UTF-8, se abren con Excel).

## 1. Qué se entrega

| Archivo | Para qué |
|---|---|
| `01-diccionario-campos.csv` | Todas las columnas del destino que toca el módulo (`persona`, `registro_criminal`, `fotos_registro`, `multimedia`, `caso` y las paramétricas): tipo, largo, si admite nulo, si se migra (`SI`, `AUTO`, `OPCIONAL`, `NO`), cómo se llena y su regla. |
| `02-campos-a-migrar-mapeo.csv` | **Sólo los 40 campos que se migran.** Las columnas `tabla_origen_python` y `campo_origen_python` están vacías: las llena quien conozca el sistema Python (paso 0). Es la pieza central. |
| `03-homologacion-parametricas.csv` | Equivalencias valor Python → valor de producción (división, género, estado civil, nacionalidad, tipo de foto, usuario). |
| `04-manifiesto-fotos.csv` | Formato de la lista de fotos (una fila por archivo) que guía la copia y deja constancia de cada una. |

## 2. Principios (para que sea lo más simple posible)

1. **El sistema Python no se toca.** Sólo se lee, idealmente de una **copia** (respaldo restaurado en otro servidor o
   en otra base). Sus archivos se **copian**, nunca se mueven ni se renombran. Sigue funcionando igual durante y
   después de la migración.
2. **La base de producción de DACI no cambia de esquema.** Sólo se **agregan filas** en tablas que ya existen:
   `persona`, `registro_criminal`, `fotos_registro`, `multimedia`, `caso` (si la fase 1 de casos está aplicada) y un
   usuario en `users`. No se actualiza ni se borra ninguna fila existente.
3. **Trazabilidad sin columnas nuevas:** todo lo que crea la migración queda a nombre de un **usuario técnico
   `MIGRACION_PYTHON`** (inactivo, sin rol). Con eso se sabe qué es migrado y se puede deshacer. Además, cada registro
   lleva al final de `observaciones` la nota `[MIGRADO DEL SISTEMA PYTHON · id origen X · nro. origen Y]` y se guarda
   un archivo de correspondencia `id_origen → id_destino`.
4. **Nada se pierde en silencio:** lo que no calza (texto más largo que la columna, valor sin equivalencia, foto que
   falta) va a un **informe de revisión**; el texto que no cabe se conserva en `observaciones`.
5. **Ensayo antes de producción**, igual que se hizo con casos (D-037): copia → simulación → producción.

## 3. Paso 0 · Conocer el sistema Python (sin modificarlo)

Como no se conoce su estructura, lo primero es sacar su «radiografía». Todo es de **sólo lectura**.

**a) ¿Qué es y dónde está la base?**

| Si encuentran… | Es | La configuración de la base y de las fotos está en |
|---|---|---|
| `manage.py`, `settings.py`, carpetas con `models.py` | Django | `settings.py` → `DATABASES` (base) y `MEDIA_ROOT` / `MEDIA_URL` (fotos). Los campos de foto son `ImageField`/`FileField` en `models.py`. |
| `app.py`, `from flask`, `SQLAlchemy` | Flask | `config.py` o variables `SQLALCHEMY_DATABASE_URI`, `UPLOAD_FOLDER`. |
| `main.py`, `from fastapi` | FastAPI | `.env` / `database.py`. |
| un archivo `.db` / `.sqlite3` | SQLite | el propio archivo es la base. |

**b) Sacar sólo la estructura de la base (sin datos):**

```bash
# PostgreSQL
pg_dump -s -h HOST -U USUARIO NOMBRE_BASE > estructura_python.sql
# MySQL / MariaDB
mysqldump --no-data -h HOST -u USUARIO -p NOMBRE_BASE > estructura_python.sql
# SQLite
sqlite3 archivo.db .schema > estructura_python.sql
```

**c) Por cada tabla que parezca del registro criminal** (persona, registro, antecedente, foto, división…): cantidad de
filas y valores distintos de sus catálogos (división, género, estado civil, nacionalidad, especialidad, tipo de foto).
Con eso se llena `03-homologacion-parametricas.csv` (columnas `valor_en_python` y `cantidad_en_python`).

```sql
SELECT COUNT(*) FROM <tabla_registro>;
SELECT <campo_division>, COUNT(*) FROM <tabla_registro> GROUP BY 1 ORDER BY 2 DESC;
```

**d) Fotos:** ¿se guardan como archivo (la columna tiene una ruta tipo `fotos/2023/abc.jpg`) o dentro de la base
(columna `bytea`/`BLOB`/base64)? Si son archivos:

```bash
du -sh <MEDIA_ROOT>                      # tamaño total
find <MEDIA_ROOT> -type f | wc -l        # cantidad de archivos
```

**Resultado del paso 0:** `estructura_python.sql`, la plantilla `02` con el origen llenado y la `03` con los valores
de Python. Como DACI se hizo tomando como base ese sistema, se espera que la mayoría de los campos sea 1 a 1.

## 4. Campos que se migran

El detalle está en `02-campos-a-migrar-mapeo.csv`. En resumen:

| Destino | Campos |
|---|---|
| **Persona** | nombres*, apellidos, C.I., complemento, fecha y lugar de nacimiento, género, estado civil, ocupación, nacionalidad, alias, nombre del cónyuge, domicilio, teléfono; padre, madre, grupo sanguíneo y NIT sólo si el Python los tiene. |
| **Registro criminal** | fecha de registro*, división*, nombre supuesto, alias, especialidad, edad aproximada, nombre del cónyuge, domicilio, teléfono, estatura, peso, rasgos, características particulares, hijos, modus operandi, zonas que opera, observaciones, CUD/caso, fechas de alta/baja. |
| **Fotos** | una **frontal** y una **lateral** por registro (`fotos_registro`); las demás (tatuajes, cuerpo, otro perfil) como fotos de la persona (`multimedia`, igual que las fotos que hoy se suben en Personas). |
| **No se migran** | fichas impresas (`ficha_registro`), usuarios del Python, vehículos vinculados, catálogos (se usan los de producción). |

\* obligatorio en la base. Lo calcula la migración (`AUTO`): ids, `nro_registro`, `id_persona`, `id_usuario`,
`id_caso`, rutas de las fotos.

## 5. Reglas de transformación

| Tema | Regla |
|---|---|
| **Persona que ya existe** | Se busca en producción por C.I. + complemento (igual que el formulario: `TRIM` + `COALESCE`). Si existe, se **reutiliza** y **no se modifican** sus datos. Sin C.I. → se crea una persona nueva; los duplicados se unen después con `personas:eliminar-duplicados` o desde la pantalla. |
| **Registro repetido** | Si la persona ya tiene un registro con la misma fecha de registro (y alias), no se migra: va al informe (puede haberse cargado a mano antes). |
| **Número de registro** | `nro_registro` sigue el correlativo de **producción** (máximo + 1, en orden de fecha). El número del Python queda en `observaciones`. |
| **Textos** | Sin espacios a los lados ni dobles, en MAYÚSCULAS (como guarda el formulario). |
| **Largos** | Nunca se recorta en silencio. Lo que no cabe se recorta y el texto completo va a `observaciones` (el alias, de 20, queda completo en `persona.alias`, de 255). Todo caso va al informe. |
| **Fechas** | A `AAAA-MM-DD`. Inválida o futura → nulo + informe. Sin fecha de registro → se usa la de creación del registro; sin ninguna → no se migra. |
| **Valores fijos** | Género, estado civil y tipo de foto se homologan con la `03`. Sin equivalencia → nulo + informe. |
| **Catálogos del Python sin tabla en DACI** (especialidad, delito, etc.) | Se migra el **texto** (la descripción), no el id. No se crean tablas. |
| **Tablas hijas en Python** (varios hijos, varias zonas, varios alias) | Se unen en un solo texto, uno por línea, en la columna correspondiente. |
| **Registros dados de baja en Python** | Se migran con `deleted_at` (se conservan pero no aparecen en las consultas). |
| **CUD** | Misma limpieza que `casos:migrar`; si la fase 1 de casos está en producción se llena `id_caso`. |
| **Fechas de alta** | Se conservan las del Python (`created_at`), para que el listado quede en orden cronológico. |
| **Auditoría** | La carga se hace directo en la base (como `casos:migrar`): no llena `audits` con miles de filas. La marca de lo migrado es el usuario técnico. |

## 6. Paramétricas en producción

Las que usa el registro criminal y qué hacer con cada una:

| Paramétrica | En la copia local | Propuesta |
|---|---|---|
| `division` (obligatoria) | 6 filas: ROSARIO RUIZ DEL CALLES, SIN DATOS, PROPIEDADES, CORRUPCION PUBLICA, PERSONAS, ECONOMICOS FINANCIEROS | Homologar cada división del Python con una de producción. Sin dato → **SIN DATOS**. Crear una división nueva **sólo con aprobación** (es una fila, no cambia el esquema). |
| `pais` (nacionalidad) | 246 países; la pantalla muestra el `gentilicio` | Homologar por gentilicio o nombre. **No se crean países.** Sin equivalencia → nulo. |
| `users` | 15 | No se migran usuarios. Se crea **uno** técnico: `MIGRACION_PYTHON`, inactivo, sin rol. |
| `caso` | 24 (fase 2 de casos aplicada sólo en local) | Si la fase 1 ya está en producción, se reutiliza o crea el caso; si no, sólo se llena `cud`. |
| Valores fijos (no son tablas) | género, estado civil, tipo de foto | Homologar con la `03`. |
| Especialidad | texto libre (ALLANAMIENTO, LANCERO, ROBO, MONRRERO…) | No es tabla: texto en MAYÚSCULAS. Conviene unificar escrituras (`MONRRERO` / `MONRERO`) **en la `03`, antes** de migrar. |

**Cómo conocer lo que hay en producción** (sólo lecturas, se pueden correr en cualquier momento):

```sql
SELECT id, division FROM division ORDER BY id;
SELECT id, pais, gentilicio FROM pais ORDER BY gentilicio;
SELECT especialidad, COUNT(*) FROM registro_criminal GROUP BY especialidad ORDER BY 2 DESC;
SELECT COUNT(*) registros, MAX(nro_registro) ultimo_nro FROM registro_criminal;
SELECT COUNT(*) FROM fotos_registro;
SHOW TABLES LIKE 'caso';   -- ¿está aplicada la fase 1 de casos?
```

Con esas salidas y los valores del Python se completa la `03` (columnas `id_en_produccion`, `valor_en_produccion` y
`accion`). **La `03` firmada por el responsable es la condición para empezar.** Toda división o especialidad que
quede en `REVISAR` se resuelve antes de la corrida, no durante.

## 7. Imágenes sin romper el sistema Python

```
Servidor Python (sólo lectura)          Servidor DACI
  MEDIA_ROOT/...  ── copia (rsync) ──►  storage/app/migracion-python/original/   (privado, intacto, respaldo)
                                                     │ conversión a WebP calidad 80
                                                     ▼
                                        storage/app/public/registro-criminal/img_<uuid>.webp  → fotos_registro
                                        storage/app/public/personas/<aleatorio>.<ext>          → multimedia
```

1. **Lista de fotos (manifiesto):** una consulta de lectura en la base Python genera `04-manifiesto-fotos.csv`:
   registro, tipo, ruta, nombre; luego se completan tamaño y `sha256` de cada archivo.
2. **Copia de sólo lectura** al servidor DACI, a una carpeta **privada** (fuera de `public`), conservando la estructura
   y los nombres originales:
   ```bash
   rsync -a --dry-run --bwlimit=5000 usuario@servidor-python:/ruta/MEDIA_ROOT/ /var/www/daci/storage/app/migracion-python/original/
   rsync -a           --bwlimit=5000 usuario@servidor-python:/ruta/MEDIA_ROOT/ /var/www/daci/storage/app/migracion-python/original/
   ```
   Sin `--delete` ni `--remove-source-files`: **en el origen no cambia nada**. `--bwlimit` y el horario nocturno
   evitan que el Python se ponga lento. Si se puede, copiar desde un respaldo y no desde el servidor en uso.
3. **Verificación de la copia:** misma cantidad de archivos y mismo `sha256` que el manifiesto.
4. **Conversión e inserción** (durante la migración de cada registro): la foto se convierte a WebP calidad 80 con
   nombre nuevo, exactamente como hace hoy el formulario, y se crea su fila. Si la foto falta o está dañada, el
   registro se migra igual, sin esa foto, y queda en el informe. Se corrige la orientación (fotos de celular giradas).
5. **Los originales se conservan** en la carpeta privada (no se publican) como respaldo, al menos hasta cerrar la
   verificación.
6. **Si las fotos están dentro de la base Python** (BLOB/base64): se exportan a archivos en el mismo paso 1, a la
   misma carpeta privada, y se sigue igual.

Espacio: el WebP suele pesar entre 3 y 10 veces menos que el JPG original; reservar en el servidor DACI el doble del
`du -sh` del paso 0 (originales + convertidas).

## 8. Procedimiento

| Etapa | Qué | Dónde |
|---|---|---|
| 0 | Radiografía del Python (§ 3), `02` y `03` llenadas y aprobadas. | Copia del Python |
| 1 | Ensayo completo con una copia de producción + copia del Python. Informe de revisión. | Servidor de pruebas |
| 2 | Revisión del informe con el área: se corrigen equivalencias, se repite el ensayo hasta que salga limpio. | — |
| 3 | **Fecha de corte**: desde ahí el registro criminal se carga sólo en DACI (el Python queda para consulta). | — |
| 4 | Producción: `php artisan down` → `php artisan db:backup` + copia de `storage/app/public` → migración por lotes (p. ej. 500 registros por transacción) → verificación → `php artisan up`. | Producción |
| 5 | Verificación: cantidades (Python vs. migrados vs. informe), 20 registros al azar abiertos en pantalla con sus fotos, ficha PDF de 2 o 3 registros, búsqueda por C.I. y alias. | Producción |

**Vuelta atrás** (sin restaurar toda la base): se borran las filas del usuario técnico en orden de dependencias
(`fotos_registro` → `multimedia` de las personas creadas → `registro_criminal` → `caso` → `persona`) y los archivos
listados en el manifiesto. Una persona creada por la migración que ya tenga datos cargados por usuarios (mandamiento,
teléfono…) **no se borra**: se informa. El respaldo del paso 4 es el último recurso.

**Si el Python sigue en uso después del corte:** una segunda corrida migra sólo los registros con id de origen mayor
al último migrado (está en el archivo de correspondencia). Por eso conviene que el corte sea definitivo.

## 9. Riesgos

| # | Riesgo | Cobertura |
|---|---|---|
| 1 | Estructura del Python distinta a lo esperado. | Paso 0 antes de programar nada. |
| 2 | Ralentizar o dañar el Python. | Sólo lectura, sobre copia; `rsync` sin borrar, con límite y de noche. |
| 3 | Duplicar personas o registros ya cargados a mano. | C.I. + complemento; registros repetidos al informe; unión de duplicados con lo existente. |
| 4 | Pisar el correlativo `nro_registro` de producción. | Sigue el máximo de producción; el número original queda en observaciones. |
| 5 | Textos más largos que la columna (alias de 20). | Recorte + texto completo en observaciones + informe. |
| 6 | Valores de paramétricas sin equivalencia. | `03` aprobada antes; `SIN DATOS` / nulo + informe. |
| 7 | Fotos faltantes, dañadas o giradas. | Manifiesto con `sha256`; el registro se migra igual; informe. |
| 8 | Falla a mitad de la corrida. | Lotes en transacción; volver a correr continúa (se salta lo que está en la correspondencia). |
| 9 | Arrepentirse después. | Vuelta atrás por usuario técnico + manifiesto; respaldo completo. |
| 10 | Fichas emitidas en el Python. | No se migran (documentos ya emitidos, correlativo anual propio). Si se quieren conservar, se adjuntan los PDF como archivo de la persona. |

## 10. Para decidir

1. ¿Los registros **dados de baja** en Python se migran (ocultos) o se dejan fuera?
2. ¿El **usuario original** del Python se anota en observaciones o no hace falta?
3. ¿Se puede obtener un **respaldo** de la base y de la carpeta de fotos del Python para trabajar sobre una copia?
4. ¿Hay **fecha de corte** definida (desde cuándo se registra sólo en DACI)?
5. ¿La fase 1 de **casos** estará en producción antes de esta migración? (define si se llena `id_caso`).
6. ¿Se aceptan **divisiones nuevas** si el Python tiene alguna que producción no tiene, o todas se homologan con las
   existentes?
