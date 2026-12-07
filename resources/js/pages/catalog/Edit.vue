<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { catalogUi } from '@/lib/catalog';
import type {
    CatalogChoices,
    CatalogKind,
    CatalogRecord,
} from '@/types/catalog';
import type { Workspace } from '@/types/workspace';
const props = defineProps<{
    catalogKind: CatalogKind;
    workspace: Workspace;
    record: CatalogRecord | null;
    choices: CatalogChoices;
}>();
const ui = computed(() => catalogUi(props.catalogKind));
const initial = () => ({
    title: props.record?.title ?? '',
    version_name: props.record?.version_name ?? '',
    duration_ms: props.record?.duration_ms ?? null,
    isrc: props.record?.isrc ?? '',
    explicit: props.record?.explicit ?? null,
    name: props.record?.name ?? '',
    kind: props.record?.kind ?? 'solo',
    aliases: props.record?.aliases ?? [],
    bio: props.record?.bio ?? '',
    version: props.record?.version,
    work_ids: (props.record?.works ?? []).map((w) => w.id),
    members: (props.record?.members ?? []).map((m) => ({
        tenant_party_id: m.tenant_party_id ?? '',
        credited_name: m.credited_name,
    })),
    contributors: (props.record?.contributors ?? []).map((c) => ({
        tenant_party_id: c.tenant_party_id ?? '',
        credited_name: c.credited_name,
        role_code: c.role_code,
        artist_profile_id: c.artist_profile_id ?? null,
    })),
});
const form = useForm(initial());
const aliasesText = ref((props.record?.aliases ?? []).join('\n'));
const duration = ref<number | string>(
    props.record?.duration_ms == null ? '' : props.record.duration_ms / 1000,
);
const explicitChoice = ref(
    props.record?.explicit == null
        ? 'unknown'
        : props.record.explicit
          ? 'yes'
          : 'no',
);
watch(
    () => [
        props.workspace.id,
        props.catalogKind,
        props.record?.id,
        props.record?.version,
    ],
    () => {
        form.defaults(initial());
        form.reset();
        form.clearErrors();
        aliasesText.value = (props.record?.aliases ?? []).join('\n');
        duration.value =
            props.record?.duration_ms == null
                ? ''
                : props.record.duration_ms / 1000;
        explicitChoice.value =
            props.record?.explicit == null
                ? 'unknown'
                : props.record.explicit
                  ? 'yes'
                  : 'no';
    },
);
function submit() {
    form.transform((data) => {
        if (props.catalogKind === 'artist_profile') {
            return {
                name: data.name,
                kind: data.kind,
                aliases: aliasesText.value
                    .split('\n')
                    .map((s) => s.trim())
                    .filter(Boolean),
                bio: data.bio,
                members: data.members,
                version: data.version,
            };
        }

        return {
            title: data.title,
            version_name: data.version_name,
            duration_ms:
                duration.value === ''
                    ? null
                    : Math.round(Number(duration.value) * 1000),
            isrc: data.isrc,
            explicit:
                explicitChoice.value === 'unknown'
                    ? null
                    : explicitChoice.value === 'yes',
            version: data.version,
            contributors: data.contributors.map((c) =>
                props.choices.can_link_profiles
                    ? c
                    : {
                          tenant_party_id: c.tenant_party_id,
                          credited_name: c.credited_name,
                          role_code: c.role_code,
                      },
            ),
            ...(props.choices.can_link_works
                ? { work_ids: data.work_ids }
                : {}),
        };
    });

    if (props.record) {
        form.patch(ui.value.update(props.workspace.id, props.record.id));
    } else {
        form.post(ui.value.store(props.workspace.id));
    }
}
</script>
<template>
    <Head :title="`${record ? 'Editar' : 'Crear'} ${ui.singular}`" /><AppLayout
        :breadcrumbs="[{ title: ui.label, href: ui.index(workspace.id) }]"
        ><section class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <h1 class="text-2xl font-semibold">
                {{ record ? 'Editar' : 'Crear' }} {{ ui.singular }}
            </h1>
            <p class="text-sm text-muted-foreground">
                Guarda un borrador con los datos disponibles. Los créditos y
                vínculos son declaraciones; los derechos y los permisos se
                gestionan por separado.
            </p>
            <form class="grid gap-5" @submit.prevent="submit">
                <template v-if="catalogKind === 'recording'"
                    ><div class="grid gap-2">
                        <Label for="title">Título de la grabación</Label
                        ><Input
                            id="title"
                            v-model="form.title"
                            required
                            maxlength="255"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="version-name"
                            >Nombre de versión (opcional)</Label
                        ><Input
                            id="version-name"
                            v-model="form.version_name"
                            maxlength="120"
                            placeholder="Acústica, en vivo, remix…"
                        />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="duration"
                                >Duración en segundos (opcional)</Label
                            ><Input
                                id="duration"
                                v-model="duration"
                                type="number"
                                min="0"
                                max="2147483.647"
                                step="0.001"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="isrc">ISRC declarado (opcional)</Label
                            ><Input
                                id="isrc"
                                v-model="form.isrc"
                                maxlength="32"
                            />
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="explicit">Contenido explícito</Label
                        ><select
                            id="explicit"
                            v-model="explicitChoice"
                            class="rounded-md border bg-background p-2"
                        >
                            <option value="unknown">Sin declarar</option>
                            <option value="no">No</option>
                            <option value="yes">Sí</option>
                        </select>
                    </div>
                    <fieldset
                        v-if="choices.can_link_works"
                        class="grid min-w-0 gap-3 rounded-lg border p-4"
                    >
                        <legend class="px-1 font-semibold">
                            Obras vinculadas (opcional)
                        </legend>
                        <p class="text-sm text-muted-foreground">
                            Puedes vincular varias composiciones. No modifica
                            sus créditos o derechos.
                        </p>
                        <div class="grid max-h-56 gap-2 overflow-auto">
                            <label
                                v-for="work in choices.works"
                                :key="work.id"
                                class="flex items-start gap-2"
                                ><input
                                    v-model="form.work_ids"
                                    type="checkbox"
                                    :value="work.id"
                                    class="mt-1"
                                /><span class="break-words">{{
                                    work.title
                                }}</span></label
                            >
                        </div>
                        <p v-if="!choices.works?.length" class="text-sm">
                            No hay obras disponibles. Puedes añadirlas más
                            adelante.
                        </p>
                    </fieldset>
                    <p v-else class="text-sm text-muted-foreground">
                        Esta edición conserva los vínculos de obras.
                        Administrarlos requiere acceso de lectura de obras en el
                        espacio.
                    </p>
                    <fieldset class="grid min-w-0 gap-4 rounded-lg border p-4">
                        <legend class="px-1 font-semibold">
                            Créditos de grabación
                        </legend>
                        <div
                            v-for="(credit, i) in form.contributors"
                            :key="i"
                            class="grid min-w-0 gap-3 rounded-md border p-3"
                        >
                            <Label :for="`credit-party-${i}`"
                                >Contraparte {{ i + 1 }}</Label
                            ><select
                                :id="`credit-party-${i}`"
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
                                </option></select
                            ><Label :for="`role-${i}`">Crédito</Label
                            ><select
                                :id="`role-${i}`"
                                v-model="credit.role_code"
                                class="rounded-md border bg-background p-2"
                            >
                                <option
                                    v-for="role in choices.roles"
                                    :key="role.code"
                                    :value="role.code"
                                >
                                    {{ role.name }}
                                </option></select
                            ><Label :for="`credit-name-${i}`"
                                >Nombre acreditado (opcional)</Label
                            ><Input
                                :id="`credit-name-${i}`"
                                v-model="credit.credited_name"
                                maxlength="255"
                            />
                            <template v-if="choices.can_link_profiles"
                                ><Label :for="`profile-${i}`"
                                    >Perfil artístico (opcional)</Label
                                ><select
                                    :id="`profile-${i}`"
                                    v-model="credit.artist_profile_id"
                                    class="w-full min-w-0 rounded-md border bg-background p-2"
                                >
                                    <option :value="null">Sin perfil</option>
                                    <option
                                        v-for="profile in choices.profiles"
                                        :key="profile.id"
                                        :value="profile.id"
                                    >
                                        {{ profile.name }}
                                    </option>
                                </select></template
                            >
                            <p v-else class="text-sm text-muted-foreground">
                                Los perfiles ya asociados se conservan al
                                mantener el crédito.
                            </p>
                            <Button
                                type="button"
                                variant="secondary"
                                class="justify-self-start"
                                @click="form.contributors.splice(i, 1)"
                                >Quitar crédito {{ i + 1 }}</Button
                            >
                        </div>
                        <Button
                            v-if="choices.parties.length"
                            type="button"
                            variant="secondary"
                            class="justify-self-start"
                            :disabled="form.contributors.length >= 100"
                            @click="
                                form.contributors.push({
                                    tenant_party_id: '',
                                    credited_name: '',
                                    role_code: 'performer',
                                    artist_profile_id: null,
                                })
                            "
                            >Añadir crédito</Button
                        >
                        <p v-else class="text-sm">
                            Puedes guardar sin créditos y añadir contrapartes
                            más adelante.
                        </p>
                    </fieldset></template
                >
                <template v-else
                    ><div class="grid gap-2">
                        <Label for="name">Nombre artístico</Label
                        ><Input
                            id="name"
                            v-model="form.name"
                            required
                            maxlength="255"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="kind">Tipo de perfil</Label
                        ><select
                            id="kind"
                            v-model="form.kind"
                            class="rounded-md border bg-background p-2"
                        >
                            <option value="solo">Solista</option>
                            <option value="group">Grupo</option>
                            <option value="project">Proyecto</option>
                        </select>
                    </div>
                    <div class="grid gap-2">
                        <Label for="aliases"
                            >Otros nombres (uno por línea, opcional)</Label
                        ><textarea
                            id="aliases"
                            v-model="aliasesText"
                            class="min-h-24 rounded-md border bg-background p-3"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="bio">Biografía (opcional)</Label
                        ><textarea
                            id="bio"
                            v-model="form.bio"
                            maxlength="10000"
                            class="min-h-32 rounded-md border bg-background p-3"
                        />
                    </div>
                    <fieldset class="grid min-w-0 gap-4 rounded-lg border p-4">
                        <legend class="px-1 font-semibold">
                            Integrantes declarados
                        </legend>
                        <p class="text-sm text-muted-foreground">
                            Vincula contrapartes locales sin crear cuentas ni
                            conceder acceso.
                        </p>
                        <div
                            v-for="(member, i) in form.members"
                            :key="i"
                            class="grid min-w-0 gap-3 rounded-md border p-3"
                        >
                            <Label :for="`member-${i}`"
                                >Contraparte {{ i + 1 }}</Label
                            ><select
                                :id="`member-${i}`"
                                v-model="member.tenant_party_id"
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
                                </option></select
                            ><Label :for="`member-name-${i}`"
                                >Nombre acreditado (opcional)</Label
                            ><Input
                                :id="`member-name-${i}`"
                                v-model="member.credited_name"
                                maxlength="255"
                            /><Button
                                type="button"
                                variant="secondary"
                                class="justify-self-start"
                                @click="form.members.splice(i, 1)"
                                >Quitar integrante {{ i + 1 }}</Button
                            >
                        </div>
                        <Button
                            v-if="choices.parties.length"
                            type="button"
                            variant="secondary"
                            class="justify-self-start"
                            :disabled="form.members.length >= 100"
                            @click="
                                form.members.push({
                                    tenant_party_id: '',
                                    credited_name: '',
                                })
                            "
                            >Añadir integrante</Button
                        >
                        <p v-else class="text-sm">
                            Puedes guardar el perfil sin integrantes y completar
                            las fichas más adelante.
                        </p>
                    </fieldset></template
                >
                <p class="text-sm text-muted-foreground">
                    Se muestran hasta 200 referencias autorizadas y las ya
                    vinculadas. Las cargas de audio no están habilitadas.
                </p>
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
                    ><Link class="underline" :href="ui.index(workspace.id)"
                        >Volver al listado</Link
                    >
                </div>
            </form>
        </section></AppLayout
    >
</template>
