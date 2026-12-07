<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import WorkspacePagination from '@/components/WorkspacePagination.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { edit, index } from '@/routes/works';
import { index as sharing } from '@/routes/works/sharing';
import type { WorkDetail, WorkRevision } from '@/types/work';
import type { Paginated, Workspace } from '@/types/workspace';
defineProps<{
    workspace: Workspace;
    work: WorkDetail;
    revisions: Paginated<WorkRevision> | null;
}>();
const roleNames: Record<string, string> = {
    composer: 'Compositor/a',
    lyricist: 'Letrista',
    arranger: 'Arreglista',
    translator: 'Adaptador/a o traductor/a',
};
</script>
<template>
    <Head :title="work.title" /><AppLayout
        :breadcrumbs="[{ title: 'Obras', href: index(workspace.id) }]"
    >
        <article class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <h1 class="text-2xl font-semibold break-words">{{ work.title }}</h1>
            <p class="text-sm">Borrador · Versión {{ work.version }}</p>
            <nav class="flex flex-wrap gap-4">
                <Link
                    v-if="work.can_update"
                    :href="edit([workspace.id, work.id])"
                    class="underline"
                    >Editar obra</Link
                ><Link
                    v-if="work.can_share"
                    :href="sharing([workspace.id, work.id])"
                    class="underline"
                    >Compartir obra</Link
                >
            </nav>
            <dl class="grid gap-2">
                <dt class="font-medium">Idioma declarado</dt>
                <dd>{{ work.language || 'Sin declarar' }}</dd>
                <dt class="font-medium">ISWC declarado</dt>
                <dd>{{ work.iswc || 'Sin declarar' }}</dd>
                <dt class="font-medium">Títulos alternativos</dt>
                <dd>
                    {{
                        work.alternate_titles.join(' · ') ||
                        'Sin títulos alternativos'
                    }}
                </dd>
            </dl>
            <section v-if="work.contributors">
                <h2 class="mb-3 text-lg font-semibold">Créditos declarados</h2>
                <ul class="grid gap-2">
                    <li v-for="(credit, i) in work.contributors" :key="i">
                        {{ credit.credited_name }} · {{ credit.role_name }}
                    </li>
                </ul>
                <p v-if="!work.contributors.length">Sin créditos añadidos.</p>
            </section>
            <section v-if="work.projection === 'editor'">
                <h2 class="mb-3 text-lg font-semibold">Letra</h2>
                <p class="break-words whitespace-pre-wrap">
                    {{ work.lyrics || 'Sin letra añadida.' }}
                </p>
            </section>
            <p class="text-sm text-muted-foreground">
                Los créditos no asignan porcentajes, titularidad, representación
                ni acceso a otras obras. Este borrador no es un registro
                aceptado por una sociedad.
            </p>
            <section v-if="revisions" class="grid gap-3">
                <h2 class="text-lg font-semibold">Historial de revisiones</h2>
                <details
                    v-for="revision in revisions.data"
                    :key="revision.version"
                    class="min-w-0 rounded-md border p-3"
                >
                    <summary>
                        Versión {{ revision.version }} ·
                        {{ revision.recorded_at }} ({{ workspace.timezone }})
                    </summary>
                    <div class="mt-4 grid gap-3 text-sm">
                        <p class="font-medium break-words">
                            {{ revision.snapshot.title }}
                        </p>
                        <p>
                            {{
                                revision.snapshot.language ||
                                'Idioma sin declarar'
                            }}
                            ·
                            {{ revision.snapshot.iswc || 'ISWC sin declarar' }}
                        </p>
                        <p
                            v-if="revision.snapshot.alternate_titles.length"
                            class="break-words"
                        >
                            Títulos alternativos:
                            {{ revision.snapshot.alternate_titles.join(' · ') }}
                        </p>
                        <ul
                            v-if="revision.snapshot.contributors?.length"
                            class="grid gap-1"
                        >
                            <li
                                v-for="(credit, i) in revision.snapshot
                                    .contributors"
                                :key="i"
                                class="break-words"
                            >
                                {{ credit.credited_name }} ·
                                {{
                                    roleNames[credit.role_code] ||
                                    credit.role_code
                                }}
                            </li>
                        </ul>
                        <p v-else>Sin créditos en esta revisión.</p>
                        <p class="break-words whitespace-pre-wrap">
                            {{
                                revision.snapshot.lyrics ||
                                'Sin letra en esta revisión.'
                            }}
                        </p>
                    </div>
                </details>
                <WorkspacePagination v-bind="revisions" />
            </section>
        </article>
    </AppLayout>
</template>
