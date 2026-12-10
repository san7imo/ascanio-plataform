<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import AdministrationDetails from '@/components/AdministrationDetails.vue';
import AdministrationReviewForm from '@/components/AdministrationReviewForm.vue';
import { Button } from '@/components/ui/button';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import WorkspacePagination from '@/components/WorkspacePagination.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    ownershipStates,
    conditionLabels,
    decisionLabels,
} from '@/lib/ownerships';
import { edit, index, correct } from '@/routes/composition-administrations';
import type {
    AdministrationRecord,
    AdministrationRevision,
} from '@/types/administration';
import type { OwnershipReview } from '@/types/ownership';
import type { Workspace, Paginated } from '@/types/workspace';
defineProps<{
    workspace: Workspace;
    record: AdministrationRecord;
    revisions: Paginated<AdministrationRevision>;
    reviews: Paginated<OwnershipReview>;
    mfaReady: boolean;
}>();
</script>
<template>
    <Head :title="record.work_title" /><AppLayout
        :breadcrumbs="[
            {
                title: 'Administración de composiciones',
                href: index(workspace.id).url,
            },
        ]"
    >
        <article class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <h1 class="text-2xl font-semibold break-words">
                {{ record.work_title }}
            </h1>
            <p>
                {{ ownershipStates[record.status] }} · Revisión
                {{ record.version }}
            </p>
            <p class="text-sm text-muted-foreground">
                El porcentaje se expresa sobre el interés exacto del mandante;
                su equivalente calculado no cambia la titularidad ni es un fee.
                Confirmar congela sin activar. La revisión interna no certifica
                validez jurídica; una corrección conserva el expediente
                anterior.
            </p>
            <Link
                v-if="record.can_update"
                :href="edit([workspace.id, record.id])"
                class="underline"
                >Editar borrador</Link
            >
            <AdministrationDetails
                :snapshot="record"
                :workspace-id="workspace.id"
            />
            <p v-if="record.activated_at" class="text-sm">
                Activación registrada: {{ record.activated_at }} ({{
                    workspace.timezone
                }}). Su alcance está limitado a las fechas declaradas.
            </p>

            <p v-if="record.is_preparer" class="text-sm">
                Preparaste o editaste esta versión: otro operador autorizado
                debe revisarla y activarla.
            </p>
            <section
                v-if="
                    record.preparation_blockers.length &&
                    record.status === 'draft'
                "
                class="grid gap-2 rounded-lg border p-4"
            >
                <h2 class="font-semibold">Pendientes para confirmar</h2>
                <ul class="list-inside list-disc">
                    <li v-for="b in record.preparation_blockers" :key="b">
                        {{ b }}
                    </li>
                </ul>
            </section>
            <AdministrationReviewForm
                v-if="record.can_review || record.can_activate"
                :key="record.id + record.status + record.version"
                :record="record"
                :workspace-id="workspace.id"
                :mfa-ready="mfaReady"
            />
            <Button
                v-if="record.can_correct"
                variant="secondary"
                class="justify-self-start"
                @click="
                    router.post(correct([workspace.id, record.id]).url, {
                        version: record.version,
                    })
                "
                >Preparar nueva versión para corrección</Button
            >
            <section v-if="reviews.data.length" class="grid gap-3">
                <h2 class="text-lg font-semibold">
                    Revisiones documentales registradas
                </h2>
                <details
                    v-for="(r, i) in reviews.data"
                    :key="i"
                    class="min-w-0 rounded-lg border p-4"
                >
                    <summary>
                        {{
                            r.decision === 'confirmed'
                                ? 'Confirmación interna'
                                : 'Observaciones'
                        }}
                        · {{ r.recorded_at }} ({{ workspace.timezone }})
                    </summary>
                    <div class="mt-3 grid gap-3">
                        <p class="break-words whitespace-pre-wrap">
                            {{
                                r.justification ||
                                'El detalle documental requiere acceso independiente a las fuentes.'
                            }}
                        </p>
                        <p
                            v-for="c in r.conditions"
                            :key="c.document_version_id + c.code"
                            class="break-words"
                        >
                            {{ conditionLabels[c.code] }} ·
                            {{ decisionLabels[c.decision] }} ·
                            {{ c.justification }}
                        </p>
                        <p class="text-xs break-all">
                            SHA-256 revisado: {{ r.payload_sha256 }}
                        </p>
                    </div>
                </details>
                <WorkspacePagination v-bind="reviews" />
            </section>
            <section class="grid gap-3">
                <h2 class="text-lg font-semibold">
                    Historial inmutable de preparación
                </h2>
                <details
                    v-for="r in revisions.data"
                    :key="r.version"
                    class="min-w-0 rounded-lg border p-4"
                >
                    <summary>
                        Revisión {{ r.version }} · {{ r.recorded_at }} ({{
                            workspace.timezone
                        }})
                    </summary>
                    <div class="mt-4 grid gap-4">
                        <AdministrationDetails
                            :snapshot="r.snapshot"
                            :workspace-id="workspace.id"
                        />
                        <p class="text-xs break-all">
                            SHA-256 del contenido: {{ r.payload_sha256 }}
                        </p>
                    </div>
                </details>
                <WorkspacePagination v-bind="revisions" />
            </section>
            <Link :href="index(workspace.id)" class="underline"
                >Volver a administración de composiciones</Link
            >
        </article>
    </AppLayout>
</template>
