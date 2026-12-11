<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import PageHeader from '@/Components/Layout/PageHeader.vue';
import BotonAyuda from '@/Components/Ui/BotonAyuda.vue';
import EstadoVacio from '@/Components/Ui/EstadoVacio.vue';
import FilasCargando from '@/Components/Ui/FilasCargando.vue';
import Paginacion from '@/Components/Ui/Paginacion.vue';
import ModalUnirTelefonos from '@/Components/Telefonos/ModalUnirTelefonos.vue';
import { useListado } from '@/Composables/useListado';
import { useNotificacion } from '@/Composables/useNotificacion';
import { usePermisos } from '@/Composables/usePermisos';
import { useTour } from '@/Composables/useTour';
import { cifra, guion } from '@/Utils/formato';
import { guiaTelefonosRepetidos } from '@/Utils/guias';

/**
 * Teléfonos repetidos (D-040): copias sin conflicto (se unen de a una o todas), grupos con datos distintos (el
 * administrador compara y corrige) y el mismo número en varios casos (sólo consulta: no se unen).
 */
const props = defineProps({
    grupos: { type: Object, required: true },
    filtros: { type: Object, default: () => ({}) },
    totales: { type: Object, required: true },
    lote: { type: Number, required: true },
});

const { puede } = usePermisos();
const { confirmar } = useNotificacion();
const { iniciar: iniciarGuia } = useTour();
const abrirGuia = () => iniciarGuia(guiaTelefonosRepetidos());
const { filtros, cargando, irAPagina } = useListado('telefonos.repetidos.index', { tipo: props.filtros.tipo, search: props.filtros.search ?? '' }, ['grupos', 'totales']);

const PESTANAS = [
    {
        tipo: 'sin_conflicto',
        etiqueta: 'Copias sin conflicto',
        icono: 'ri-file-copy-line',
        descripcion: 'Mismo número y mismo caso, sin datos que se contradigan (por ejemplo, un CSV importado varias veces). Se pueden unir sin perder información.',
        vacio: 'No hay copias para unir',
    },
    {
        tipo: 'con_conflicto',
        etiqueta: 'Con datos distintos',
        icono: 'ri-git-merge-line',
        descripcion: 'Mismo número y mismo caso, pero algún dato dice cosas distintas. Compare los registros y elija o corrija cada valor antes de unirlos.',
        vacio: 'No hay grupos con datos distintos',
    },
    {
        tipo: 'varios_casos',
        etiqueta: 'En varios casos',
        icono: 'ri-links-line',
        descripcion: 'El mismo número aparece en casos distintos. No se unen: cada registro guarda el vínculo con su caso.',
        vacio: 'Ningún número aparece en más de un caso',
    },
];
const pestana = computed(() => PESTANAS.find((p) => p.tipo === filtros.tipo) ?? PESTANAS[0]);
const columnas = computed(() => (filtros.tipo === 'con_conflicto' ? 6 : 5));
const numero = (indice) => (props.grupos.from ?? 1) + indice;

// Comparar y unir un grupo
const modalUnir = ref(false);
const grupoAbierto = ref(null);
const abrirGrupo = (grupo) => {
    grupoAbierto.value = grupo.id;
    modalUnir.value = true;
};

// Unir todas las copias sin conflicto
const uniendoTodas = ref(false);
const unirTodas = async () => {
    const { grupos, repetidos } = props.totales.sin_conflicto;
    const ok = await confirmar({
        titulo: `¿Unir ${cifra(grupos)} grupos de copias?`,
        texto: `En cada grupo se conserva el registro más antiguo, completado con los datos de los demás y con todos sus IMEI. Los otros ${cifra(repetidos - grupos)} repetidos se eliminan de forma recuperable. Se procesan hasta ${cifra(props.lote)} grupos por vez.`,
        confirmar: 'Sí, unir todas',
    });

    if (ok) {
        router.post(route('telefonos.repetidos.unir-sin-conflicto'), {}, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (uniendoTodas.value = true),
            onFinish: () => (uniendoTodas.value = false),
        });
    }
};
</script>

