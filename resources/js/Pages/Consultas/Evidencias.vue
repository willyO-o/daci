<script setup>
import { computed, reactive, ref } from 'vue';
import PageHeader from '@/Components/Layout/PageHeader.vue';
import BaseModal from '@/Components/Ui/BaseModal.vue';
import BotonAyuda from '@/Components/Ui/BotonAyuda.vue';
import ListaInfinita from '@/Components/Ui/ListaInfinita.vue';
import VisorImagenes from '@/Components/Ui/VisorImagenes.vue';
import DetalleArticuloConsulta from '@/Components/Evidencias/DetalleArticuloConsulta.vue';
import TarjetaArticuloConsulta from '@/Components/Evidencias/TarjetaArticuloConsulta.vue';
import { useCargaInfinita } from '@/Composables/useCargaInfinita';
import { useNotificacion } from '@/Composables/useNotificacion';
import { useTour } from '@/Composables/useTour';
import { useVistaGuardada } from '@/Composables/useVistaGuardada';
import { guiaConsultaEvidencias } from '@/Utils/guias';
import { http } from '@/Utils/http';
import { nuevoIdentificador } from '@/Utils/uuid';

/**
 * Consulta de evidencias (D-041), como las demás consultas: filtro, al menos `minimo` caracteres y resultados que se
 * cargan al bajar. Cada búsqueda nueva (texto, filtro o estado de recojo distinto) recibe un identificador y queda en
 * la Auditoría de consultas; los detalles que se abran se suman a ella.
 */
const props = defineProps({
    /** filtro => etiqueta */
    filtros: { type: Object, required: true },
    /** estado => etiqueta */
    estadosRecojo: { type: Object, required: true },
    minimo: { type: Number, default: 4 },
    reglas: { type: Object, required: true },
});

const { errorDeRespuesta } = useNotificacion();

const { iniciar: iniciarGuia } = useTour();
const abrirGuia = () => iniciarGuia(guiaConsultaEvidencias(props.minimo));

const busqueda = reactive({ search: '', filtro: 'todos', recojo: '' });
const consultados = reactive({ search: null, filtro: null, recojo: null });
const identificador = ref(null);
const buscado = ref(false);
const vista = useVistaGuardada('consultaEvidenciasViewMode');

const lista = useCargaInfinita(() => route('consultas.evidencias'), () => ({ ...consultados, identificador: identificador.value }));

const valido = computed(() => busqueda.filtro !== '' && busqueda.search.trim().length >= props.minimo);

const buscar = () => {
    if (!valido.value) {
        return;
    }
    const texto = busqueda.search.trim();
    const nuevo = consultados.filtro !== busqueda.filtro || consultados.search !== texto || consultados.recojo !== busqueda.recojo;
    if (nuevo) {
        Object.assign(consultados, { filtro: busqueda.filtro, search: texto, recojo: busqueda.recojo });
        identificador.value = nuevoIdentificador();
    }
    buscado.value = true;
    lista.reiniciar(nuevo ? { nuevo_filtro: 1 } : {});
};

// Cambiar el estado de recojo con una búsqueda ya hecha la repite al instante.
const cambiarRecojo = () => {
    if (buscado.value) {
        buscar();
    }
};

const modalDetalle = ref(false);
const detalle = ref(null);
const verDetalle = async (articulo) => {
    detalle.value = null;
    modalDetalle.value = true;
    try {
        detalle.value = (await http.get(route('consultas.evidencias.show', articulo.id), { params: { identificador: identificador.value } })).data;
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
        <PageHeader titulo="Consultar Evidencias" :migas="[{ etiqueta: 'Consultas' }, { etiqueta: 'Evidencias' }]">
            <template #acciones>
                <BotonAyuda @click="abrirGuia" />
            </template>
        </PageHeader>

        <div class="card">
            <div class="card-header">
                <form class="row g-2 align-items-center" @submit.prevent="buscar">
                    <div class="col-lg-4">
                        <div class="input-group">
                            <input
                                v-model="busqueda.search"
                                type="search"
                                class="form-control"
                                placeholder="IMEI, serie, CUD, código, descripción…"
                                aria-label="Texto a buscar en evidencias"
                                autocomplete="off"
                                data-tour="texto"
                            >
                            <button type="submit" class="btn btn-primary" :disabled="!valido" data-tour="buscar"><i class="ri-search-line" /> Buscar</button>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <select v-model="busqueda.filtro" class="form-select" aria-label="Filtrar por" data-tour="filtro">
                            <option v-for="(etiqueta, valor) in filtros" :key="valor" :value="valor">{{ etiqueta }}</option>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <select v-model="busqueda.recojo" class="form-select" aria-label="Recojo por el ciudadano" data-tour="recojo" @change="cambiarRecojo">
                            <option value="">Recojo: todos</option>
                            <option v-for="(etiqueta, valor) in estadosRecojo" :key="valor" :value="valor">{{ etiqueta }}</option>
                        </select>
                    </div>
                    <div class="col-lg-auto ms-lg-auto">
                        <div class="btn-group" role="group" aria-label="Vista" data-tour="vista">
                            <button type="button" class="btn btn-outline-primary" :class="{ active: vista === 'grid' }" title="Cuadrícula" @click="vista = 'grid'"><i class="ri-grid-fill" /></button>
                            <button type="button" class="btn btn-outline-primary" :class="{ active: vista === 'list' }" title="Lista" @click="vista = 'list'"><i class="ri-list-check" /></button>
                        </div>
                    </div>
                </form>
                <small v-if="busqueda.search && busqueda.search.trim().length < minimo" class="text-muted d-block mt-1">Escriba al menos {{ minimo }} caracteres.</small>
            </div>

            <ListaInfinita v-if="buscado" data-tour="resultados" :lista="lista" texto-vacio="No se encontraron artículos" ayuda-vacio="Revise el texto buscado, pruebe con otro filtro o con «Todos los campos».">
                <template #default="{ elemento }">
                    <TarjetaArticuloConsulta :articulo="elemento" :vista="vista" @ver="verDetalle" @ver-imagenes="verImagenes" />
                </template>
            </ListaInfinita>
            <div v-else class="card-body text-center text-muted py-5">
                <i class="ri-archive-line fs-1 d-block mb-2" />
                Escriba un IMEI, número de serie, CUD, código o descripción (al menos {{ minimo }} caracteres) para consultar.
            </div>
        </div>

        <BaseModal v-model="modalDetalle" titulo="Detalle del artículo" tamano="xl" centrado>
            <DetalleArticuloConsulta v-if="detalle" :detalle="detalle" :reglas="reglas" />
            <div v-else class="text-center py-5"><div class="spinner-border text-primary" role="status" /><p class="text-muted mt-2 mb-0">Cargando detalles...</p></div>
            <template #pie="{ cerrar }">
                <button type="button" class="btn btn-light" @click="cerrar">Cerrar</button>
            </template>
        </BaseModal>

        <VisorImagenes v-model="visor" :rutas="imagenes" />
    </div>
</template>
