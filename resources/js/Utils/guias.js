/**
 * Pasos de las guías (`useTour`) que comparten varias pantallas. Cada paso apunta a un `data-tour="…"`; los que no
 * existen o no se ven en ese momento se saltan (o muestran `siNoExiste`).
 */

/**
 * Consulta de registros de personas: Registro Criminal y Faltas y Contravenciones (mismo formulario y tarjeta).
 *
 * @param {string} modulo nombre del módulo, p. ej. «Registro Criminal»
 */
export const guiaConsultaRegistros = (modulo) => [
    {
        titulo: `Consultar ${modulo}`,
        texto: `Desde esta pantalla busca personas registradas en ${modulo}. Cada búsqueda nueva y cada detalle que abra quedan registrados en la Auditoría de consultas.`,
    },
    {
        elemento: '[data-tour="filtro"]',
        titulo: '1. Filtrar por',
        texto: 'Elija primero en qué dato buscar. Están agrupados: Persona (C.I., nombre, alias, fecha de nacimiento, edad, nacionalidad, género, estado civil, ocupación, domicilio, celular…), Familia (padre o madre, cónyuge, hijos) y Registro (número, CUD, división, especialidad, modus operandi, zonas de operación, características particulares…).',
    },
    {
        elemento: '[data-tour="texto"]',
        titulo: '2. Qué buscar',
        texto: 'El campo cambia con el filtro. En los de texto escriba al menos 4 caracteres (puede ser sólo una parte). En nacionalidad, género, estado civil o división elija de la lista; en edad, un rango en años (desde, hasta o ambos); en fecha de nacimiento, la fecha.',
    },
    { elemento: '[data-tour="buscar"]', titulo: '3. Buscar', texto: 'Se habilita cuando eligió un filtro y completó lo que busca. También puede presionar Enter.' },
    { elemento: '[data-tour="vista"]', titulo: 'Vista', texto: 'Muestra los resultados en cuadrícula o en lista. El sistema recuerda su elección.', lado: 'left' },
    {
        elemento: '[data-tour="resultados"] [data-tour="tarjeta"]',
        titulo: 'Resultados',
        texto: 'Cada tarjeta es un registro encontrado, con su número, la persona, el C.I., el alias, la especialidad y la fecha de registro. Al bajar se cargan más.',
        lado: 'top',
        siNoExiste: {
            titulo: 'Resultados',
            texto: 'Aquí aparecerán los registros encontrados. Haga una búsqueda y vuelva a abrir la guía para conocer qué puede hacer con cada resultado.',
        },
    },
    { elemento: '[data-tour="tarjeta-ver"]', titulo: 'Ver detalles', texto: 'Abre el detalle completo: fotos de frente y perfil, datos de la persona, datos del registro y la información adicional (otros registros, mandamientos, vehículos y teléfonos).' },
    { elemento: '[data-tour="tarjeta-foto"]', titulo: 'Fotos', texto: 'Haga clic en la foto para verla ampliada, con la foto de perfil.', lado: 'right' },
    { elemento: '[data-tour="ayuda"]', titulo: 'Guía', texto: 'Puede volver a ver esta guía cuando quiera con este botón.', lado: 'left' },
];

/**
 * Consulta de evidencias: busca artículos (celulares, equipos, materiales) secuestrados o recuperados.
 *
 * @param {number} minimo caracteres mínimos para buscar
 */
