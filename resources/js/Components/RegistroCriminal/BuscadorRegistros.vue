<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { definicionFiltro } from '@/Utils/registroCriminal';

/**
 * «Filtrar por» y el campo de búsqueda de Registro Criminal y Faltas y Contravenciones (listados y consultas). El campo
 * cambia con el filtro: texto, lista (nacionalidad, género, estado civil, división), rango de edad o fecha. Siempre
 * deja el valor en `search` con el formato que espera el servidor (`App\Support\Antecedentes\BuscadorRegistros`):
 * la opción tal cual, la edad como «18-30» y la fecha como dd-mm-aaaa.
 *
 *   <BuscadorRegistros v-model:filtro="filtros.filtro" v-model:search="filtros.search" :grupos="filtrosBusqueda">
 *       <template #boton><button type="submit" class="btn btn-primary">Buscar</button></template>
 *   </BuscadorRegistros>
 */
const props = defineProps({
    grupos: { type: Array, required: true },
    placeholder: { type: String, default: 'Buscar registro...' },
    /** Ícono de lupa al inicio del campo (listados, que buscan al escribir). */
    conIcono: { type: Boolean, default: false },
});

const filtro = defineModel('filtro', { type: String, default: '' });
const search = defineModel('search', { type: String, default: '' });

const definicion = computed(() => definicionFiltro(props.grupos, filtro.value));
const tipo = computed(() => definicion.value?.tipo ?? 'texto');
const etiqueta = computed(() => definicion.value?.etiqueta ?? 'Buscar registro');

const edad = reactive({ desde: '', hasta: '' });
const fecha = ref('');

// Un valor de otro tipo no sirve con el filtro nuevo (un nombre no es una nacionalidad): se limpia.
watch(tipo, () => {
    search.value = '';
});

watch(search, (valor) => {
    if (!valor) {
        edad.desde = '';
        edad.hasta = '';
        fecha.value = '';
    }
});

watch(edad, ({ desde, hasta }) => {
    if (tipo.value === 'edad') {
        search.value = desde === '' && hasta === '' ? '' : `${desde}-${hasta}`;
    }
});

// El selector de fecha da aaaa-mm-dd; el servidor (y la auditoría) usan dd-mm-aaaa, como antes.
watch(fecha, (iso) => {
    if (tipo.value === 'fecha') {
        search.value = iso ? iso.split('-').reverse().join('-') : '';
    }
});
</script>

<template>
    <div class="row g-2 align-items-start">
        <div class="col-md-5">
            <select v-model="filtro" class="form-select" aria-label="Filtrar por" data-tour="filtro">
                <option value="">Filtrar por</option>
                <optgroup v-for="grupo in grupos" :key="grupo.grupo" :label="grupo.grupo">
                    <option v-for="opcion in grupo.filtros" :key="opcion.valor" :value="opcion.valor">{{ opcion.etiqueta }}</option>
                </optgroup>
            </select>
        </div>
        <div class="col-md-7">
            <div class="input-group" data-tour="texto">
                <span v-if="conIcono" class="input-group-text bg-primary text-white border-primary"><i class="ri-search-line" /></span>

                <select v-if="tipo === 'opcion'" v-model="search" class="form-select" :aria-label="etiqueta">
                    <option value="">Elija {{ etiqueta.toLowerCase() }}...</option>
                    <option v-for="opcion in definicion.opciones" :key="opcion.valor" :value="opcion.valor">{{ opcion.etiqueta }}</option>
                </select>

                <template v-else-if="tipo === 'edad'">
                    <input v-model="edad.desde" type="number" min="0" max="120" class="form-control" placeholder="Desde" aria-label="Edad desde">
                    <span class="input-group-text">a</span>
                    <input v-model="edad.hasta" type="number" min="0" max="120" class="form-control" placeholder="Hasta" aria-label="Edad hasta">
                    <span class="input-group-text">años</span>
                </template>

                <input v-else-if="tipo === 'fecha'" v-model="fecha" type="date" class="form-control" :aria-label="etiqueta">

                <input
                    v-else
                    v-model="search"
                    type="search"
                    class="form-control"
                    :inputmode="tipo === 'numero' ? 'numeric' : undefined"
                    :placeholder="definicion?.ejemplo ?? (definicion ? `${etiqueta}...` : placeholder)"
                    :aria-label="etiqueta"
                >

                <slot name="boton" />
            </div>
            <div v-if="definicion?.ayuda" class="form-text">{{ definicion.ayuda }}</div>
        </div>
    </div>
</template>
