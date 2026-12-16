import { onBeforeUnmount, watch } from 'vue';
import { ESPERA_BUSQUEDA } from '@/Utils/espera';
import { MINIMO_LISTADO, busquedaCompleta, definicionFiltro } from '@/Utils/registroCriminal';

/**
 * Búsqueda al escribir de los listados de Registro Criminal y Faltas y Contravenciones (sin botón, como antes):
 * vuelve a cargar la lista cuando el valor está completo para el filtro elegido. Texto y edad esperan
 * ESPERA_BUSQUEDA desde la última tecla; una opción o una fecha elegida busca al instante. No repite la misma
 * búsqueda y, con el campo vacío, vuelve a mostrar todo.
 *
 * @param {{ filtro: string, search: string }} filtros  reactivo, el mismo que usa `useCargaInfinita`
 * @param {() => Array} grupos  filtros del servidor (`filtrosBusqueda`)
 * @param {{ reiniciar: Function }} lista
 */
export function useBusquedaRegistros(filtros, grupos, lista) {
    let temporizador = null;
    let ultima = '';

    const clave = () => {
        const texto = filtros.search.trim();

        return texto === '' ? '' : `${filtros.filtro}|${texto}`;
    };

    watch(
        () => [filtros.filtro, filtros.search],
        () => {
            clearTimeout(temporizador);
            const actual = clave();
            if (actual === ultima || (actual !== '' && !busquedaCompleta(grupos(), filtros.filtro, filtros.search, MINIMO_LISTADO))) {
                return;
            }
            const inmediata = ['opcion', 'fecha'].includes(definicionFiltro(grupos(), filtros.filtro)?.tipo);
            temporizador = setTimeout(
                () => {
                    ultima = actual;
                    lista.reiniciar();
                },
                inmediata ? 0 : ESPERA_BUSQUEDA,
            );
        },
    );

    onBeforeUnmount(() => clearTimeout(temporizador));
}
