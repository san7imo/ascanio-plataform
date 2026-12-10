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
import {
    index,
    show,
    store,
    update,
} from '@/routes/composition-administrations';
import type {
    AdministrationChoices,
    AdministrationRecord,
} from '@/types/administration';
import type { Workspace } from '@/types/workspace';
const props = defineProps<{
    workspace: Workspace;
    record: AdministrationRecord | null;
    choices: AdministrationChoices;
}>();
const heading = computed(() =>
    props.record
        ? 'Editar borrador de administración'
        : 'Crear borrador de administración',
);
const form = useForm({
    requirements: (props.record?.requirements || []).map((r) => ({
        document_version_id: r.document_version_id,
        code: r.code as string,
        description: r.description,
    })),
    source_key: '',
    version: props.record?.version,
    administrator_party_id: props.record?.administrator?.tenant_party_id || '',
    percentage: props.record?.percentage || '',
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
const selectedSource = computed(() =>
    props.record
        ? {
              work_id: props.record.work_id,
              work_title: props.record.work_title,
              source: props.record.source,
          }
        : props.choices.sources.find(
              (s) =>
                  `${s.source.revision_id}:${s.source.mandant_party_id}` ===
                  form.source_key,
          ),
);
const territories = computed(() =>
    props.choices.territories
        .map((t) => ({ ...t, label: territoryName(t.code) }))
        .sort((a, b) => a.label.localeCompare(b.label, 'es')),
);
const error = (key: string) => (form.errors as Record<string, string>)[key];
const save = () => {
    form.transform((data) => {
        const payload: Record<string, unknown> = {
            administrator_party_id: data.administrator_party_id || null,
            percentage: data.percentage === '' ? null : data.percentage,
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
            payload.source_revision_id =
                selectedSource.value?.source.revision_id || '';
            payload.mandant_party_id =
                selectedSource.value?.source.mandant_party_id || '';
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
                title: 'Administración de composiciones',
                href: index(workspace.id).url,
            },
        ]"
    >
        <section class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <h1 class="text-2xl font-semibold">{{ heading }}</h1>
            <p class="text-sm text-muted-foreground">
                Declara qué porcentaje de la participación del mandante se
                administra. La titularidad fuente permanece intacta. Puedes
                guardar datos incompletos; la revisión documental y la
                activación se realizan por separado desde el detalle del
                expediente.
            </p>
            <form class="grid min-w-0 gap-6" @submit.prevent="save">
                <div v-if="!record" class="grid gap-2">
                    <Label for="source_key">Interés fuente activado</Label>
                    <select
                        id="source_key"
                        v-model="form.source_key"
                        required
                        class="w-full min-w-0 rounded-md border bg-background p-2"
                    >
                        <option value="" disabled>
                            Elige composición y mandante
                        </option>
                        <option
                            v-for="s in choices.sources"
                            :key="`${s.source.revision_id}:${s.source.mandant_party_id}`"
                            :value="`${s.source.revision_id}:${s.source.mandant_party_id}`"
                        >
                            {{ s.work_title }} · {{ s.source.mandant_name }} ·
                            {{ s.source.percentage }}%
                        </option>
                    </select>
                    <InputError
                        :message="error('source_revision_id')"
                    /><InputError :message="error('mandant_party_id')" />
                    <p v-if="!choices.sources.length" class="text-sm">
                        No hay intereses positivos de titularidades activadas
                        disponibles. Se necesita completar ese expediente antes
                        de vincular un mandato.
                    </p>
                </div>
                <section
                    v-if="selectedSource"
                    class="grid gap-2 rounded-lg border p-4 text-sm"
                >
                    <p class="break-words">
                        Composición: {{ selectedSource.work_title }}
                    </p>
                    <p class="break-words">
                        Mandante: {{ selectedSource.source.mandant_name }}
                    </p>
                    <p>
                        Base del mandato: la participación de
                        {{ selectedSource.source.percentage }}% del total de la
                        obra.
                    </p>
                    <p class="break-words">
                        Territorio fuente:
                        {{
                            selectedSource.source.territory_mode === 'worldwide'
                                ? 'Mundial'
                                : selectedSource.source.country_codes
                                      .map(territoryName)
                                      .join(', ')
                        }}.
                    </p>
                    <p>
                        Vigencia fuente:
                        {{ selectedSource.source.valid_from }} ·
                        {{
                            selectedSource.source.valid_until ||
                            'Sin fecha de fin'
                        }}.
                    </p>
                </section>
                <div class="grid gap-2">
                    <Label for="administrator_party_id"
                        >Administrador declarado</Label
                    >
                    <select
                        id="administrator_party_id"
                        v-model="form.administrator_party_id"
                        class="w-full min-w-0 rounded-md border bg-background p-2"
                    >
                        <option value="">Sin declarar</option>
                        <option
                            v-for="p in choices.parties"
                            :key="p.id"
                            :value="p.id"
                        >
                            {{ p.display_name }}
                        </option></select
                    ><InputError
                        :message="form.errors.administrator_party_id"
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="percentage"
                        >Porcentaje administrado de ese interés</Label
                    >
                    <Input
                        id="percentage"
                        v-model="form.percentage"
                        type="text"
                        inputmode="decimal"
                        maxlength="10"
                        placeholder="Sin declarar"
                        aria-describedby="percentage-help"
                    />
                    <p
                        id="percentage-help"
                        class="text-xs text-muted-foreground"
                    >
                        De 0 a 100, hasta seis decimales con punto. Ejemplo: 50%
                        de un interés del 60% equivale al 30% de la obra. Vacío
                        significa desconocido.
                    </p>
                    <InputError :message="form.errors.percentage" />
                </div>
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