/** Reconocimiento por fotografía (EREBOR › Registro Criminal). */
export const guiaReconocimientoFotografico = () => [
    {
        titulo: 'Reconocimiento por fotografía',
        texto: 'Muestre a la víctima o al testigo las fotografías de frente y de perfil de los registros y deje constancia cuando reconozca a alguien. Cada búsqueda, cada detalle abierto y cada reconocimiento quedan en la Auditoría de consultas.',
    },
    {
        elemento: '[data-tour="filtro"]',
        titulo: '1. Filtrar por',
        texto: 'Los mismos filtros de Registro Criminal: C.I., nombre, alias, nacionalidad, edad, padres, cónyuge, especialidad, modus operandi, zonas de operación, características particulares, rasgos… Sin filtro, busca por nombre, C.I. o alias.',
    },
    { elemento: '[data-tour="sexo"]', titulo: '2. Sexo y edad', texto: 'Acote por sexo y por un rango de edad aproximada según lo que describe quien reconoce.' },
    { elemento: '[data-tour="con-fotos"]', titulo: 'Sólo con fotografía', texto: 'Activado, sólo muestra registros que tienen alguna foto. Desactívelo para ver todos.' },
    { elemento: '[data-tour="aplicar"]', titulo: '3. Aplicar filtros', texto: 'Busca con todos los filtros juntos. También puede presionar Enter.' },
    {
        elemento: '[data-tour="fila"]',
        titulo: 'Resultados',
        texto: 'Haga clic en una fila (o use las flechas ↑ ↓) para ver sus fotos en grande a la izquierda.',
        lado: 'top',
        siNoExiste: { titulo: 'Resultados', texto: 'Aquí aparecerán los registros. Pruebe con menos filtros o desactive «Sólo con fotografía».' },
    },
    { elemento: '[data-tour="ver"]', titulo: 'Ver', texto: 'Abre el detalle completo del registro: otros registros, mandamientos, vehículos y teléfonos.' },
    { elemento: '[data-tour="panel"]', titulo: 'Fotografías del sospechoso', texto: 'Las fotos de frente y de perfil, sus datos y señas particulares. Haga clic en una foto para ampliarla.', lado: 'right' },
    { elemento: '[data-tour="registrar"]', titulo: 'Registrar reconocimiento', texto: 'Cuando la persona reconoce al sospechoso, registre quién lo reconoció, el caso y las observaciones.', lado: 'top' },
    { elemento: '[data-tour="ayuda"]', titulo: 'Guía', texto: 'Puede volver a ver esta guía cuando quiera con este botón.', lado: 'left' },
];

export const guiaConsultaEvidencias = (minimo) => [
    {
        titulo: 'Consultar evidencias',
        texto: 'Busque si un artículo figura como secuestrado o recuperado: por IMEI, número de serie, CUD, código, descripción o quien lo recogió. Cada búsqueda nueva y cada detalle que abra quedan registrados en la Auditoría de consultas.',
    },
    {
        elemento: '[data-tour="filtro"]',
        titulo: '1. Filtrar por',
        texto: '«Todos los campos» busca en todo; para ir directo, elija IMEI o número de serie, CUD, código o acta, marca/modelo/descripción, quien lo recogió, funcionario o lugar.',
    },
    { elemento: '[data-tour="texto"]', titulo: '2. Texto a buscar', texto: `Al menos ${minimo} caracteres. Puede escribir sólo una parte (por ejemplo, los últimos dígitos del IMEI); los espacios y guiones del IMEI se ignoran.` },
    { elemento: '[data-tour="recojo"]', titulo: '3. Recojo (opcional)', texto: 'Muestre sólo los artículos por entregar o sólo los que ya recogió el ciudadano.' },
    { elemento: '[data-tour="buscar"]', titulo: '4. Buscar', texto: 'Se habilita cuando escribió lo suficiente. También puede presionar Enter.' },
    { elemento: '[data-tour="vista"]', titulo: 'Vista', texto: 'Muestra los resultados en cuadrícula o en lista. El sistema recuerda su elección.', lado: 'left' },
    {
        elemento: '[data-tour="resultados"] [data-tour="tarjeta"]',
        titulo: 'Resultados',
        texto: 'Cada tarjeta es un artículo: su IMEI o serie, si ya se recogió, su publicación y la evidencia a la que pertenece (código, CUD, lugar y fecha). Al bajar se cargan más.',
        lado: 'top',
        siNoExiste: {
            titulo: 'Resultados',
            texto: 'Aquí aparecerán los artículos encontrados. Haga una búsqueda y vuelva a abrir la guía para conocer qué puede hacer con cada resultado.',
        },
    },
    { elemento: '[data-tour="tarjeta-ver"]', titulo: 'Ver detalles', texto: 'Abre el artículo completo: datos, recojo, coincidencias del IMEI en otras evidencias o investigaciones, fotografías y los datos de la evidencia.' },
    { elemento: '[data-tour="tarjeta-foto"]', titulo: 'Fotografías', texto: 'Haga clic en la imagen para ver las fotografías del artículo ampliadas.', lado: 'right' },
];

