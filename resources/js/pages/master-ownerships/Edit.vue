<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { territoryName, conditionLabels } from '@/lib/ownerships';
import { index, show, store, update } from '@/routes/master-ownerships';
import type {
    MasterOwnershipChoices,
    MasterOwnershipRecord,
} from '@/types/ownership';
import type { Workspace } from '@/types/workspace';
const props = defineProps<{
    workspace: Workspace;
    record: MasterOwnershipRecord | null;
    choices: MasterOwnershipChoices;
}>();
const heading = computed(() =>
    props.record
        ? 'Editar borrador de titularidad de master'
        : 'Crear borrador de titularidad de master',
);
const form = useForm({
    requirements: (props.record?.requirements || []).map((r) => ({
        document_version_id: r.document_version_id,
        code: r.code as string,
        description: r.description,
    })),
    recording_id: props.record?.recording_id || '',
    version: props.record?.version,
    holders: (props.record?.holders || []).map((h) => ({
        tenant_party_id: h.tenant_party_id,
        percentage: h.percentage || '',
    })),
    territory_mode: props.record?.territory_mode || 'unspecified',
    country_codes: props.record?.country_codes || [],
    valid_from: props.record?.valid_from || '',
    end_mode: props.record?.end_mode || 'unspecified',
    valid_until: props.record?.valid_until || '',
    source_note: props.record?.source_note || '',
    evidence_version_ids: (props.record?.evidence || []).map(
        (v) => v.version_id,
    ),
});
const territories = computed(() =>
    props.choices.territories
        .map((t) => ({ ...t, label: territoryName(t.code) }))
        .sort((a, b) => a.label.localeCompare(b.label, 'es')),
);
const error = (key: string) => (form.errors as Record<string, string>)[key];
const save = () => {
    form.transform((data) => {
        const payload: Record<string, unknown> = {
            holders: data.holders.map((h) => ({
                ...h,
                percentage: h.percentage === '' ? null : h.percentage,
            })),
            territory_mode: data.territory_mode,
            country_codes:
                data.territory_mode === 'countries' ? data.country_codes : [],
            valid_from: data.valid_from || null,
            end_mode: data.end_mode,
            valid_until:
                data.end_mode === 'date' ? data.valid_until || null : null,
            source_note: data.source_note || null,
        };

        if (props.record) {
            payload.version = data.version;
        } else {
            payload.recording_id = data.recording_id;
        }

        if (props.choices.can_view_evidence) {
            payload.evidence_version_ids = data.evidence_version_ids;
            payload.requirements = data.requirements;
        }

        return payload;
    });

    if (props.record) {
        form.patch(update([props.workspace.id, props.record.id]).url);
    } else {
        form.post(store(props.workspace.id).url);
    }
};
</script>
<template>
    <Head :title="heading" /><AppLayout
        :breadcrumbs="[
            {
                title: 'Titularidad de masters',
                href: index(workspace.id).url,
            },
        ]"
    >
        <section class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <h1 class="text-2xl font-semibold">{{ heading }}</h1>
            <p class="text-sm text-muted-foreground">
                Titularidad general sobre el total del master (100%). Captura
                expresa: no se importan créditos ni se completan porcentajes.
                Puedes conservar datos incompletos en borrador.
            </p>
            <form class="grid min-w-0 gap-6" @submit.prevent="save">
                <div v-if="!record" class="grid gap-2">
                    <Label for="recording_id">Grabación</Label
                    ><select
                        id="recording_id"
                        v-model="form.recording_id"
                        required
                        class="w-full min-w-0 rounded-md border bg-background p-2"
                    >
                        <option value="" disabled>
                            Elige una grabación local
                        </option>
                        <option
                            v-for="w in choices.recordings"
                            :key="w.id"
                            :value="w.id"
                        >
                            {{ w.label }}
                        </option></select
                    ><InputError :message="form.errors.recording_id" />
                    <p v-if="!choices.recordings.length" class="text-sm">
                        Crea primero una grabación en Grabaciones.
                    </p>
                </div>
                <p v-else class="break-words">
                    Grabación: {{ record.recording_title }}
                </p>
                <fieldset class="grid min-w-0 gap-3">
                    <legend class="mb-3 font-semibold">
                        Titulares declarados · base 100%
                    </legend>
                    <div
                        v-for="(h, i) in form.holders"
                        :key="i"
                        class="grid min-w-0 gap-3 rounded-lg border p-4"
                    >
                        <div class="grid gap-2">
                            <Label :for="`holder-${i}`"
                                >Titular {{ i + 1 }}</Label
                            ><select
                                :id="`holder-${i}`"
                                v-model="h.tenant_party_id"
                                required
                                class="w-full min-w-0 rounded-md border bg-background p-2"
                            >
                                <option value="" disabled>
                                    Elige una contraparte local
                                </option>
                                <option
                                    v-for="p in choices.parties"
                                    :key="p.id"
                                    :value="p.id"
                                >
                                    {{ p.display_name }}
                                </option></select
                            ><InputError
                                :message="error(`holders.${i}.tenant_party_id`)"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label :for="`percentage-${i}`"
                                >Porcentaje del total del master</Label
                            ><Input
                                :id="`percentage-${i}`"
                                v-model="h.percentage"
                                type="text"
                                inputmode="decimal"
                                placeholder="Sin declarar"
                                maxlength="10"
                                :aria-describedby="`percentage-help-${i}`"
                            />
                            <p
                                :id="`percentage-help-${i}`"
                                class="text-xs text-muted-foreground"
                            >
                                De 0 a 100. Hasta seis decimales, con punto.
                                Vacío significa desconocido.
                            </p>
                            <InputError
                                :message="error(`holders.${i}.percentage`)"
                            />
                        </div>
                        <Button
                            type="button"
                            variant="secondary"
                            class="justify-self-start"
                            :aria-label="`Quitar titular ${i + 1}`"
                            @click="form.holders.splice(i, 1)"
                            >Quitar titular</Button
                        >
                    </div>
                    <InputError :message="form.errors.holders" /><Button
                        type="button"
                        variant="secondary"
                        class="justify-self-start"
                        :disabled="
                            form.holders.length >= 100 ||
                            !choices.parties.length
                        "
                        @click="
                            form.holders.push({
                                tenant_party_id: '',
                                percentage: '',
                            })
                        "
                        >Añadir titular</Button
                    >
                    <p v-if="!choices.parties.length" class="text-sm">
                        Crea primero una ficha en Contrapartes.
                    </p>
                </fieldset>
                <div class="grid gap-2">
                    <Label for="territory_mode">Territorio declarado</Label
                    ><select
                        id="territory_mode"
                        v-model="form.territory_mode"
                        class="w-full rounded-md border bg-background p-2"
                    >
                        <option value="unspecified">Sin declarar</option>
                        <option value="worldwide">
                            Mundial · elección expresa
                        </option>
                        <option value="countries">
                            Países o áreas específicos
                        </option></select
                    ><InputError :message="form.errors.territory_mode" />
                </div>
                <div
                    v-if="form.territory_mode === 'countries'"
                    class="grid gap-2"
                >
                    <Label for="country_codes"
                        >Países o áreas · selección múltiple</Label
                    ><select
                        id="country_codes"
                        v-model="form.country_codes"
                        multiple
                        size="8"
                        class="w-full min-w-0 rounded-md border bg-background p-2"
                    >
                        <option
                            v-for="t in territories"
                            :key="t.code"
                            :value="t.code"
                        >
                            {{ t.label }} ({{ t.code }})
                        </option>
                    </select>
                    <p class="text-xs text-muted-foreground">
                        Usa Ctrl/Cmd para seleccionar varios; con teclado, Mayús
                        + flechas para un rango.
                    </p>
                    <InputError :message="form.errors.country_codes" />
                </div>
                <div class="grid gap-2">
                    <Label for="valid_from">Fecha de inicio · inclusiva</Label
                    ><Input
                        id="valid_from"
                        v-model="form.valid_from"
                        type="date"
                    /><InputError :message="form.errors.valid_from" />
                </div>
                <div class="grid gap-2">
                    <Label for="end_mode">Fin de la vigencia</Label
                    ><select
                        id="end_mode"
                        v-model="form.end_mode"
                        class="w-full rounded-md border bg-background p-2"
                    >
                        <option value="unspecified">Sin declarar</option>
                        <option value="date">En una fecha</option>
                        <option value="open">
                            Sin fecha de fin · elección expresa
                        </option></select
                    ><InputError :message="form.errors.end_mode" />
                </div>
                <div v-if="form.end_mode === 'date'" class="grid gap-2">
                    <Label for="valid_until">Fecha de fin · inclusiva</Label
                    ><Input
                        id="valid_until"
                        v-model="form.valid_until"
                        type="date"
                    /><InputError :message="form.errors.valid_until" />
                </div>
                <div class="grid gap-2">
                    <Label for="source_note"
                        >Procedencia y observaciones de preparación</Label
                    ><textarea
                        id="source_note"
                        v-model="form.source_note"
                        maxlength="4000"
                        rows="4"
                        class="w-full rounded-md border bg-background p-3"
                    /><InputError :message="form.errors.source_note" />
                </div>
                <fieldset
                    v-if="choices.can_view_evidence"
                    class="grid min-w-0 gap-3"
                >
                    <legend class="mb-3 font-semibold">
                        Fuentes · versiones exactas de Documents
                    </legend>
                    <label
                        v-for="v in choices.evidence"
                        :key="v.version_id"
                        class="flex min-w-0 items-start gap-3 rounded-md border p-3 text-sm"
                        ><input
                            v-model="form.evidence_version_ids"
                            type="checkbox"
                            :value="v.version_id"
                            class="mt-1 shrink-0"
                        /><span class="min-w-0 break-words"
                            >{{ v.title }} · Versión {{ v.number }} ·
                            {{ v.filename }} ·
                            {{
                                v.scan_status === 'clean'
                                    ? 'Análisis limpio'
                                    : 'Referencia conservada; archivo no disponible'
                            }}</span
                        ></label
                    >
                    <p v-if="!choices.evidence.length" class="text-sm">
                        No hay versiones limpias disponibles. Puedes guardar el
                        borrador sin evidencia; las cargas reales siguen
                        pendientes de habilitación operativa.
                    </p>
                    <InputError :message="form.errors.evidence_version_ids" />
                </fieldset>
                <p v-else class="text-sm">
                    Consultar o cambiar fuentes requiere acceso independiente a
                    Documents. Las referencias actuales se conservarán.
                </p>
                <fieldset
                    v-if="
                        choices.can_view_evidence &&
                        form.evidence_version_ids.length
                    "
                    class="grid min-w-0 gap-3"
                >
                    <legend class="mb-3 font-semibold">
                        Condiciones obligatorias declaradas por la fuente
                    </legend>
                    <p class="text-sm">
                        Declara las exigencias que ya conoces. El revisor deberá
                        resolverlas con evidencia; no podrá descartarlas como no
                        aplicables.
                    </p>
                    <div
                        v-for="(r, i) in form.requirements"
                        :key="i"
                        class="grid min-w-0 gap-3 rounded-md border p-3"
                    >
                        <Label :for="`requirement-source-${i}`"
                            >Fuente exacta</Label
                        ><select
                            :id="`requirement-source-${i}`"
                            v-model="r.document_version_id"
                            required
                            class="w-full min-w-0 rounded-md border bg-background p-2"
                        >
                            <option value="" disabled>
                                Elige una fuente seleccionada
                            </option>
                            <option
                                v-for="v in choices.evidence.filter((v) =>
                                    form.evidence_version_ids.includes(
                                        v.version_id,
                                    ),
                                )"
                                :key="v.version_id"
                                :value="v.version_id"
                            >
                                {{ v.title }} · Versión {{ v.number }}
                            </option>
                        </select>
                        <Label :for="`requirement-code-${i}`">Condición</Label
                        ><select
                            :id="`requirement-code-${i}`"
                            v-model="r.code"
                            required
                            class="w-full rounded-md border bg-background p-2"
                        >
                            <option value="" disabled>
                                Elige una condición
                            </option>
                            <option
                                v-for="(label, code) in conditionLabels"
                                :key="code"
                                :value="code"
                            >
                                {{ label }}
                            </option>
                        </select>
                        <Label :for="`requirement-description-${i}`"
                            >Exigencia concreta de la fuente</Label
                        ><textarea
                            :id="`requirement-description-${i}`"
                            v-model="r.description"
                            required
                            minlength="5"
                            maxlength="1000"
                            rows="3"
                            class="w-full rounded-md border bg-background p-2"
                        />
                        <Button
                            type="button"
                            variant="secondary"
                            class="justify-self-start"
                            @click="form.requirements.splice(i, 1)"
                            >Quitar condición {{ i + 1 }}</Button
                        >
                    </div>
                    <Button
                        type="button"
                        variant="secondary"
                        class="justify-self-start"
                        :disabled="form.requirements.length >= 30"
                        @click="
                            form.requirements.push({
                                document_version_id: '',
                                code: '',
                                description: '',
                            })
                        "
                        >Añadir condición obligatoria</Button
                    >
                </fieldset>

                <div
                    v-if="Object.keys(form.errors).length"
                    role="alert"
                    class="grid gap-2 rounded-md border border-destructive p-3 text-sm"
                >
                    <p>
                        Revisa los campos indicados. El borrador no se ha
                        guardado.
                    </p>
                    <p v-for="(message, key) in form.errors" :key="key">
                        {{ message }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-4">
                    <Button :disabled="form.processing">Guardar borrador</Button
                    ><Link
                        :href="
                            record
                                ? show([workspace.id, record.id])
                                : index(workspace.id)
                        "
                        class="underline"
                        >Cancelar</Link
                    >
                </div>
            </form>
        </section>
    </AppLayout>
</template>
