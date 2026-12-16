<script setup>
import { computed, reactive, ref } from 'vue';
import PageHeader from '@/Components/Layout/PageHeader.vue';
import BaseModal from '@/Components/Ui/BaseModal.vue';
import BotonAyuda from '@/Components/Ui/BotonAyuda.vue';
import ListaInfinita from '@/Components/Ui/ListaInfinita.vue';
import VisorImagenes from '@/Components/Ui/VisorImagenes.vue';
import BuscadorRegistros from '@/Components/RegistroCriminal/BuscadorRegistros.vue';
import DetalleRegistro from '@/Components/RegistroCriminal/DetalleRegistro.vue';
import TarjetaRegistro from '@/Components/RegistroCriminal/TarjetaRegistro.vue';
import { useCargaInfinita } from '@/Composables/useCargaInfinita';
import { useNotificacion } from '@/Composables/useNotificacion';
import { useTour } from '@/Composables/useTour';
import { useVistaGuardada } from '@/Composables/useVistaGuardada';
import { guiaConsultaRegistros } from '@/Utils/guias';
import { MINIMO_CONSULTA, busquedaCompleta } from '@/Utils/registroCriminal';
import { http } from '@/Utils/http';
import { nuevoIdentificador } from '@/Utils/uuid';

/**
 * Consulta de Faltas y Contravenciones, igual que la de Registro Criminal: filtro
 * obligatorio con su valor completo (4 caracteres en los de texto). Cada búsqueda nueva y los detalles que se abran quedan en la Auditoría de
 * consultas del módulo.
 */
const props = defineProps({
    modulo: { type: Object, required: true },
    /** Filtros de «Filtrar por» (`BuscadorRegistros::paraVista()`), los mismos de Registro Criminal. */
    filtrosBusqueda: { type: Array, required: true },
});

const { errorDeRespuesta } = useNotificacion();

// Guía de la pantalla: sólo se abre con el ícono de ayuda.
const { iniciar: iniciarGuia } = useTour();
const abrirGuia = () => iniciarGuia(guiaConsultaRegistros(props.modulo.titulo));

const filtros = reactive({ search: '', filtro: '' });
const consultados = reactive({ search: null, filtro: null });
const identificador = ref(null);
const buscado = ref(false);
const vista = useVistaGuardada(`${props.modulo.clave}ViewMode`);

const lista = useCargaInfinita(() => route(props.modulo.rutas.consulta), () => ({ ...consultados, identificador: identificador.value }));

// Filtro elegido y valor completo: 4 caracteres en los de texto; en los demás, una opción, un rango o una fecha.
const valido = computed(() => filtros.filtro !== '' && busquedaCompleta(props.filtrosBusqueda, filtros.filtro, filtros.search, MINIMO_CONSULTA));

const buscar = () => {
    if (!valido.value) {
        return;
    }
    const nuevo = consultados.filtro !== filtros.filtro || consultados.search !== filtros.search.trim();
    if (nuevo) {
        consultados.filtro = filtros.filtro;
        consultados.search = filtros.search.trim();
        identificador.value = nuevoIdentificador();
    }
    buscado.value = true;
    lista.reiniciar(nuevo ? { nuevo_filtro: 1 } : {});
};

const modalDetalle = ref(false);
const detalle = ref(null);
const verDetalle = async (registro) => {
    detalle.value = null;
    modalDetalle.value = true;
    try {
        detalle.value = (await http.get(route(props.modulo.rutas.show, registro.id), { params: { identificador: identificador.value } })).data;
    } catch (err) {
        modalDetalle.value = false;
        errorDeRespuesta(err);
    }
};

const visor = ref(false);
const imagenes = ref([]);
const verImagenes = (rutas) => {
    if (rutas?.length) {
        imagenes.value = rutas;
        visor.value = true;
    }
};
</script>

<template>
    <div>
        <PageHeader :titulo="`Consultar ${modulo.titulo}`" :migas="[{ etiqueta: 'Consultas' }, { etiqueta: modulo.titulo }]">
            <template #acciones>
                <BotonAyuda @click="abrirGuia" />
            </template>
        </PageHeader>

        <div class="card">
            <div class="card-header">
                <form class="row g-2 align-items-start" @submit.prevent="buscar">
                    <div class="col-xl-8 col-lg-9">
                        <BuscadorRegistros
                            v-model:filtro="filtros.filtro"
                            v-model:search="filtros.search"
                            :grupos="filtrosBusqueda"
                            :placeholder="`Buscar en ${modulo.titulo.toLowerCase()}...`"
                        >
                            <template #boton>
                                <button type="submit" class="btn btn-primary" :disabled="!valido" data-tour="buscar"><i class="ri-search-line" /> Buscar</button>
                            </template>
                        </BuscadorRegistros>
                    </div>
                    <div class="col-lg-auto ms-lg-auto">
                        <div class="btn-group" role="group" aria-label="Vista" data-tour="vista">
                            <button type="button" class="btn btn-outline-primary" :class="{ active: vista === 'grid' }" title="Cuadrícula" @click="vista = 'grid'"><i class="ri-grid-fill" /></button>
                            <button type="button" class="btn btn-outline-primary" :class="{ active: vista === 'list' }" title="Lista" @click="vista = 'list'"><i class="ri-list-check" /></button>
                        </div>
                    </div>
                </form>
            </div>

            <ListaInfinita v-if="buscado" data-tour="resultados" :lista="lista" :texto-vacio="`No se encontraron ${modulo.titulo.toLowerCase()}`" ayuda-vacio="Revise el texto buscado o pruebe con otro filtro.">
                <template #default="{ elemento }">
                    <TarjetaRegistro :registro="elemento" :vista="vista" @ver="verDetalle" @ver-imagenes="verImagenes" />
                </template>
            </ListaInfinita>
            <div v-else class="card-body text-center text-muted py-5">
                <i class="ri-file-search-line fs-1 d-block mb-2" />
                Elija un filtro y escriba lo que busca (al menos 4 caracteres en los de texto) para consultar.
            </div>
        </div>

        <BaseModal v-model="modalDetalle" titulo="Detalles del Registro" tamano="xl" centrado>
            <DetalleRegistro v-if="detalle" :registro="detalle" :identificador="identificador" :ruta-registros="modulo.rutas.showByCodigo" :titulo-registros="`Otras ${modulo.titulo}`" />
            <div v-else class="text-center py-5"><div class="spinner-border text-primary" role="status" /><p class="text-muted mt-2 mb-0">Cargando detalles...</p></div>
            <template #pie="{ cerrar }">
                <button type="button" class="btn btn-light" @click="cerrar">Cerrar</button>
            </template>
        </BaseModal>

        <VisorImagenes v-model="visor" :rutas="imagenes" />
    </div>
</template>