/*
 * Guías RESUMIDAS de los formularios de registro: un paso por bloque de campos (no uno por campo). Los elementos se
 * marcan con `data-tour="f-…"` en cada formulario; el botón Guardar lleva `data-tour="f-guardar"` (en el pie del modal
 * o de la página).
 */

const GUARDAR = {
    elemento: '[data-tour="f-guardar"]',
    titulo: 'Guardar',
    texto: 'Guarda los datos. Si falta algo obligatorio, el campo se marca en rojo con el motivo.',
    lado: 'top',
};

const introFormulario = (que) => ({
    titulo: `Formulario de ${que}`,
    texto: 'Un recorrido corto por las partes del formulario. Los campos con * son obligatorios; los demás pueden quedar vacíos.',
});

export const guiaFormularioMandamiento = () => [
    introFormulario('mandamiento'),
    { elemento: '[data-tour="f-documento"]', titulo: 'Documento', texto: 'Número de hoja de ruta y si el mandamiento es original o fotocopia.' },
    {
        elemento: '[data-tour="f-persona"]',
        titulo: 'Persona',
        texto: 'Busque a la persona por nombre o C.I. Si todavía no está registrada, use «+ Añadir» para registrarla sin salir del formulario.',
    },
    {
        elemento: '[data-tour="f-catalogos"]',
        titulo: 'Juzgado, delito y tipo',
        texto: 'Elija de la lista escribiendo para filtrar. Si la opción no existe, escríbala completa y elija «(añadir nuevo)».',
    },
    { elemento: '[data-tour="f-archivo"]', titulo: 'Archivo (opcional)', texto: 'Adjunte la foto o el PDF del mandamiento, hasta 5 MB.' },
    {
        elemento: '[data-tour="f-estado"]',
        titulo: 'Estado',
        texto: 'Escriba el estado o elija uno de la lista. Si contiene la palabra EJECUTADO, se piden la fecha, quién lo ejecutó y el acta.',
        lado: 'top',
    },
    GUARDAR,
];

export const guiaFormularioPersona = () => [
    introFormulario('persona'),
    { elemento: '[data-tour="f-nombres"]', titulo: 'Nombres y apellidos', texto: 'El nombre es obligatorio; se guarda en mayúsculas.' },
    {
        elemento: '[data-tour="f-ci"]',
        titulo: 'C.I. y complemento',
        texto: 'Al escribir el C.I. (y su complemento, si tiene) el sistema avisa si ya existe una persona con ese número, para no registrarla dos veces.',
    },
    {
        elemento: '[data-tour="f-datos"]',
        titulo: 'Demás datos',
        texto: 'Teléfono, alias, nacimiento, nacionalidad (boliviana por defecto), estado civil, familiares, domicilio y otros: complete los que conozca.',
    },
    { elemento: '[data-tour="f-fotos"]', titulo: 'Fotos (opcional)', texto: 'Arrastre o elija hasta 4 fotos JPG, PNG o WEBP de hasta 2 MB cada una.', lado: 'top' },
    { ...GUARDAR, texto: `${GUARDAR.texto} Si aparece «Guardar y Registrar Nuevo», deja el formulario limpio para cargar otra persona.` },
];

