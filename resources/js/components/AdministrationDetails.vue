<script setup lang="ts">
import {
    conditionLabels,
    percentageLabel,
    territoryName,
} from '@/lib/ownerships';
import { download } from '@/routes/documents';
import type { AdministrationSnapshot } from '@/types/administration';
defineProps<{ snapshot: AdministrationSnapshot; workspaceId: string }>();
</script>
<template>
    <div class="grid min-w-0 gap-5">
        <dl class="grid gap-2">
            <dt class="font-medium">Mandante e interés fuente</dt>
            <dd class="break-words">
                {{ snapshot.source.mandant_name }} ·
                {{ percentageLabel(snapshot.base_percentage) }} del total de la
                obra.
            </dd>
            <dt class="font-medium">Administrador declarado</dt>
            <dd class="break-words">
                {{ snapshot.administrator?.name || 'Sin declarar' }}
            </dd>
            <dt class="font-medium">Porcentaje administrado del interés</dt>
            <dd>{{ percentageLabel(snapshot.percentage) }}</dd>
            <dt class="font-medium">
                Equivalente exacto sobre la obra · calculado
            </dt>
            <dd class="break-all">
                {{ percentageLabel(snapshot.equivalent_work_percentage) }}
            </dd>
            <dt class="font-medium">Territorio del borrador</dt>
            <dd class="break-words">
                {{
                    snapshot.territory_mode === 'worldwide'
                        ? 'Mundial (elección expresa)'
                        : snapshot.territory_mode === 'countries'
                          ? snapshot.country_codes.map(territoryName).join(', ')
                          : 'Sin declarar'
                }}
            </dd>
            <dt class="font-medium">Vigencia declarada · fechas inclusivas</dt>
            <dd>
                {{ snapshot.valid_from || 'Inicio sin declarar' }} ·
                {{
                    snapshot.end_mode === 'open'
                        ? 'Sin fecha de fin (elección expresa)'
                        : snapshot.valid_until || 'Fin sin declarar'
                }}
            </dd>
            <dt class="font-medium">
                Procedencia y observaciones de preparación
            </dt>
            <dd class="break-words whitespace-pre-wrap">
                {{ snapshot.source_note || 'Sin detalle de procedencia' }}
            </dd>
        </dl>
        <section class="grid gap-2 rounded-md border p-3 text-sm">
            <h2 class="font-semibold">Alcance de la fuente conservada</h2>
            <p class="break-words">
                {{
                    snapshot.source.territory_mode === 'worldwide'
                        ? 'Mundial'
                        : snapshot.source.country_codes
                              .map(territoryName)
                              .join(', ')
                }}
                · {{ snapshot.source.valid_from }} ·
                {{ snapshot.source.valid_until || 'Sin fecha de fin' }}.
            </p>
            <p class="break-all">
                Revisión fuente: {{ snapshot.source.revision_id }}
            </p>
        </section>
        <section v-if="snapshot.requirements?.length" class="grid gap-2">
            <h2 class="font-semibold">Condiciones obligatorias declaradas</h2>
            <p
                v-for="r in snapshot.requirements"
                :key="r.document_version_id + r.code"
                class="break-words"
            >
                {{ conditionLabels[r.code] }} · {{ r.description }}
            </p>
        </section>
        <section v-if="snapshot.evidence !== undefined" class="grid gap-3">
            <h2 class="font-semibold">Fuentes propias del mandato</h2>
            <ul class="grid gap-3">
                <li
                    v-for="v in snapshot.evidence"
                    :key="v.version_id"
                    class="min-w-0 rounded-md border p-3 text-sm"
                >
                    <p class="break-words">
                        {{ v.title }} · Versión {{ v.number }} ·
                        {{ v.filename }}
                    </p>
                    <p>
                        {{
                            v.scan_status === 'clean'
                                ? 'Análisis limpio'
                                : 'Archivo no disponible'
                        }}
                    </p>
                    <p class="break-all">SHA-256: {{ v.sha256 }}</p>
                    <a
                        v-if="v.can_download"
                        :href="
                            download([workspaceId, v.document_id, v.version_id])
                                .url
                        "
                        class="underline"
                        >Descargar versión autorizada</a
                    >
                </li>
            </ul>
            <p v-if="!snapshot.evidence.length">
                Sin fuente documental vinculada. La titularidad no prueba por sí
                sola facultad de administrar.
            </p>
        </section>
        <p v-else class="text-sm">
            Consultar fuentes requiere acceso independiente a Documents.
        </p>
    </div>
</template>
