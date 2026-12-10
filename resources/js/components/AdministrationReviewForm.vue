<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import SensitiveConfirmation from '@/components/SensitiveConfirmation.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { conditionLabels } from '@/lib/ownerships';
import { activate, review } from '@/routes/composition-administrations';
import type { AdministrationRecord } from '@/types/administration';
const props = defineProps<{
    record: AdministrationRecord;
    workspaceId: string;
    mfaReady: boolean;
}>();
const activating = computed(() => props.record.status === 'confirmed');
const form = useForm({
    version: props.record.version,
    revision_id: props.record.revision_id,
    payload_sha256: props.record.payload_sha256,
    request_key: crypto.randomUUID(),
    decision: 'observed',
    conditions: (props.record.evidence || []).flatMap((v) =>
        Object.keys(conditionLabels).map((code) => ({
            document_version_id: v.version_id,
            code,
            decision: '',
            justification: '',
        })),
    ),
    justification: '',
    password: '',
    code: '',
});
const error = (key: string) => (form.errors as Record<string, string>)[key];
const save = () => {
    form.transform((d) =>
        activating.value
            ? {
                  version: d.version,
                  revision_id: d.revision_id,
                  payload_sha256: d.payload_sha256,
                  request_key: d.request_key,
                  password: d.password,
                  code: d.code,
              }
            : d,
    );
    form.post(
        (activating.value ? activate : review)([
            props.workspaceId,
            props.record.id,
        ]).url,
        {
            preserveScroll: true,
            onFinish: () => {
                form.password = '';
                form.code = '';
                form.defaults('password', '');
                form.defaults('code', '');
            },
            onSuccess: () => {
                form.request_key = crypto.randomUUID();
            },
        },
    );
};
</script>
<template>
    <section class="grid min-w-0 gap-4 rounded-lg border p-4">
        <h2 class="text-lg font-semibold">
            {{
                activating
                    ? 'Activación separada'
                    : 'Revisión documental independiente'
            }}
        </h2>
        <p v-if="activating" class="text-sm">
            La confirmación ya congeló este contenido. Activar vuelve a
            comprobar archivos, permisos, vigencia y solapamientos. Usa un
            código MFA nuevo.
        </p>
        <p v-else class="text-sm">
            Revisa los archivos exactos y la procedencia antes de decidir.
            Guardar observaciones mantiene el borrador editable; confirmar lo
            congela y todavía no lo activa. Esta revisión interna no certifica
            validez jurídica.
        </p>
        <form class="grid min-w-0 gap-5" @submit.prevent="save">
            <template v-if="!activating">
                <div class="grid gap-2">
                    <Label for="review-decision">Resultado de la revisión</Label
                    ><select
                        id="review-decision"
                        v-model="form.decision"
                        class="w-full rounded-md border bg-background p-2"
                    >
                        <option value="observed">
                            Guardar observaciones · mantener borrador
                        </option>
                        <option value="confirmed">
                            Confirmar internamente esta revisión exacta
                        </option>
                    </select>
                </div>
                <fieldset
                    v-for="(c, i) in form.conditions"
                    :key="c.document_version_id + c.code"
                    class="grid min-w-0 gap-3 rounded-md border p-3"
                >
                    <legend class="px-1 text-sm font-medium">
                        {{
                            record.evidence?.find(
                                (v) => v.version_id === c.document_version_id,
                            )?.title
                        }}
                        · {{ conditionLabels[c.code] }}
                    </legend>
                    <p
                        v-if="
                            record.requirements?.some(
                                (r) =>
                                    r.document_version_id ===
                                        c.document_version_id &&
                                    r.code === c.code,
                            )
                        "
                        class="text-sm"
                    >
                        Condición declarada obligatoria: no se permite
                        descartarla como no aplicable.
                    </p>
                    <Label :for="`condition-decision-${i}`"
                        >Decisión expresa</Label
                    ><select
                        :id="`condition-decision-${i}`"
                        v-model="c.decision"
                        required
                        class="w-full rounded-md border bg-background p-2"
                    >
                        <option value="" disabled>
                            Selecciona tras revisar la fuente
                        </option>
                        <option value="pending">
                            Pendiente · bloquea confirmación
                        </option>
                        <option value="satisfied">
                            Satisfecha según revisión documental
                        </option>
                        <option
                            v-if="
                                !record.requirements?.some(
                                    (r) =>
                                        r.document_version_id ===
                                            c.document_version_id &&
                                        r.code === c.code,
                                )
                            "
                            value="not_applicable"
                        >
                            No aplicable, con justificación
                        </option></select
                    ><InputError :message="error(`conditions.${i}.decision`)" />
                    <Label :for="`condition-justification-${i}`"
                        >Fundamento en las fuentes exactas</Label
                    ><textarea
                        :id="`condition-justification-${i}`"
                        v-model="c.justification"
                        required
                        minlength="5"
                        maxlength="2000"
                        rows="3"
                        class="w-full rounded-md border bg-background p-2"
                    /><InputError
                        :message="error(`conditions.${i}.justification`)"
                    />
                </fieldset>
                <div class="grid gap-2">
                    <Label for="review-justification"
                        >Justificación y observaciones de revisión</Label
                    ><textarea
                        id="review-justification"
                        v-model="form.justification"
                        required
                        minlength="10"
                        maxlength="4000"
                        rows="4"
                        class="w-full rounded-md border bg-background p-2"
                    /><InputError :message="form.errors.justification" />
                </div>
            </template>
            <SensitiveConfirmation
                id="administration-review"
                v-model:password="form.password"
                v-model:code="form.code"
                :mfa-ready="mfaReady"
                :errors="form.errors"
            />
            <div
                v-if="Object.keys(form.errors).length"
                role="alert"
                class="grid gap-2 rounded-md border border-destructive p-3 text-sm"
            >
                <p v-for="(message, key) in form.errors" :key="key">
                    {{ message }}
                </p>
            </div>
            <Button :disabled="form.processing || !mfaReady">{{
                activating
                    ? 'Activar administración'
                    : form.decision === 'confirmed'
                      ? 'Confirmar revisión exacta'
                      : 'Guardar observaciones'
            }}</Button>
        </form>
    </section>
</template>