export const guiaFormularioTelefono = () => [
    introFormulario('teléfono'),
    { elemento: '[data-tour="f-numero"]', titulo: 'Número celular', texto: 'Obligatorio y no se puede repetir: un número ya registrado se rechaza. Agregue la empresa si la conoce.' },
    { elemento: '[data-tour="f-persona"]', titulo: 'Relacionar con persona (opcional)', texto: 'Busque a la persona dueña del número por nombre o C.I. También puede vincularla después desde el listado.' },
    { elemento: '[data-tour="f-extra"]', titulo: 'Información adicional', texto: 'Caso, respuesta del requerimiento y los datos de CallApp, TrueCall y UniNet, si los tiene.' },
    GUARDAR,
];

export const guiaFormularioImei = () => [
    introFormulario('IMEI'),
    { elemento: '[data-tour="f-imei"]', titulo: 'IMEI', texto: 'Obligatorio y sin espacios. Agregue las características del equipo si las conoce.' },
    {
        elemento: '[data-tour="f-telefonos"]',
        titulo: 'Teléfonos vinculados',
        texto: 'Escriba al menos 3 números o letras del teléfono o de su dueño y elíjalo. Puede vincular varios; la × quita uno.',
    },
    GUARDAR,
];

export const guiaFormularioVehiculo = () => [
    introFormulario('vehículo'),
    { elemento: '[data-tour="f-placa"]', titulo: 'Datos del vehículo', texto: 'La placa es obligatoria (sin espacios). Responsable, descripción y caso relacionado son opcionales.' },
    {
        elemento: '[data-tour="f-personas"]',
        titulo: 'Personas asociadas',
        texto: 'Busque a la persona, indique el tipo de información (RUAT, SOAT, BSISA…) y pulse «Agregar Persona». Puede agregar varias.',
    },
    { elemento: '[data-tour="f-fotos"]', titulo: 'Fotos (opcional)', texto: 'Hasta 10 fotos JPG, PNG o WEBP de hasta 2 MB cada una.', lado: 'top' },
    GUARDAR,
];

/**
 * Registro Criminal y Faltas y Contravenciones (mismo formulario).
 *
 * @param {string} modulo nombre del módulo, p. ej. «Registro Criminal»
 */
export const guiaFormularioRegistro = (modulo) => [
    { titulo: `Formulario de ${modulo}`, texto: 'Un recorrido corto por las partes del formulario. Los campos con * son obligatorios.' },
    { elemento: '[data-tour="f-fotos"]', titulo: 'Fotografías', texto: 'Haga clic en cada recuadro para elegir la foto de frente y la de perfil (hasta 10 MB).' },
    {
        elemento: '[data-tour="f-buscar-persona"]',
        titulo: 'Persona',
        texto: 'Si la persona ya está registrada, búsquela aquí y sus datos se completan solos. Si no existe, complete sus datos abajo y se registrará al guardar.',
    },
    {
        elemento: '[data-tour="f-ci"]',
        titulo: 'C.I. y complemento',
        texto: 'Al escribirlos, el sistema busca si la persona ya existe y ofrece «Usar esta persona» para no duplicarla.',
    },
    {
        elemento: '[data-tour="f-registro"]',
        titulo: 'Datos del registro',
        texto: 'Además de la fecha de registro y los nombres, son obligatorios el género y la división. El resto (especialidad, rasgos, modus operandi…) complételo si lo conoce.',
        lado: 'left',
    },
    {
        elemento: '[data-tour="f-guardar"]',
        titulo: 'Guardar',
        texto: 'Guarda el registro. Al registrar, «Guardar y Registrar Nuevo» deja el formulario limpio para cargar otro.',
        lado: 'top',
    },
];

/**
 * Formulario de evidencia (Evidencias › Registrar / Editar). Los pasos del artículo apuntan al primero de la lista;
 * sus campos aparecen al elegir el tipo.
 */
