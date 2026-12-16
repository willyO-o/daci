/**
 * Filtros de búsqueda («Filtrar por») del listado y la consulta de Registro Criminal y de Faltas y Contravenciones.
 * La lista llega del servidor (`filtrosBusqueda`, `App\Support\Antecedentes\BuscadorRegistros`), agrupada:
 * `[{ grupo, filtros: [{ valor, etiqueta, tipo, ejemplo?, ayuda?, opciones? }] }]`.
 */

/** Caracteres mínimos de una búsqueda de texto: el listado busca con 3, la consulta exige 4 (como antes). */
export const MINIMO_LISTADO = 3;
export const MINIMO_CONSULTA = 4;

/** Definición de un filtro por su valor (null si no está o es «Filtrar por»). */
export const definicionFiltro = (grupos, valor) => (grupos ?? []).flatMap((grupo) => grupo.filtros).find((filtro) => filtro.valor === valor) ?? null;

/**
 * Si el valor escrito ya sirve para buscar con ese filtro: texto con el mínimo de caracteres, una opción elegida, un
 * rango de edad con al menos un extremo, una fecha completa o un número.
 */
export const busquedaCompleta = (grupos, filtro, search, minimoTexto) => {
    const texto = (search ?? '').trim();

    switch (definicionFiltro(grupos, filtro)?.tipo ?? 'texto') {
        case 'opcion':
            return texto !== '';
        case 'edad':
            return /^\d{0,3}-\d{0,3}$/.test(texto) && texto !== '-';
        case 'fecha':
            return /^\d{2}-\d{2}-\d{4}$/.test(texto);
        case 'numero':
            return /^\d+$/.test(texto);
        default:
            return texto.length >= minimoTexto;
    }
};
