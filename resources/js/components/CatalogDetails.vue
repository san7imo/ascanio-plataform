<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { profileKindLabels, recordingRoleLabels } from '@/lib/catalog';
import { show as showWork } from '@/routes/works';
import type { CatalogKind, CatalogRecord } from '@/types/catalog';
defineProps<{
    catalogKind: CatalogKind;
    record: Partial<CatalogRecord>;
    workspaceId?: string;
}>();
const duration = (ms: number) =>
    `${Math.floor(ms / 60000)}:${String(Math.floor(ms / 1000) % 60).padStart(2, '0')}.${String(ms % 1000).padStart(3, '0')}`;
</script>
<template>
    <div class="grid min-w-0 gap-5">
        <template v-if="catalogKind === 'recording'"
            ><dl class="grid gap-2">
                <dt class="font-medium">Nombre de versión</dt>
                <dd>{{ record.version_name || 'Sin declarar' }}</dd>
                <dt class="font-medium">Duración</dt>
                <dd>
                    {{
                        record.duration_ms == null
                            ? 'Sin declarar'
                            : duration(record.duration_ms)
                    }}
                </dd>
                <dt class="font-medium">ISRC declarado</dt>
                <dd>{{ record.isrc || 'Sin declarar' }}</dd>
                <dt class="font-medium">Contenido explícito</dt>
                <dd>
                    {{
                        record.explicit == null
                            ? 'Sin declarar'
                            : record.explicit
                              ? 'Sí'
                              : 'No'
                    }}
                </dd>
            </dl>
            <section v-if="record.contributors">
                <h2 class="mb-2 font-semibold">Créditos declarados</h2>
                <ul class="grid gap-2">
                    <li
                        v-for="(c, i) in record.contributors"
                        :key="i"
                        class="break-words"
                    >
                        {{ c.credited_name }} ·
                        {{
                            c.role_name ||
                            recordingRoleLabels[c.role_code] ||
                            c.role_code
                        }}<span v-if="c.artist_name">
                            · {{ c.artist_name }}</span
                        >
                    </li>
                </ul>
                <p v-if="!record.contributors.length">Sin créditos añadidos.</p>
            </section>
            <section v-if="workspaceId && record.works">
                <h2 class="mb-2 font-semibold">Obras vinculadas</h2>
                <ul class="grid gap-2">
                    <li v-for="work in record.works" :key="work.id">
                        <Link
                            :href="showWork([workspaceId, work.id])"
                            class="break-words underline"
                            >{{ work.title }}</Link
                        >
                    </li>
                </ul>
                <p v-if="!record.works.length">Sin obras vinculadas.</p>
            </section></template
        ><template v-else
            ><dl class="grid gap-2">
                <dt class="font-medium">Tipo de perfil</dt>
                <dd>{{ profileKindLabels[record.kind || ''] }}</dd>
                <dt class="font-medium">Otros nombres</dt>
                <dd class="break-words">
                    {{ record.aliases?.join(' · ') || 'Sin otros nombres' }}
                </dd>
            </dl>
            <section v-if="record.members">
                <h2 class="mb-2 font-semibold">Integrantes declarados</h2>
                <ul class="grid gap-2">
                    <li
                        v-for="(m, i) in record.members"
                        :key="i"
                        class="break-words"
                    >
                        {{ m.credited_name }}
                    </li>
                </ul>
                <p v-if="!record.members.length">Sin integrantes añadidos.</p>
            </section>
            <section v-if="record.bio !== undefined">
                <h2 class="mb-2 font-semibold">Biografía</h2>
                <p class="break-words whitespace-pre-wrap">
                    {{ record.bio || 'Sin biografía añadida.' }}
                </p>
            </section></template
        >
    </div>
</template>
