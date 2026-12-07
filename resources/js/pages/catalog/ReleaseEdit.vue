<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { catalogUi, releaseTypeLabels } from '@/lib/catalog';
import type { CatalogChoices, CatalogRecord } from '@/types/catalog';
import type { Workspace } from '@/types/workspace';
const props = defineProps<{
    workspace: Workspace;
    record: CatalogRecord | null;
    choices: CatalogChoices;
}>();
const ui = catalogUi('release');
const heading = computed(() =>
    props.record ? 'Editar lanzamiento' : 'Crear lanzamiento',
);
const form = useForm({
    title: props.record?.title || '',
    release_type: props.record?.release_type || '',
    upc: props.record?.upc || '',
    release_date: props.record?.release_date || '',
    version: props.record?.version,
    tracks: (props.record?.tracks || []).map((t) => ({
        id: t.id,
        recording_id: t.recording_id || '',
        disc_number: t.disc_number,
        position: t.position,
    })),
});
const add = () => {
    const disc = form.tracks.at(-1)?.disc_number || 1;
    const position =
        Math.max(
            0,
            ...form.tracks
                .filter((t) => Number(t.disc_number) === Number(disc))
                .map((t) => Number(t.position)),
        ) + 1;
    form.tracks.push({
        id: undefined,
        recording_id: '',
        disc_number: disc,
        position,
    });
};
const move = (index: number, delta: number) => {
    const other = index + delta;

    if (other < 0 || other >= form.tracks.length) {
        return;
    }

    const a = form.tracks[index];
    const b = form.tracks[other];
    [a.disc_number, b.disc_number] = [b.disc_number, a.disc_number];
    [a.position, b.position] = [b.position, a.position];
    [form.tracks[index], form.tracks[other]] = [b, a];
};
const save = () => {
    form.transform((data) => {
        const payload: Record<string, unknown> = { ...data };

        if (!props.record) {
            delete payload.version;
        }

        if (!props.choices.can_link_recordings) {
            delete payload.tracks;
        } else {
            payload.tracks = data.tracks.map((t) => ({
                ...(t.id ? { id: t.id } : {}),
                recording_id: t.recording_id,
                disc_number: t.disc_number,
                position: t.position,
            }));
        }

        return payload;
    });

    if (props.record) {
        form.patch(ui.update(props.workspace.id, props.record.id));
    } else {
        form.post(ui.store(props.workspace.id));
    }
};
</script>
<template>
    <Head :title="heading" />
    <AppLayout
        :breadcrumbs="[{ title: 'Lanzamientos', href: ui.index(workspace.id) }]"
    >
        <section class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <h1 class="text-2xl font-semibold">{{ heading }}</h1>
            <p class="text-sm text-muted-foreground">
                Organiza un borrador con los datos disponibles. Puedes
                reutilizar grabaciones en varios lanzamientos; guardar no
                publica ni distribuye música.
            </p>
            <form class="grid min-w-0 gap-5" @submit.prevent="save">
                <div class="grid gap-2">
                    <Label for="release-title">Título del lanzamiento</Label
                    ><Input
                        id="release-title"
                        v-model="form.title"
                        required
                        maxlength="255"
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="release-type">Tipo (opcional)</Label
                    ><select
                        id="release-type"
                        v-model="form.release_type"
                        class="rounded-md border bg-background p-2"
                    >
                        <option value="">Sin declarar</option>
                        <option
                            v-for="(label, value) in releaseTypeLabels"
                            :key="value"
                            :value="value"
                        >
                            {{ label }}
                        </option>
                    </select>
                </div>
                <div class="grid gap-2">
                    <Label for="release-upc">UPC declarado (opcional)</Label
                    ><Input
                        id="release-upc"
                        v-model="form.upc"
                        maxlength="32"
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="release-date">Fecha declarada (opcional)</Label
                    ><Input
                        id="release-date"
                        v-model="form.release_date"
                        type="date"
                    />
                </div>
                <fieldset
                    v-if="choices.can_link_recordings"
                    class="grid min-w-0 gap-4 rounded-lg border p-4"
                >
                    <legend class="px-1 font-semibold">
                        Lista de pistas (opcional)
                    </legend>
                    <p class="text-sm text-muted-foreground">
                        Cada posición es única en su disco. Una grabación puede
                        repetirse en otra posición. Los títulos y versiones
                        quedan capturados; cambiar la grabación captura su
                        nombre actual.
                    </p>
                    <div
                        v-for="(track, i) in form.tracks"
                        :key="track.id || i"
                        class="grid min-w-0 gap-3 rounded-md border p-3"
                    >
                        <Label :for="`track-${i}`"
                            >Grabación de la pista {{ i + 1 }}</Label
                        >
                        <select
                            :id="`track-${i}`"
                            v-model="track.recording_id"
                            required
                            class="w-full min-w-0 rounded-md border bg-background p-2"
                        >
                            <option value="" disabled>
                                Selecciona una grabación
                            </option>
                            <option
                                v-for="r in choices.recordings"
                                :key="r.id"
                                :value="r.id"
                            >
                                {{ r.title
                                }}{{
                                    r.version_name ? ` · ${r.version_name}` : ''
                                }}
                            </option>
                        </select>
                        <div class="grid min-w-0 grid-cols-2 gap-3">
                            <div class="grid min-w-0 gap-2">
                                <Label :for="`disc-${i}`">Disco</Label
                                ><Input
                                    :id="`disc-${i}`"
                                    v-model="track.disc_number"
                                    type="number"
                                    required
                                    min="1"
                                    max="999"
                                />
                            </div>
                            <div class="grid min-w-0 gap-2">
                                <Label :for="`position-${i}`">Posición</Label
                                ><Input
                                    :id="`position-${i}`"
                                    v-model="track.position"
                                    type="number"
                                    required
                                    min="1"
                                    max="9999"
                                />
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="secondary"
                                :disabled="i === 0"
                                :aria-label="`Subir pista ${i + 1}`"
                                @click="move(i, -1)"
                                >Subir</Button
                            >
                            <Button
                                type="button"
                                variant="secondary"
                                :disabled="i === form.tracks.length - 1"
                                :aria-label="`Bajar pista ${i + 1}`"
                                @click="move(i, 1)"
                                >Bajar</Button
                            >
                            <Button
                                type="button"
                                variant="secondary"
                                :aria-label="`Quitar pista ${i + 1}`"
                                @click="form.tracks.splice(i, 1)"
                                >Quitar</Button
                            >
                        </div>
                    </div>
                    <p v-if="!form.tracks.length" class="text-sm">
                        Sin pistas añadidas.
                    </p>
                    <Button
                        type="button"
                        variant="secondary"
                        class="justify-self-start"
                        :disabled="
                            form.tracks.length >= 500 ||
                            !choices.recordings?.length
                        "
                        @click="add"
                        >Añadir pista</Button
                    >
                    <p v-if="!choices.recordings?.length" class="text-sm">
                        Crea primero una grabación para añadir pistas. Puedes
                        guardar el lanzamiento vacío.
                    </p>
                </fieldset>
                <p v-else class="rounded-lg border p-4 text-sm">
                    La lista de pistas se conserva al guardar. Gestionarla
                    requiere lectura de grabaciones del espacio.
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
                                ? ui.show(workspace.id, record.id)
                                : ui.index(workspace.id)
                        "
                        class="underline"
                        >Cancelar</Link
                    >
                </div>
            </form>
        </section>
    </AppLayout>
</template>