export const guiaFormularioEvidencia = () => [
    {
        titulo: 'Formulario de evidencia',
        texto: 'Un recorrido corto: primero los datos del procedimiento y después cada artículo secuestrado o recuperado. Los campos con * son obligatorios.',
    },
    {
        elemento: '[data-tour="f-procedimiento"]',
        titulo: 'Procedimiento',
        texto: 'Fecha y hora del procedimiento (no puede ser futura). El CUD se busca en los casos registrados; el código interno y el número de acta son opcionales, y el código no puede repetirse.',
    },
    { elemento: '[data-tour="f-lugar"]', titulo: 'Lugar', texto: 'Zona, calle o referencia del lugar (obligatorio), la unidad o división y, si hace falta, el detalle del lugar.' },
    {
        elemento: '[data-tour="f-funcionario"]',
        titulo: 'Funcionario y estado',
        texto: 'Grado y nombre del funcionario responsable (opcional). El estado empieza en REGISTRADA; al ANULAR, los artículos se retiran del portal.',
    },
    {
        elemento: '[data-tour="f-documentos"]',
        titulo: 'Actas y documentos',
        texto: 'Adjunte el acta de secuestro y otros respaldos en PDF o imagen. Son documentos internos: nunca se publican.',
    },
    {
        elemento: '[data-tour="f-tipo"]',
        titulo: 'Tipo de artículo',
        texto: 'Elija el tipo de cada artículo: según el tipo se piden sus campos (celular: IMEI; equipo: número de serie; material: cantidad y unidad).',
    },
    {
        elemento: '[data-tour="f-art-datos"]',
        titulo: 'Datos del artículo',
        texto: 'Complete marca, modelo, color, IMEI o serie según el tipo. El IMEI se revisa al escribirlo (15 dígitos; marcar *#06# en el equipo). La descripción es obligatoria en materiales y otros.',
        siNoExiste: { titulo: 'Datos del artículo', texto: 'Elija el tipo de artículo para ver sus campos y vuelva a abrir la guía para conocerlos.' },
    },
    {
        elemento: '[data-tour="f-art-archivos"]',
        titulo: 'Fotografías y comprobantes',
        texto: 'Fotos del artículo (y del IMEI, en celulares) y comprobantes de compra. Las fotos se reducen y pierden su ubicación GPS; los comprobantes son internos.',
        lado: 'top',
    },
    {
        elemento: '[data-tour="f-publicar"]',
        titulo: 'Publicación en el portal',
        texto: 'Marque «Solicitar publicación» si el artículo debe mostrarse en el portal ciudadano. Nada se publica solo: un usuario autorizado lo revisa en «Publicación».',
        lado: 'top',
    },
    {
        elemento: '[data-tour="f-art-acciones"]',
        titulo: 'Duplicar o quitar',
        texto: '«Duplicar» copia el artículo sin IMEI, serie ni archivos (útil para varios equipos iguales). La papelera lo quita de la evidencia.',
        lado: 'left',
    },
    { elemento: '[data-tour="f-agregar"]', titulo: 'Agregar artículo', texto: 'Agregue un artículo por cada objeto secuestrado o recuperado.', lado: 'top' },
    {
        ...GUARDAR,
        texto: `${GUARDAR.texto} Se envían hasta 20 archivos por vez (el contador lo muestra). «Guardar y registrar otra» deja el formulario limpio para la siguiente evidencia.`,
    },
    {
        titulo: 'Cuando el ciudadano recoja el artículo',
        texto: 'El recojo no se registra aquí: busque la evidencia por IMEI o serie en el listado, ábrala y use «Registrar recojo» en el artículo.',
    },
];

export const guiaFormularioUsuario = () => [
    { titulo: 'Formulario de usuario', texto: 'Un recorrido corto por el formulario. Los campos con * son obligatorios.' },
    { elemento: '[data-tour="f-cuenta"]', titulo: 'Nombre y correo', texto: 'El correo es con el que la persona inicia sesión: no puede repetirse entre usuarios.' },
    {
        elemento: '[data-tour="f-rol"]',
        titulo: 'Rol',
        texto: 'Define qué pantallas y acciones verá el usuario. Los permisos de cada rol se configuran en Seguridad › Roles y Permisos.',
    },
    {
        elemento: '[data-tour="f-clave"]',
        titulo: 'Contraseña',
        texto: 'Mínimo 6 caracteres, escrita dos veces igual. Al editar, déjela vacía para mantener la actual. El ojo muestra lo escrito.',
    },
    GUARDAR,
];

