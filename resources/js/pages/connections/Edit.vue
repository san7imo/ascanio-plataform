<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    connectionUi,
    relationshipLabels,
    affiliationLabels,
    scopeLabels,
} from '@/lib/connections';
import type {
    ConnectionKind,
    ConnectionRecord,
    ConnectionChoices,
    ScopeKind,
} from '@/types/connection';
import type { Workspace } from '@/types/workspace';
const props = defineProps<{
    connectionKind: ConnectionKind;
    workspace: Workspace;
    record: ConnectionRecord | null;
    choices: ConnectionChoices;
}>();
const ui = computed(() => connectionUi(props.connectionKind));
const relation = computed(() => props.connectionKind === 'relationship');
const heading = computed(
    () => `${props.record ? 'Editar' : 'Crear'} ${ui.value.singular}`,
);
const form = useForm({
    representative_id: props.record?.representative_id || '',
    represented_id: props.record?.represented_id || '',
    relationship_type: props.record?.relationship_type || 'management',
    authority: props.record?.authority || '',
    tenant_party_id: props.record?.tenant_party_id || '',
    organization_id: props.record?.organization_id || '',
    affiliation_type: props.record?.affiliation_type || 'collecting_society',
    membership_reference: props.record?.membership_reference || '',
    rights_scope: props.record?.rights_scope || '',
    scope_kind: (props.record?.scope_kind || 'party') as ScopeKind,
    work_id: props.record?.work_id || '',
    recording_id: props.record?.recording_id || '',
    artist_profile_id: props.record?.artist_profile_id || '',
    release_id: props.record?.release_id || '',
    valid_from: props.record?.valid_from || '',
    valid_until: props.record?.valid_until || '',
    territory: props.record?.territory || '',
    source_note: props.record?.source_note || '',
    version: props.record?.version,
    evidence_version_ids: (props.record?.evidence || []).map(
        (v) => v.version_id,
    ),
});
const scopeField = computed(
    () =>
        `${form.scope_kind}_id` as
            'work_id' | 'recording_id' | 'artist_profile_id' | 'release_id',
);
const save = () => {
    form.transform((data) => {
        const payload: Record<string, unknown> = {
            valid_from: data.valid_from,
            valid_until: data.valid_until,
            territory: data.territory,
            source_note: data.source_note,
        };

        if (props.record) {
            payload.version = data.version;
        }

        if (relation.value) {
            Object.assign(payload, {
                representative_id: data.representative_id,
                represented_id: data.represented_id,
                relationship_type: data.relationship_type,
                authority: data.authority,
            });

            if (props.choices.can_edit_scope) {
                payload.scope_kind = data.scope_kind;

                if (data.scope_kind !== 'party') {
                    payload[scopeField.value] = data[scopeField.value];
                }
            }
        } else {
            Object.assign(payload, {
                tenant_party_id: data.tenant_party_id,
                organization_id: data.organization_id,
                affiliation_type: data.affiliation_type,
                membership_reference: data.membership_reference,
                rights_scope: data.rights_scope,
            });
        }

        if (props.choices.can_view_evidence) {
            payload.evidence_version_ids = data.evidence_version_ids;
        }

        return payload;
    });

    if (props.record) {
        form.patch(
            ui.value.routes.update([props.workspace.id, props.record.id]).url,
        );
    } else {
        form.post(ui.value.routes.store(props.workspace.id).url);
    }
};
</script>
<template>
    <Head :title="heading" /><AppLayout
        :breadcrumbs="[
            { title: ui.label, href: ui.routes.index(workspace.id).url },
        ]"
    >
        <section class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <h1 class="text-2xl font-semibold">{{ heading }}</h1>
            <p class="text-sm text-muted-foreground">
                Guarda una declaración provisional con los datos disponibles. No
                vincula cuentas, acredita facultades o activa derechos y
                permisos. Los nombres quedan capturados en cada revisión.
            </p>
            <form class="grid min-w-0 gap-5" @submit.prevent="save">
                <template v-if="relation">
                    <Label for="representative">Representante declarado</Label
                    ><select
                        id="representative"
                        v-model="form.representative_id"
                        required
                        class="w-full min-w-0 rounded-md border bg-background p-2"
                    >
                        <option value="" disabled>
                            Selecciona una contraparte
                        </option>
                        <option
                            v-for="p in choices.parties"
                            :key="p.id"
                            :value="p.id"
                        >
                            {{ p.display_name }}
                        </option>
                    </select>
                    <Label for="represented">Representado declarado</Label
                    ><select
                        id="represented"
                        v-model="form.represented_id"
                        required
                        class="w-full min-w-0 rounded-md border bg-background p-2"
                    >
                        <option value="" disabled>
                            Selecciona una contraparte distinta
                        </option>
                        <option
                            v-for="p in choices.parties"
                            :key="p.id"
                            :value="p.id"
                        >
                            {{ p.display_name }}
                        </option>
                    </select>
                    <Label for="connection-type">Tipo de relación</Label
                    ><select
                        id="connection-type"
                        v-model="form.relationship_type"
                        class="rounded-md border bg-background p-2"
                    >
                        <option
                            v-for="(label, key) in relationshipLabels"
                            :key="key"
                            :value="key"
                        >
                            {{ label }}
                        </option>
                    </select>
                    <Label for="authority"
                        >Facultades declaradas (opcional)</Label
                    ><textarea
                        class="min-h-24 w-full rounded-md border bg-background p-2 text-sm"
                        id="authority"
                        v-model="form.authority"
                        maxlength="2000"
                    />
                    <fieldset
                        v-if="choices.can_edit_scope"
                        class="grid min-w-0 gap-3 rounded-lg border p-4"
                    >
                        <legend class="px-1 font-medium">
                            Alcance declarado
                        </legend>
                        <Label for="scope">Contraparte o recurso concreto</Label
                        ><select
                            id="scope"
                            v-model="form.scope_kind"
                            class="rounded-md border bg-background p-2"
                        >
                            <option value="party">
                                Contraparte representada
                            </option>
                            <option
                                v-for="(_, key) in choices.resources"
                                :key="key"
                                :value="key"
                            >
                                {{ scopeLabels[key] }}
                            </option>
                        </select>
                        <template v-if="form.scope_kind !== 'party'"
                            ><Label for="scope-resource"
                                >Recurso del espacio</Label
                            ><select
                                id="scope-resource"
                                v-model="form[scopeField]"
                                required
                                class="w-full min-w-0 rounded-md border bg-background p-2"
                            >
                                <option value="" disabled>
                                    Selecciona un recurso autorizado
                                </option>
                                <option
                                    v-for="r in choices.resources[
                                        form.scope_kind
                                    ]"
                                    :key="r.id"
                                    :value="r.id"
                                >
                                    {{ r.label }}
                                </option>
                            </select></template
                        >
                    </fieldset>
                    <p v-else class="rounded-lg border p-4 text-sm">
                        El alcance reservado se conserva al guardar. Cambiarlo
                        requiere lectura independiente del recurso.
                    </p>
                </template>
                <template v-else>
                    <Label for="affiliated-party">Contraparte afiliada</Label
                    ><select
                        id="affiliated-party"
                        v-model="form.tenant_party_id"
                        required
                        class="w-full min-w-0 rounded-md border bg-background p-2"
                    >
                        <option value="" disabled>
                            Selecciona una contraparte
                        </option>
                        <option
                            v-for="p in choices.parties"
                            :key="p.id"
                            :value="p.id"
                        >
                            {{ p.display_name }}
                        </option>
                    </select>
                    <Label for="organization"
                        >Organización local declarada</Label
                    ><select
                        id="organization"
                        v-model="form.organization_id"
                        required
                        class="w-full min-w-0 rounded-md border bg-background p-2"
                    >
                        <option value="" disabled>
                            Selecciona una organización
                        </option>
                        <option
                            v-for="p in choices.parties.filter(
                                (p) => p.kind === 'organization',
                            )"
                            :key="p.id"
                            :value="p.id"
                        >
                            {{ p.display_name }}
                        </option>
                    </select>
                    <Label for="affiliation-type">Tipo de afiliación</Label
                    ><select
                        id="affiliation-type"
                        v-model="form.affiliation_type"
                        class="rounded-md border bg-background p-2"
                    >
                        <option
                            v-for="(label, key) in affiliationLabels"
                            :key="key"
                            :value="key"
                        >
                            {{ label }}
                        </option>
                    </select>
                    <Label for="membership-reference"
                        >Referencia declarada (opcional)</Label
                    ><Input
                        id="membership-reference"
                        v-model="form.membership_reference"
                        maxlength="100"
                    />
                    <Label for="rights-scope"
                        >Alcance de derechos declarado (opcional)</Label
                    ><textarea
                        class="min-h-24 w-full rounded-md border bg-background p-2 text-sm"
                        id="rights-scope"
                        v-model="form.rights_scope"
                        maxlength="500"
                    />
                    <p class="text-sm text-muted-foreground">
                        Transcribe el alcance conocido sin convertirlo en
                        porcentajes o titularidad.
                    </p>
                </template>
                <Label for="territory">Territorio declarado (opcional)</Label
                ><textarea
                    class="min-h-24 w-full rounded-md border bg-background p-2 text-sm"
                    id="territory"
                    v-model="form.territory"
                    maxlength="500"
                />
                <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                    <div class="grid min-w-0 gap-2">
                        <Label for="valid-from"
                            >Inicio declarado (opcional)</Label
                        ><Input
                            id="valid-from"
                            v-model="form.valid_from"
                            type="date"
                        />
                    </div>
                    <div class="grid min-w-0 gap-2">
                        <Label for="valid-until">Fin declarado (opcional)</Label
                        ><Input
                            id="valid-until"
                            v-model="form.valid_until"
                            type="date"
                        />
                    </div>
                </div>
                <Label for="source-note">Procedencia declarada (opcional)</Label
                ><textarea
                    class="min-h-24 w-full rounded-md border bg-background p-2 text-sm"
                    id="source-note"
                    v-model="form.source_note"
                    maxlength="2000"
                />
                <fieldset
                    v-if="choices.can_view_evidence"
                    class="grid min-w-0 gap-3 rounded-lg border p-4"
                >
                    <legend class="px-1 font-medium">
                        Versiones de evidencia (máximo 10)
                    </legend>
                    <p class="text-sm text-muted-foreground">
                        Cada selección referencia una versión exacta. Quitarla
                        de esta revisión conserva los vínculos históricos. La
                        descarga mantiene sus propios permisos.
                    </p>
                    <label
                        v-for="v in choices.evidence"
                        :key="v.version_id"
                        class="flex min-w-0 items-start gap-2 text-sm"
                        ><input
                            v-model="form.evidence_version_ids"
                            type="checkbox"
                            :value="v.version_id"
                            class="mt-1 shrink-0"
                        /><span class="min-w-0 break-words"
                            >{{ v.title }} · v{{ v.number }} · {{ v.filename
                            }}<span v-if="v.scan_status !== 'clean'">
                                · Archivo no disponible</span
                            ></span
                        ></label
                    >
                    <p v-if="!choices.evidence.length" class="text-sm">
                        No hay versiones de evidencia disponibles para
                        seleccionar.
                    </p>
                </fieldset>
                <p v-else class="rounded-lg border p-4 text-sm">
                    Las evidencias existentes se conservan al guardar.
                    Consultarlas requiere acceso a Documents.
                </p>
                <ul
                    v-if="Object.keys(form.errors).length"
                    role="alert"
                    class="grid gap-2 text-sm text-destructive"
                >
                    <li v-for="(error, key) in form.errors" :key="key">
                        {{ error }}
                    </li>
                </ul>
                <div class="flex flex-wrap items-center gap-4">
                    <Button :disabled="form.processing">Guardar borrador</Button
                    ><Link
                        :href="
                            record
                                ? ui.routes.show([workspace.id, record.id])
                                : ui.routes.index(workspace.id)
                        "
                        class="underline"
                        >Cancelar</Link
                    >
                </div>
            </form>
        </section>
    </AppLayout>
</template>
