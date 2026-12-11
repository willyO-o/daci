<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import BaseModal from '@/Components/Ui/BaseModal.vue';
import CampoError from '@/Components/Ui/CampoError.vue';
import { useNotificacion } from '@/Composables/useNotificacion';
import { fechaHora, guion, nombreCompleto } from '@/Utils/formato';
import { guiaUnirTelefonos } from '@/Utils/guias';
import { http } from '@/Utils/http';

/**
 * «Comparar y unir» un grupo de teléfonos repetidos (mismo número, mismo caso): los registros lado a lado, los campos
 * que dicen cosas distintas resaltados y, por cada campo, el valor final. Se elige con un clic sobre el valor de un
 * registro o se corrige escribiendo. Se conserva el más antiguo; los demás se eliminan de forma recuperable.
 */
const props = defineProps({
    modelValue: { type: Boolean, default: false },
    /** Cualquier registro del grupo (el listado manda el más antiguo). */
    telefonoId: { type: Number, default: null },
});

const emit = defineEmits(['update:modelValue']);

const abierto = computed({
    get: () => props.modelValue,
    set: (valor) => emit('update:modelValue', valor),
});

const { confirmar, errorDeRespuesta } = useNotificacion();

const CAMPOS = [
    { campo: 'numero_celular', etiqueta: 'Número celular', largo: 25 },
    { campo: 'persona_caso', etiqueta: 'Persona del caso', largo: 255 },
    { campo: 'empresa', etiqueta: 'Empresa', largo: 150 },
    { campo: 'respuesta_requerimiento', etiqueta: 'Respuesta requerimiento', largo: 255 },
    { campo: 'persona_id', etiqueta: 'Persona vinculada', persona: true },
    { campo: 'informacion', etiqueta: 'Información', largo: 255 },
    { campo: 'callapp', etiqueta: 'CallApp', largo: 150 },
    { campo: 'truecall', etiqueta: 'TrueCall', largo: 150 },
    { campo: 'uninet', etiqueta: 'UniNet', largo: 150 },
];

const grupo = ref(null);
const cargando = ref(false);
const form = useForm({ registros: [], ...Object.fromEntries(CAMPOS.map(({ campo }) => [campo, null])) });

const filas = computed(() => grupo.value?.registros ?? []);
const principal = computed(() => filas.value[0] ?? null);
const vacio = (valor) => valor === null || valor === undefined || String(valor).trim() === '';

/** El número sólo «choca» si está escrito de formas distintas; los demás campos, según el servidor. */
const enConflicto = (campo) => (campo === 'numero_celular'
    ? new Set(filas.value.map((fila) => fila.numero_celular)).size > 1
    : grupo.value?.conflictos.includes(campo));

/** Una persona eliminada no llega en la relación: se muestra por su id para no perder la opción. */
const personaDe = (fila) => fila.persona ?? { id: fila.persona_id, nombres: `Persona #${fila.persona_id}`, apellidos: '(eliminada)', ci: null };

const personas = computed(() => {
    const unicas = new Map();
    filas.value.filter((fila) => !vacio(fila.persona_id)).forEach((fila) => unicas.set(fila.persona_id, personaDe(fila)));

    return [...unicas.values()];
});

const imeisFinales = computed(() => {
    const unicos = new Map();
    filas.value.flatMap((fila) => fila.imeis ?? []).forEach((imei) => unicos.set(imei.id, imei));

    return [...unicos.values()];
});

/** Primer campo en conflicto: lo señala la guía. */
const primerConflicto = computed(() => CAMPOS.find(({ campo }) => enConflicto(campo))?.campo ?? null);

const elegido = (campo, fila) => !vacio(fila[campo]) && String(form[campo] ?? '') === String(fila[campo]);
const elegir = (campo, fila) => {
    form[campo] = fila[campo];
    form.clearErrors(campo);
};

const cargar = async () => {
    grupo.value = null;
    form.clearErrors();
    cargando.value = true;
    try {
        const { data } = await http.get(route('telefonos.repetidos.show', props.telefonoId));
        grupo.value = data;
        form.defaults({ registros: data.registros.map((fila) => fila.id), ...data.valores });
        form.reset();
    } catch (err) {
        abierto.value = false;
        errorDeRespuesta(err);
    } finally {
        cargando.value = false;
    }
};

watch(() => props.modelValue, (valor) => {
    if (valor && props.telefonoId) {
        cargar();
    }
});

const unir = async () => {
    const ok = await confirmar({
        titulo: `¿Unir ${filas.value.length} registros repetidos del número ${principal.value.numero_celular}?`,
        texto: `Se conserva el registro #${principal.value.id} con los valores elegidos y recibe todos los IMEI. Los demás se eliminan de forma recuperable y todo queda en la Auditoría de cambios.`,
        confirmar: 'Sí, unir',
    });

    if (ok) {
        form.post(route('telefonos.repetidos.unir', principal.value.id), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (abierto.value = false),
        });
    }
};
</script>

