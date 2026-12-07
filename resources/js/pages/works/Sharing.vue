<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import WorkspacePagination from '@/components/WorkspacePagination.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { show } from '@/routes/works';
import { resend, revoke, store } from '@/routes/works/sharing';
import type { WorkDetail } from '@/types/work';
import type { Paginated, Workspace } from '@/types/workspace';
const props = defineProps<{
    workspace: Workspace;
    work: WorkDetail;
    mfaReady: boolean;
    invitations: Paginated<{
        id: string;
        recipient_email: string;
        projection: string;
        status: string;
        delivery_status: string;
        expires_at: string;
        can_resend: boolean;
    }>;
}>();
const form = useForm({
    email: '',
    projection: 'summary',
    days: 7,
    password: '',
    code: '',
});
function invite() {
    form.post(store([props.workspace.id, props.work.id]).url, {
        onFinish: () => form.reset('password', 'code'),
    });
}
</script>
<template>
    <Head title="Compartir obra" /><AppLayout
        :breadcrumbs="[
            { title: work.title, href: show([workspace.id, work.id]) },
        ]"
        ><section class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <h1 class="text-2xl font-semibold">Compartir {{ work.title }}</h1>
            <p class="text-sm">
                El acceso corresponde al borrador actual y sus cambios
                posteriores hasta el vencimiento o revocación. No concede
                derechos musicales ni acceso al resto del catálogo.
            </p>
            <p v-if="!mfaReady" role="status">
                Activa y confirma la autenticación de dos factores en los
                ajustes de seguridad antes de emitir invitaciones.
            </p>
            <form
                v-else
                class="grid gap-4 rounded-lg border p-4"
                @submit.prevent="invite"
            >
                <Label for="recipient">Correo del destinatario</Label
                ><Input
                    id="recipient"
                    v-model="form.email"
                    type="email"
                    required
                    maxlength="254"
                />
                <Label for="projection">Acceso que compartes</Label
                ><select
                    id="projection"
                    v-model="form.projection"
                    class="rounded-md border bg-background p-2"
                >
                    <option value="summary">
                        Resumen: título, idioma e ISWC
                    </option>
                    <option value="credits">
                        Resumen y todos los nombres/créditos de esta obra
                    </option>
                    <option value="editor">
                        Edición: miembro activo con capacidad de editar, incluye
                        letra y créditos
                    </option>
                </select>
                <Label for="days">Vigencia en días (1–14)</Label
                ><Input
                    id="days"
                    v-model="form.days"
                    type="number"
                    min="1"
                    max="14"
                    required
                />
                <Label for="password">Confirma tu contraseña</Label
                ><Input
                    id="password"
                    v-model="form.password"
                    type="password"
                    autocomplete="current-password"
                    required
                />
                <Label for="code">Código de tu autenticador</Label
                ><Input
                    id="code"
                    v-model="form.code"
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                    maxlength="6"
                    required
                    autocomplete="one-time-code"
                />
                <ul role="alert" class="text-sm text-destructive">
                    <li v-for="(error, key) in form.errors" :key="key">
                        {{ error }}
                    </li>
                </ul>
                <Button class="justify-self-start" :disabled="form.processing"
                    >Crear invitación</Button
                >
            </form>
            <ul class="grid gap-3">
                <li
                    v-for="invitation in invitations.data"
                    :key="invitation.id"
                    class="grid gap-3 rounded-lg border p-4"
                >
                    <p class="break-words">
                        {{ invitation.recipient_email }} ·
                        {{ invitation.projection }}
                    </p>
                    <p class="text-sm">
                        {{ invitation.status }} · Entrega:
                        {{ invitation.delivery_status }} · Vence
                        {{ invitation.expires_at }} ({{ workspace.timezone }})
                    </p>
                    <div class="flex flex-wrap gap-3">
                        <Button
                            v-if="invitation.can_resend"
                            variant="secondary"
                            @click="
                                router.post(
                                    resend([
                                        workspace.id,
                                        work.id,
                                        invitation.id,
                                    ]).url,
                                )
                            "
                            >Reenviar enlace</Button
                        ><Button
                            v-if="invitation.status !== 'revoked'"
                            variant="secondary"
                            @click="
                                router.delete(
                                    revoke([
                                        workspace.id,
                                        work.id,
                                        invitation.id,
                                    ]).url,
                                )
                            "
                            >Revocar acceso</Button
                        >
                    </div>
                </li>
            </ul>
            <WorkspacePagination v-bind="invitations" /><Link
                class="underline"
                :href="show([workspace.id, work.id])"
                >Volver a la obra</Link
            >
        </section></AppLayout
    >
</template>
