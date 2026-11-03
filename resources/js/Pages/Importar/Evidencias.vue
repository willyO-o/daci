<script setup>
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import PageHeader from '@/Components/Layout/PageHeader.vue';
import PanelImportacion from '@/Components/Importar/PanelImportacion.vue';
import { cifra } from '@/Utils/formato';

const props = defineProps({
    totalEvidencias: { type: Number, default: 0 },
    totalArticulos: { type: Number, default: 0 },
    /** Tipos de artículo activos: [{ nombre, grupo }] */
    tipos: { type: Array, default: () => [] },
    /** `ReglasEvidencia::GRUPOS` */
    grupos: { type: Object, default: () => ({}) },
    columnas: { type: Array, default: () => [] },
    maxFilas: { type: Number, default: 3000 },
});

const actualizar = () => router.reload({ only: ['totalEvidencias', 'totalArticulos'] });

const CAMPOS = [
    { nombre: 'Una fila por artículo', detalle: 'Las filas con el mismo CÓDIGO forman una sola evidencia. Sin código, se agrupan por N.° de acta y fecha (o por fecha, lugar, CUD y funcionario): repita esos datos en cada fila.' },
    { nombre: 'FECHA', detalle: 'Obligatoria: dd/mm/aaaa, con la hora en la misma celda (dd/mm/aaaa hh:mm) o en la columna HORA. No puede ser futura.' },
    { nombre: 'LUGAR', detalle: 'Obligatorio.' },
    { nombre: 'TIPO', detalle: 'Obligatorio: el nombre de un tipo de artículo activo (ver la lista de abajo); da igual si tiene tildes o mayúsculas.' },
    { nombre: 'IMEI 1 / IMEI 2', detalle: 'Sólo celulares: de 14 a 16 dígitos. En Excel, dé a la columna formato de texto (si no, el IMEI se convierte en 3,56E+14 y pierde dígitos).' },
    { nombre: 'CUD, DIVISIÓN, CANTIDAD…', detalle: 'El CUD se vincula a su caso (si no existe, se crea). La división debe escribirse como figura en el sistema. La cantidad acepta coma o punto decimal.' },
];

const NOTAS = computed(() => [
    'CSV o Excel (.xlsx). En un CSV, el separador (punto y coma, coma o tabulador) y la codificación se detectan solos.',
    'Todo o nada: si una fila tiene un error no se importa ninguna; se muestran todos los errores con su número de fila para corregirlos y volver a subir el archivo.',
    'Un código que ya existe, o una evidencia con la misma fecha y acta (o lugar) ya registrada, se rechaza para no duplicarla.',
    `Hasta ${cifra(props.maxFilas)} filas por archivo. Los artículos se importan sin publicar, fotos ni recojo.`,
]);

const tiposPorGrupo = computed(() => Object.entries(props.grupos)
    .map(([grupo, datos]) => ({ grupo, etiqueta: datos.etiqueta, tipos: props.tipos.filter((t) => t.grupo === grupo).map((t) => t.nombre) }))
    .filter((g) => g.tipos.length));
</script>

<template>
    <div>
        <PageHeader titulo="Importar Evidencias" :migas="[{ etiqueta: 'Evidencias', ruta: 'evidencias.index' }, { etiqueta: 'Importar' }]" />

        <PanelImportacion
            titulo="Importación Masiva de Evidencias"
            :url="route('evidencias.importar.store')"
            acepta=".csv,.xlsx"
            formatos="CSV o XLSX"
            :campos="CAMPOS"
            :columnas="columnas"
            :notas="NOTAS"
            :plantilla="route('evidencias.importar.plantilla')"
            etiqueta-total="Total Evidencias"
            :total="totalEvidencias"
            ruta-volver="evidencias.index"
            etiqueta-volver="Ver evidencias"
            @importado="actualizar"
        />

        <div class="row">
            <div class="col-xl-8">
                <div class="card">
                    <div class="card-header d-flex align-items-center">
                        <h5 class="card-title mb-0 flex-grow-1">Tipos de artículo y sus columnas</h5>
                        <small class="text-muted">Artículos registrados: <span class="cifra fw-semibold">{{ cifra(totalArticulos) }}</span></small>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light"><tr><th>Grupo</th><th>Tipos (columna TIPO)</th><th>Columnas que usa</th></tr></thead>
                                <tbody>
                                    <tr v-for="g in tiposPorGrupo" :key="g.grupo">
                                        <td class="text-nowrap">{{ g.etiqueta }}</td>
                                        <td>{{ g.tipos.join(', ') }}</td>
                                        <td class="small text-muted">{{ grupos[g.grupo].campos.map((c) => c.replace('_', ' ').toUpperCase()).join(', ') }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <small class="text-muted d-block mt-2">
                            DESCRIPCIÓN, ESTADO FÍSICO y OBSERVACIONES sirven para todos (la descripción es obligatoria en materiales y otros). Una columna que el tipo no usa debe quedar vacía.
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
