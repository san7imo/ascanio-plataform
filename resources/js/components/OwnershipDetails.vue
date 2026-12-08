<script setup lang="ts">
import {
    allocationLabels,
    conditionLabels,
    percentageLabel,
    territoryName,
} from '@/lib/ownerships';
import { download } from '@/routes/documents';
import type { OwnershipSnapshot } from '@/types/ownership';
defineProps<{
    snapshot: Omit<OwnershipSnapshot, 'work_id' | 'work_title'>;
    workspaceId: string;
}>();
</script>
<template>
    <div class="grid min-w-0 gap-5">
        <section class="grid gap-3" aria-label="Titulares declarados">
            <h2 class="font-semibold">
                Titulares ·
                {{
                    snapshot.base === 'whole_master'
                        ? 'base total del master'
                        : 'base total de la composición'
                }}
                (100%)
            </h2>
            <ul class="grid gap-2">
                <li
                    v-for="h in snapshot.holders"
                    :key="h.tenant_party_id"
                    class="flex flex-wrap justify-between gap-2 rounded-md border p-3"
                >
                    <span class="min-w-0 break-words">{{ h.party_name }}</span
                    ><span class="font-medium">{{
                        percentageLabel(h.percentage)
                    }}</span>
                </li>
            </ul>
            <p v-if="!snapshot.holders.length">
                Todavía no hay titulares declarados.
            </p>
            <p>
                {{ allocationLabels[snapshot.allocation.state] }} · Suma
                conocida: {{ percentageLabel(snapshot.allocation.known_total)
                }}<span v-if="snapshot.allocation.unknown_count">
                    · {{ snapshot.allocation.unknown_count }} sin
                    porcentaje</span
                >
            </p>
        </section>
        <dl class="grid gap-2">
            <dt class="font-medium">Territorio declarado</dt>
            <dd class="break-words">
                {{
                    snapshot.territory_mode === 'worldwide'
                        ? 'Mundial (elección expresa)'
                        : snapshot.territory_mode === 'countries'
                          ? snapshot.country_codes
                                .map((c) => `${territoryName(c)} (${c})`)
                                .join(', ')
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
            <h2 class="font-semibold">Fuentes de esta revisión</h2>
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
                Sin fuente documental vinculada. Se necesitará evidencia
                disponible para la revisión interna.
            </p>
        </section>
        <p v-else class="text-sm">
            Consultar fuentes requiere acceso independiente a Documents.
        </p>
    </div>
</template>