export const guiaFormularioRol = () => [
    { titulo: 'Formulario de rol', texto: 'Un recorrido corto: nombre del rol, de dónde copiar permisos y cómo marcarlos.' },
    {
        elemento: '[data-tour="f-rol-datos"]',
        titulo: 'Nombre y descripción',
        texto: 'El nombre se guarda en minúsculas con guion bajo (p. ej. analista_daci). La descripción es lo que el usuario ve junto a su nombre en la cabecera.',
    },
    {
        elemento: '[data-tour="f-copiar"]',
        titulo: 'Copiar permisos de otro rol',
        texto: 'Para no empezar de cero: «Reemplazar» deja exactamente los permisos del rol elegido y «Sumar» los agrega a los marcados. El rol de origen no cambia.',
    },
    {
        elemento: '[data-tour="f-permisos"]',
        titulo: 'Permisos por módulo',
        texto: 'Marque un módulo completo con su casilla principal o permiso por permiso. «Marcar todos» y «Quitar todos» actúan sobre todo el formulario.',
        lado: 'top',
    },
    { ...GUARDAR, texto: 'Guarda el rol. Los usuarios que lo tengan ven los cambios al recargar la página.' },
];


/*
 * Teléfonos (D-040): listado con eliminación de varios a la vez, Teléfonos repetidos y el modal «Comparar y unir».
 * Los pasos de botones que dependen de un permiso se saltan solos si el usuario no los ve.
 */

const AYUDA = { elemento: '[data-tour="ayuda"]', titulo: 'Guía', texto: 'Puede volver a ver esta guía cuando quiera con este botón.', lado: 'left' };

export const guiaListadoTelefonos = () => [
    {
        titulo: 'Gestión de Teléfonos',
        texto: 'Aquí están todos los números registrados, con su caso, la persona vinculada y sus IMEI. Cada búsqueda queda en la Auditoría de consultas.',
    },
    { elemento: '[data-tour="t-buscar"]', titulo: 'Buscar', texto: 'Escriba un número, empresa o caso. Con «Filtrar por» elige en qué dato buscar; por Número también encuentra el número escrito con espacios, guiones o +591.' },
    { elemento: '[data-tour="t-repetidos"]', titulo: 'Teléfonos repetidos', texto: 'Abre la pantalla para revisar y unir los números que están registrados más de una vez.', lado: 'left' },
    { elemento: '[data-tour="t-nuevo"]', titulo: 'Nuevo teléfono', texto: 'Registra un número. Si ya existe, aunque esté escrito distinto, el sistema lo rechaza.', lado: 'left' },
    {
        elemento: '[data-tour="t-seleccion"]',
        titulo: 'Seleccionar varios',
        texto: 'Marque las casillas de los teléfonos que quiere eliminar juntos. La casilla del encabezado marca o desmarca todos los de la página.',
        lado: 'right',
    },
    {
        elemento: '[data-tour="t-barra"]',
        titulo: 'Eliminar seleccionados',
        texto: 'Muestra cuántos marcó. «Eliminar seleccionados» pide confirmación con los números y los elimina todos juntos (hasta 100 por vez); «Quitar selección» desmarca todo.',
        siNoExiste: {
            titulo: 'Eliminar seleccionados',
            texto: 'Al marcar una o más casillas aparece una barra arriba de la tabla con el botón «Eliminar seleccionados». Se pueden eliminar hasta 100 por vez; la selección se vacía al cambiar de página o de búsqueda.',
        },
    },
    { elemento: '[data-tour="t-acciones"]', titulo: 'Acciones de cada teléfono', texto: 'Ver el detalle, editar o eliminar ese teléfono.', lado: 'left' },
    AYUDA,
];

