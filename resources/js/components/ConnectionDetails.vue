<script setup lang="ts">
import {
    affiliationLabels,
    relationshipLabels,
    scopeLabels,
} from '@/lib/connections';
import { download } from '@/routes/documents';
import type { ConnectionKind, ConnectionRecord } from '@/types/connection';
defineProps<{
    connectionKind: ConnectionKind;
    record: Partial<ConnectionRecord>;
    workspaceId: string;
}>();
</script>
<template>
    <div class="grid min-w-0 gap-5">
        <dl class="grid gap-2">
            <dt class="font-medium">Tipo declarado</dt>
            <dd>
                {{
                    connectionKind === 'relationship'
                        ? relationshipLabels[record.relationship_type || '']
                        : affiliationLabels[record.affiliation_type || '']
                }}
            </dd>
            <template v-if="connectionKind === 'relationship'"
                ><dt class="font-medium">Facultades declaradas</dt>
                <dd class="break-words whitespace-pre-wrap">
                    {{ record.authority || 'Sin declarar' }}
                </dd>
                <dt class="font-medium">Alcance declarado</dt>
                <dd class="break-words">
                    {{ scopeLabels[record.scope_kind || '']
                    }}<span v-if="record.scope_label">
                        · {{ record.scope_label }}</span
                    ><span v-else-if="record.scope_kind !== 'party'">
                        · Recurso reservado</span
                    >
                </dd></template
            >
            <template v-else
                ><dt class="font-medium">Referencia de afiliación</dt>
                <dd class="break-words">
                    {{ record.membership_reference || 'Sin declarar' }}
                </dd>
                <dt class="font-medium">Alcance de derechos declarado</dt>
                <dd class="break-words whitespace-pre-wrap">
                    {{ record.rights_scope || 'Sin declarar' }}
                </dd></template
            >
            <dt class="font-medium">Territorio declarado</dt>
            <dd class="break-words whitespace-pre-wrap">
                {{ record.territory || 'Sin declarar' }}
            </dd>
            <dt class="font-medium">Vigencia declarada</dt>
            <dd>
                {{ record.valid_from || 'Inicio no declarado' }} ·
                {{ record.valid_until || 'Fin no declarado' }}
            </dd>
            <dt class="font-medium">Procedencia</dt>
            <dd class="break-words whitespace-pre-wrap">
                {{ record.source_note || 'Sin detalle de procedencia' }}
            </dd>
        </dl>
        <section v-if="record.evidence !== undefined" class="grid gap-3">
            <h2 class="font-semibold">Evidencia de esta revisión</h2>
            <ul class="grid gap-3">
                <li
                    v-for="v in record.evidence"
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
            <p v-if="!record.evidence.length" class="text-sm">
                Sin evidencia vinculada a esta revisión.
            </p>
        </section>
    </div>
</template>