<template>
    <div>
        <PageHeader titulo="Teléfonos repetidos" :migas="[{ etiqueta: 'Teléfonos', ruta: 'telefonos.index' }, { etiqueta: 'Repetidos' }]">
            <template #acciones>
                <BotonAyuda @click="abrirGuia" />
                <button v-if="filtros.tipo === 'sin_conflicto' && totales.sin_conflicto.grupos > 0" type="button" class="btn btn-primary" :disabled="uniendoTodas" data-tour="r-unir-todas" @click="unirTodas">
                    <i class="align-middle me-1" :class="uniendoTodas ? 'ri-loader-4-line' : 'mdi mdi-call-merge'" /> {{ uniendoTodas ? 'Uniendo…' : 'Unir todas las copias' }}
                </button>
            </template>
        </PageHeader>

        <div class="card">
            <div class="card-header pb-0 border-bottom-0">
                <div class="d-flex flex-wrap align-items-end gap-3">
                    <ul class="nav nav-tabs nav-tabs-custom card-header-tabs border-bottom-0 flex-grow-1" role="tablist" data-tour="r-pestanas">
                        <li v-for="p in PESTANAS" :key="p.tipo" class="nav-item" role="presentation">
                            <button type="button" class="nav-link" :class="{ active: filtros.tipo === p.tipo }" role="tab" :aria-selected="filtros.tipo === p.tipo" @click="filtros.tipo = p.tipo">
                                <i :class="p.icono" class="align-bottom me-1" /> {{ p.etiqueta }}
                                <span class="badge rounded-pill ms-1 cifra" :class="p.tipo !== 'varios_casos' && totales[p.tipo].grupos ? 'bg-warning' : 'bg-soft-secondary text-secondary'">{{ cifra(totales[p.tipo].grupos) }}</span>
                            </button>
                        </li>
                    </ul>
                    <div class="pb-2" style="min-width: 16rem" data-tour="r-buscar">
                        <div class="input-group">
                            <span class="input-group-text bg-primary text-white border-primary"><i class="ri-search-line" /></span>
                            <input v-model="filtros.search" type="search" class="form-control" placeholder="Buscar número..." aria-label="Buscar número">
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-body border-top">
                <p class="text-muted small mb-3">{{ pestana.descripcion }}</p>
                <div class="table-responsive" data-tour="r-tabla">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Número Celular</th>
                                <th>{{ filtros.tipo === 'varios_casos' ? 'Casos' : 'Caso' }}</th>
                                <th class="text-center">Cantidad repetidos</th>
                                <th v-if="filtros.tipo === 'con_conflicto'" class="text-center">Campos distintos</th>
                                <th class="text-center">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <FilasCargando v-if="cargando" :columnas="columnas" />
                            <template v-else>
                                <tr v-for="(grupo, indice) in grupos.data" :key="`${grupo.id}-${grupo.numero}`">
                                    <td class="text-muted">{{ numero(indice) }}</td>
                                    <td class="fw-bold cifra">{{ grupo.numero }}</td>
                                    <td v-if="filtros.tipo === 'varios_casos'">
                                        <div class="d-flex flex-wrap gap-1">
                                            <span v-for="caso in grupo.casos" :key="caso" class="badge bg-soft-info text-info">{{ caso }}</span>
                                        </div>
                                    </td>
                                    <td v-else>{{ guion(grupo.caso) }}</td>
                                    <td class="text-center cifra">{{ cifra(grupo.repetidos) }}</td>
                                    <td v-if="filtros.tipo === 'con_conflicto'" class="text-center"><span class="badge bg-soft-warning text-warning cifra">{{ grupo.campos_en_conflicto }}</span></td>
                                    <td class="text-center" :data-tour="indice === 0 ? 'r-accion' : null">
                                        <template v-if="filtros.tipo === 'varios_casos'">
                                            <Link v-if="puede('telefonos.listar')" :href="route('telefonos.index', { filtro: 'numero', search: grupo.numero })" class="btn btn-sm btn-soft-secondary">
                                                <i class="ri-eye-fill align-bottom me-1" /> Ver repetidos
                                            </Link>
                                            <span v-else class="text-muted">—</span>
                                        </template>
                                        <button v-else type="button" class="btn btn-sm btn-soft-primary" @click="abrirGrupo(grupo)">
                                            <i class="mdi mdi-call-merge align-bottom me-1" /> {{ filtros.tipo === 'con_conflicto' ? 'Comparar y unir' : 'Revisar y unir' }}
                                        </button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <EstadoVacio v-if="!cargando && !grupos.data.length" :titulo="filtros.search ? 'No se encontraron números' : pestana.vacio" icono="ri-checkbox-circle-line" />
                <Paginacion :paginado="grupos" entidad="grupos" :deshabilitado="cargando" @ir="irAPagina" />
            </div>
        </div>

        <ModalUnirTelefonos v-model="modalUnir" :telefono-id="grupoAbierto" />
    </div>
</template>
