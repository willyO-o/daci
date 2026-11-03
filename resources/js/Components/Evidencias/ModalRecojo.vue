<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import BaseModal from '@/Components/Ui/BaseModal.vue';
import CampoError from '@/Components/Ui/CampoError.vue';
import SubirArchivos from '@/Components/Ui/SubirArchivos.vue';
import { tituloArticulo } from '@/Utils/evidencias';
import { fechaInput, hoyIso } from '@/Utils/formato';

/**
 * Registra que el ciudadano recogió un artículo (`evidencias.recojo.store`): quién, cuándo, quién entrega,
 * observaciones y el acta de entrega (documento interno). El artículo sale del portal si estaba publicado.
 */
const props = defineProps({
    modelValue: { type: Boolean, default: false },
    /** Artículo a entregar (con `tipo`). */
    articulo: { type: Object, default: null },
    /** Fecha y hora de la evidencia: el recojo no puede ser anterior. */
    fechaEvidencia: { type: String, default: null },
    maxMbDocumento: { type: Number, default: 10 },
});

const emit = defineEmits(['update:modelValue']);

const abierto = computed({ get: () => props.modelValue, set: (valor) => emit('update:modelValue', valor) });
const hoy = hoyIso();

const form = useForm({ fecha: hoy, nombre: '', ci: '', celular: '', funcionario: '', observaciones: '', acta: [] });

const alAbrir = () => {
    form.reset();
    form.clearErrors();
};

const guardar = () => {
    form.transform((d) => ({ ...d, acta: d.acta[0] ?? null })).post(route('evidencias.recojo.store', props.articulo.id), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => (abierto.value = false),
    });
};
</script>

<template>
    <BaseModal v-model="abierto" titulo="Registrar recojo del artículo" tamano="lg" estatico @abierto="alAbrir">
        <form v-if="articulo" id="form-recojo" novalidate @submit.prevent="guardar">
            <p class="text-muted mb-3">
                <i class="ri-information-line align-middle me-1" />
                {{ tituloArticulo(articulo) }}<template v-if="articulo.imei_1"> · IMEI <span class="cifra">{{ articulo.imei_1 }}</span></template><template v-else-if="articulo.numero_serie"> · Serie <span class="cifra">{{ articulo.numero_serie }}</span></template>
            </p>
            <div class="row g-3">
                <div class="col-md-8">
                    <label for="recojo_nombre" class="form-label">Nombre de quien recoge <span class="text-danger">*</span></label>
                    <input id="recojo_nombre" v-model="form.nombre" v-mayuscula type="text" maxlength="140" class="form-control" :class="{ 'is-invalid': form.errors.nombre }" placeholder="Nombre completo">
                    <CampoError :mensaje="form.errors.nombre" />
                </div>
                <div class="col-md-4">
                    <label for="recojo_ci" class="form-label">CI <span class="text-danger">*</span></label>
                    <input id="recojo_ci" v-model="form.ci" v-mayuscula type="text" maxlength="20" autocomplete="off" class="form-control cifra" :class="{ 'is-invalid': form.errors.ci }" placeholder="Ej: 1234567 LP">
                    <CampoError :mensaje="form.errors.ci" />
                </div>
                <div class="col-md-4">
                    <label for="recojo_celular" class="form-label">Celular</label>
                    <input id="recojo_celular" v-model="form.celular" v-solo-numeros type="text" inputmode="numeric" maxlength="20" class="form-control cifra" :class="{ 'is-invalid': form.errors.celular }">
                    <CampoError :mensaje="form.errors.celular" />
                </div>
                <div class="col-md-4">
                    <label for="recojo_fecha" class="form-label">Fecha del recojo <span class="text-danger">*</span></label>
                    <input id="recojo_fecha" v-model="form.fecha" type="date" :min="fechaInput(fechaEvidencia)" :max="hoy" class="form-control" :class="{ 'is-invalid': form.errors.fecha }">
                    <CampoError :mensaje="form.errors.fecha" />
                </div>
                <div class="col-md-4">
                    <label for="recojo_funcionario" class="form-label">Funcionario que entrega</label>
                    <input id="recojo_funcionario" v-model="form.funcionario" v-mayuscula type="text" maxlength="200" class="form-control" :class="{ 'is-invalid': form.errors.funcionario }" placeholder="Grado y nombre">
                    <CampoError :mensaje="form.errors.funcionario" />
                </div>
                <div class="col-12">
                    <label for="recojo_observaciones" class="form-label">Observaciones</label>
                    <textarea id="recojo_observaciones" v-model="form.observaciones" rows="2" maxlength="500" class="form-control" :class="{ 'is-invalid': form.errors.observaciones }" />
                    <CampoError :mensaje="form.errors.observaciones" />
                </div>
                <div class="col-12">
                    <span class="form-label d-block">Acta de entrega <i class="ri-lock-line text-muted" title="Documento interno: nunca se publica" /></span>
                    <SubirArchivos v-model="form.acta" :maximo="1" :multiple="false" :tamano-maximo-mb="maxMbDocumento" acepta="application/pdf,image/jpeg,image/png,image/webp" texto="PDF o imagen (opcional)" :error="form.errors.acta" />
                </div>
            </div>
            <small class="d-block text-muted mt-3">Si el artículo estaba publicado o en revisión, sale del portal ciudadano.</small>
        </form>
        <template #pie="{ cerrar }">
            <button type="button" class="btn btn-light" :disabled="form.processing" @click="cerrar">Cancelar</button>
            <button type="submit" form="form-recojo" class="btn btn-primary" :disabled="form.processing">
                <span v-if="form.processing" class="spinner-border spinner-border-sm me-1" aria-hidden="true" /> Registrar recojo
            </button>
        </template>
    </BaseModal>
</template>
