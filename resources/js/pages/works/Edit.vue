<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { index, store, update } from '@/routes/works';
import type { WorkChoices, WorkDetail } from '@/types/work';
import type { Workspace } from '@/types/workspace';
const props = defineProps<{
    workspace: Workspace;
    work: WorkDetail | null;
    choices: WorkChoices;
}>();
const initial = () => ({
    title: props.work?.title ?? '',
    language: props.work?.language ?? '',
    iswc: props.work?.iswc ?? '',
    lyrics: props.work?.lyrics ?? '',
    alternate_titles: props.work?.alternate_titles ?? [],
    version: props.work?.version,
    contributors: (props.work?.contributors ?? []).map((c) => ({
        tenant_party_id: c.tenant_party_id ?? '',
        role_code: c.role_code,
        credited_name: c.credited_name,
    })),
});
const form = useForm(initial());
const alternateTitles = ref((props.work?.alternate_titles ?? []).join('\n'));
watch(
    () => [props.workspace.id, props.work?.id, props.work?.version],
    () => {
        form.defaults(initial());
        form.reset();
        form.clearErrors();
        alternateTitles.value = (props.work?.alternate_titles ?? []).join('\n');
    },
);
function submit() {
    form.transform((data) => ({
        ...data,
        alternate_titles: alternateTitles.value
            .split('\n')
            .map((s) => s.trim())
            .filter(Boolean),
    }));

    if (props.work) {
        form.patch(update([props.workspace.id, props.work.id]).url);
    } else {
        form.post(store(props.workspace.id).url);
    }
}
</script>
<template>
    <Head :title="work ? 'Editar obra' : 'Crear obra'" />
    <AppLayout :breadcrumbs="[{ title: 'Obras', href: index(workspace.id) }]">
        <section class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <h1 class="text-2xl font-semibold">
                {{ work ? 'Editar obra' : 'Crear obra de composición' }}
            </h1>
            <p class="text-sm text-muted-foreground">
                Puedes guardar un borrador sin grabación ni identificadores
                externos. Los créditos son declaraciones y no establecen
                derechos.
            </p>
            <form class="grid gap-5" @submit.prevent="submit">
                <div class="grid gap-2">
                    <Label for="title">Título</Label
                    ><Input
                        id="title"
                        v-model="form.title"
                        required
                        maxlength="255"
                    /><InputError :message="form.errors.title" />
                </div>
                <div class="grid gap-2">
                    <Label for="alternate-titles"
                        >Títulos alternativos (uno por línea, opcional)</Label
                    ><textarea
                        id="alternate-titles"
                        v-model="alternateTitles"
                        class="min-h-24 rounded-md border bg-background p-3"
                    /><InputError :message="form.errors.alternate_titles" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="language">Idioma declarado (opcional)</Label
                        ><Input
                            id="language"
                            v-model="form.language"
                            maxlength="35"
                            placeholder="es"
                        /><InputError :message="form.errors.language" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="iswc">ISWC declarado (opcional)</Label
                        ><Input
                            id="iswc"
                            v-model="form.iswc"
                            maxlength="32"
                        /><InputError :message="form.errors.iswc" />
                    </div>
                </div>
                <div class="grid gap-2">
                    <Label for="lyrics">Letra (opcional)</Label
                    ><textarea
                        id="lyrics"
                        v-model="form.lyrics"
                        maxlength="100000"
                        class="min-h-40 rounded-md border bg-background p-3"
                    /><InputError :message="form.errors.lyrics" />
                </div>
                <fieldset class="grid min-w-0 gap-4 rounded-lg border p-4">
                    <legend class="px-1 font-semibold">
                        Créditos de composición
                    </legend>
                    <p class="text-sm text-muted-foreground">
                        Selecciona contrapartes locales autorizadas. El nombre
                        acreditado se conserva en el historial. Se muestran
                        hasta 200 fichas, además de los créditos actuales.
                    </p>
                    <div
                        v-for="(credit, i) in form.contributors"
                        :key="i"
                        class="grid min-w-0 gap-3 rounded-md border p-3"
                    >
                        <Label :for="`party-${i}`"
                            >Contraparte {{ i + 1 }}</Label
                        ><select
                            :id="`party-${i}`"
                            v-model="credit.tenant_party_id"
                            required
                            class="w-full min-w-0 rounded-md border bg-background p-2"
                        >
                            <option value="" disabled>
                                Selecciona una ficha
                            </option>
                            <option
                                v-for="party in choices.parties"
                                :key="party.id"
                                :value="party.id"
                            >
                                {{ party.display_name }}
                            </option>
                        </select>
                        <Label :for="`role-${i}`">Crédito</Label
                        ><select
                            :id="`role-${i}`"
                            v-model="credit.role_code"
                            required
                            class="rounded-md border bg-background p-2"
                        >
                            <option
                                v-for="role in choices.roles"
                                :key="role.code"
                                :value="role.code"
                            >
                                {{ role.name }}
                            </option>
                        </select>
                        <Label :for="`credit-${i}`"
                            >Nombre acreditado (opcional)</Label
                        ><Input
                            :id="`credit-${i}`"
                            v-model="credit.credited_name"
                            maxlength="255"
                            placeholder="Se usará el nombre visible de la ficha"
                        />
                        <Button
                            type="button"
                            variant="secondary"
                            class="justify-self-start"
                            @click="form.contributors.splice(i, 1)"
                            >Quitar crédito {{ i + 1 }}</Button
                        >
                    </div>
                    <p v-if="!choices.parties.length" class="text-sm">
                        No hay contrapartes disponibles. Puedes guardar la obra
                        sin créditos y añadirlos después.
                    </p>
                    <Button
                        v-else
                        type="button"
                        variant="secondary"
                        class="justify-self-start"
                        :disabled="form.contributors.length >= 100"
                        @click="
                            form.contributors.push({
                                tenant_party_id: '',
                                role_code: 'composer',
                                credited_name: '',
                            })
                        "
                        >Añadir crédito</Button
                    >
                </fieldset>
                <ul
                    v-if="Object.keys(form.errors).length"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    <li v-for="(error, key) in form.errors" :key="key">
                        {{ error }}
                    </li>
                </ul>
                <div class="flex flex-wrap items-center gap-4">
                    <Button :disabled="form.processing">Guardar borrador</Button
                    ><Link :href="index(workspace.id)" class="underline"
                        >Volver a obras</Link
                    >
                </div>
            </form>
        </section>
    </AppLayout>
</template>