<template>
    <BaseModal v-model="abierto" titulo="Comparar y unir teléfonos" tamano="xl" estatico desplazable :guia="guiaUnirTelefonos">
        <div v-if="cargando || !grupo" class="text-center py-5"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Cargando…</span></div></div>
        <template v-else-if="filas.length < 2">
            <p class="text-muted text-center py-4 mb-0">Este número ya no está repetido en este caso.</p>
        </template>
        <template v-else>
            <div class="d-flex flex-wrap gap-3 align-items-center mb-3" data-tour="u-resumen">
                <div><span class="text-muted small d-block">Número</span><span class="fw-bold cifra fs-15">{{ principal.numero_celular }}</span></div>
                <div><span class="text-muted small d-block">Caso</span><span class="fw-medium">{{ guion(principal.caso_vinculado?.codigo ?? principal.caso) }}</span></div>
                <div><span class="text-muted small d-block">Cantidad repetidos</span><span class="fw-medium cifra">{{ filas.length }}</span></div>
                <span v-if="!grupo.conflictos.length" class="badge bg-soft-success text-success ms-auto">Sin datos en conflicto</span>
                <span v-else class="badge bg-soft-warning text-warning ms-auto">{{ grupo.conflictos.length }} campo(s) con valores distintos</span>
            </div>

            <div v-if="form.errors.registros" class="alert alert-danger py-2" role="alert">{{ form.errors.registros }}</div>
            <p class="small text-muted">Haga clic en el valor de un registro para usarlo, o escriba el valor correcto en <strong>Valor final</strong>.</p>

            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle mb-0 tabla-unir">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">Campo</th>
                            <th v-for="(fila, indice) in filas" :key="fila.id" scope="col" :data-tour="indice === 0 ? 'u-conserva' : null">
                                <span class="cifra">Registro #{{ fila.id }}</span>
                                <span v-if="indice === 0" class="badge bg-soft-primary text-primary ms-1">Se conserva</span>
                                <small class="d-block text-muted fw-normal cifra">{{ fechaHora(fila.created_at) }}</small>
                            </th>
                            <th scope="col" class="columna-final" data-tour="u-final">Valor final</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="{ campo, etiqueta, largo, persona } in CAMPOS" :key="campo" :class="{ 'table-warning': enConflicto(campo) }" :data-tour="campo === primerConflicto ? 'u-conflicto' : null">
                            <th scope="row" class="fw-medium text-nowrap">
                                {{ etiqueta }}
                                <i v-if="enConflicto(campo)" class="ri-error-warning-line text-warning align-middle ms-1" title="Los registros dicen cosas distintas" />
                            </th>
                            <td v-for="(fila, indice) in filas" :key="fila.id" :data-tour="campo === 'numero_celular' && indice === 0 ? 'u-valor' : null">
                                <span v-if="vacio(fila[campo])" class="text-muted">—</span>
                                <button
                                    v-else
                                    type="button"
                                    class="btn btn-sm w-100 text-start text-wrap valor"
                                    :class="elegido(campo, fila) ? 'btn-soft-primary' : 'btn-light'"
                                    :aria-pressed="elegido(campo, fila)"
                                    @click="elegir(campo, fila)"
                                >
                                    <template v-if="persona">{{ nombreCompleto(personaDe(fila)) }}<small v-if="fila.persona?.ci" class="d-block cifra">C.I. {{ fila.persona.ci }}</small></template>
                                    <span v-else :class="{ cifra: campo === 'numero_celular' }">{{ fila[campo] }}</span>
                                </button>
                            </td>
                            <td class="columna-final">
                                <select v-if="persona" v-model="form.persona_id" class="form-select form-select-sm" :class="{ 'is-invalid': form.errors.persona_id }" :aria-label="`Valor final de ${etiqueta}`">
                                    <option :value="null">Ninguna</option>
                                    <option v-for="p in personas" :key="p.id" :value="p.id">{{ nombreCompleto(p) }}{{ p.ci ? ` (${p.ci})` : '' }}</option>
                                </select>
                                <input
                                    v-else
                                    v-model="form[campo]"
                                    type="text"
                                    class="form-control form-control-sm"
                                    :class="{ 'is-invalid': form.errors[campo], cifra: campo === 'numero_celular' }"
                                    :maxlength="largo"
                                    :aria-label="`Valor final de ${etiqueta}`"
                                >
                                <CampoError :mensaje="form.errors[campo]" />
                            </td>
                        </tr>
                        <tr data-tour="u-imeis">
                            <th scope="row" class="fw-medium">IMEIs</th>
                            <td v-for="fila in filas" :key="fila.id">
                                <span v-for="imei in fila.imeis" :key="imei.id" class="badge badge-outline-secondary cifra me-1">{{ imei.imei }}</span>
                                <span v-if="!fila.imeis?.length" class="text-muted">—</span>
                            </td>
                            <td class="columna-final">
                                <span v-for="imei in imeisFinales" :key="imei.id" class="badge badge-outline-primary cifra me-1">{{ imei.imei }}</span>
                                <small v-if="!imeisFinales.length" class="text-muted">Sin IMEIs</small>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <template #pie="{ cerrar }">
            <button type="button" class="btn btn-secondary" @click="cerrar"><i class="ri-close-line align-middle me-1" /> Cancelar</button>
            <button v-if="grupo && filas.length > 1" type="button" class="btn btn-primary" :disabled="form.processing" data-tour="u-unir" @click="unir">
                <i class="align-middle me-1" :class="form.processing ? 'ri-loader-4-line' : 'mdi mdi-call-merge'" /> {{ form.processing ? 'Uniendo…' : `Unir ${filas.length} repetidos` }}
            </button>
        </template>
    </BaseModal>
</template>

<style scoped>
.tabla-unir th[scope='col'],
.tabla-unir td {
    min-width: 11rem;
}

.tabla-unir .columna-final {
    min-width: 15rem;
    background-color: var(--vz-light);
}

.tabla-unir .valor {
    white-space: normal;
    word-break: break-word;
}
</style>
