<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import WorkspacePagination from '@/components/WorkspacePagination.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { catalogUi } from '@/lib/catalog';
import type { CatalogKind, CatalogRecord } from '@/types/catalog';
import type { Paginated, Workspace } from '@/types/workspace';
const props = defineProps<{
    workspace: Workspace;
    catalogKind: CatalogKind;
    record: CatalogRecord;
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
const ui = computed(() => catalogUi(props.catalogKind));
const form = useForm({
    email: '',
    projection: 'summary',
    days: 7,
    password: '',
    code: '',
});
function invite() {
    form.post(ui.value.invite(props.workspace.id, props.record.id), {
        onFinish: () => form.reset('password', 'code'),
    });
}
</script>
<template>
    <Head title="Compartir acceso" /><AppLayout
        :breadcrumbs="[{ title: ui.label, href: ui.index(workspace.id) }]"
        ><section class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <h1 class="text-2xl font-semibold break-words">
                Compartir {{ record.title || record.name }}
            </h1>
            <p class="text-sm">
                El acceso corresponde al borrador actual y sus cambios hasta el
                vencimiento o revocación. No concede derechos ni acceso a obras,
                grabaciones, perfiles o documentos relacionados.
            </p>
            <p v-if="!mfaReady" role="status">
                Activa y confirma la autenticación de dos factores en Seguridad
                antes de emitir invitaciones.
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
                /><Label for="projection">Acceso que compartes</Label
                ><select
                    id="projection"
                    v-model="form.projection"
                    class="rounded-md border bg-background p-2"
                >
                    <option value="summary">Resumen de metadata</option>
                    <option
                        :value="
                            catalogKind === 'release' ? 'tracks' : 'credits'
                        "
                    >
                        {{
                            catalogKind === 'release'
                                ? 'Resumen y lista completa de pistas: discos, posiciones y títulos capturados'
                                : catalogKind === 'recording'
                                  ? 'Resumen y todos los nombres/créditos de esta grabación'
                                  : 'Resumen y nombres de todos los integrantes declarados'
                        }}
                    </option>
                    <option value="editor">
                        Edición: miembro activo con capacidad y alcance válidos
                    </option>
                </select>
                <p class="text-sm text-muted-foreground">
                    {{
                        catalogKind === 'release'
                            ? 'El resumen no incluye pistas. Compartir la lista no abre las grabaciones, sus obras o créditos.'
                            : catalogKind === 'recording'
                              ? 'Los créditos compartidos incluyen los nombres artísticos capturados; no abren los perfiles u obras vinculados.'
                              : 'El resumen no incluye integrantes ni bio. La edición incluye la biografía, con membership activa.'
                    }}
                </p>
                <Label for="days">Vigencia en días (1–14)</Label
                ><Input
                    id="days"
                    v-model="form.days"
                    type="number"
                    min="1"
                    max="14"
                    required
                /><Label for="password">Confirma tu contraseña</Label
                ><Input
                    id="password"
                    v-model="form.password"
                    type="password"
                    autocomplete="current-password"
                    required
                /><Label for="code">Código de tu autenticador</Label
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
                <Button :disabled="form.processing" class="justify-self-start"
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
                                    ui.resend(
                                        workspace.id,
                                        record.id,
                                        invitation.id,
                                    ),
                                )
                            "
                            >Reenviar enlace</Button
                        ><Button
                            v-if="invitation.status !== 'revoked'"
                            variant="secondary"
                            @click="
                                router.delete(
                                    ui.revoke(
                                        workspace.id,
                                        record.id,
                                        invitation.id,
                                    ),
                                )
                            "
                            >Revocar acceso</Button
                        >
                    </div>
                </li>
            </ul>
            <WorkspacePagination v-bind="invitations" /><Link
                :href="ui.show(workspace.id, record.id)"
                class="underline"
                >Volver al registro</Link
            >
        </section></AppLayout
    >
</template>