export const guiaTelefonosRepetidos = () => [
    {
        titulo: 'Teléfonos repetidos',
        texto: 'Un número está repetido cuando se registró más de una vez, aunque esté escrito distinto («7123 4567», «+591 71234567»). Aquí se revisan y se unen en un solo registro.',
    },
    {
        elemento: '[data-tour="r-pestanas"]',
        titulo: 'Tres tipos de repetidos',
        texto: '«Copias sin conflicto»: mismo número y caso, sin datos que se contradigan. «Con datos distintos»: mismo número y caso, pero algún dato no coincide. «En varios casos»: el mismo número en casos diferentes (no se unen). El número de cada pestaña es la cantidad de grupos.',
    },
    { elemento: '[data-tour="r-buscar"]', titulo: 'Buscar un número', texto: 'Escriba el número o una parte; no importa si lo escribe con espacios o guiones.', lado: 'left' },
    {
        elemento: '[data-tour="r-unir-todas"]',
        titulo: 'Unir todas las copias',
        texto: 'Une de una vez los grupos sin conflicto (hasta 200 por pulsación; si quedan más, avisa y se vuelve a pulsar). En cada grupo queda el registro más antiguo, completado con los datos de los demás.',
        lado: 'left',
    },
    {
        elemento: '[data-tour="r-tabla"]',
        titulo: 'Grupos',
        texto: 'Cada fila de la tabla es un número con su caso y la cantidad de veces que está repetido. En «Con datos distintos» también dice cuántos campos no coinciden.',
        lado: 'top',
    },
    {
        elemento: '[data-tour="r-accion"]',
        titulo: 'Revisar y unir',
        texto: 'Abre la comparación del grupo: los registros lado a lado para elegir o corregir cada dato antes de unirlos. En «En varios casos», «Ver repetidos» lleva al listado de Teléfonos con ese número, donde puede eliminar varios a la vez.',
        lado: 'left',
        siNoExiste: { titulo: 'Revisar y unir', texto: 'Cuando haya grupos en la pestaña, cada uno tendrá un botón para revisarlo y unirlo.' },
    },
    {
        titulo: 'Nada se pierde',
        texto: 'Los registros que sobran se eliminan de forma recuperable y todo queda en la Auditoría de cambios. Los IMEI de todos los registros pasan al que queda.',
    },
    AYUDA,
];

export const guiaUnirTelefonos = () => [
    {
        titulo: 'Comparar y unir',
        texto: 'Aquí ve todos los registros repetidos del número, uno por columna, y decide qué dato queda en cada campo antes de unirlos.',
    },
    { elemento: '[data-tour="u-resumen"]', titulo: 'El grupo', texto: 'Número, caso y cantidad de repetidos. La etiqueta indica si hay campos con valores distintos.' },
    { elemento: '[data-tour="u-conserva"]', titulo: 'Registro que se conserva', texto: 'Queda el registro más antiguo, con los valores que elija. Los demás se eliminan de forma recuperable al unir.' },
    {
        elemento: '[data-tour="u-conflicto"]',
        titulo: 'Campos que no coinciden',
        texto: 'Las filas resaltadas en amarillo son los campos en los que los registros dicen cosas distintas: revíselos con atención.',
        siNoExiste: { titulo: 'Campos que no coinciden', texto: 'Este grupo no tiene campos en conflicto: los valores ya están completos con los datos de todos los registros.' },
    },
    { elemento: '[data-tour="u-valor"]', titulo: 'Elegir un valor', texto: 'Haga clic en el valor de un registro para usarlo. El valor elegido queda marcado en azul.' },
    { elemento: '[data-tour="u-final"]', titulo: 'Valor final', texto: 'Lo que quedará guardado. Puede corregirlo escribiendo. El número sólo puede cambiar de formato, y la persona se elige entre las vinculadas a los registros.', lado: 'left' },
    { elemento: '[data-tour="u-imeis"]', titulo: 'IMEIs', texto: 'Todos los IMEI de los registros pasan al registro que se conserva, sin repetirse.', lado: 'top' },
    { elemento: '[data-tour="u-unir"]', titulo: 'Unir', texto: 'Pide confirmación y une los registros. Si alguien cambió el grupo mientras lo revisaba, avisa para volver a abrirlo.', lado: 'top' },
];
