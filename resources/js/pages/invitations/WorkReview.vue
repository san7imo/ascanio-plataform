<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { accept } from '@/routes/resource-invitations';
defineProps<{
    invitation: {
        workspace: string;
        title: string;
        projection: string;
        expires_at: string;
        timezone: string;
    };
}>();
const form = useForm({ confirmation: false });
</script>
<template>
    <Head title="Revisar obra compartida" /><AuthLayout
        title="Invitación a una obra"
        description="Revisa exactamente qué acceso recibirás."
        ><form
            class="grid min-w-0 gap-4"
            @submit.prevent="form.post(accept().url)"
        >
            <h2 class="font-semibold break-words">{{ invitation.title }}</h2>
            <p>Compartida desde {{ invitation.workspace }}.</p>
            <p v-if="invitation.projection === 'summary'">
                Verás título, títulos alternativos, idioma e ISWC declarado. No
                incluye créditos, letra o fichas privadas.
            </p>
            <p v-else-if="invitation.projection === 'credits'">
                Verás el resumen y todos los nombres y roles acreditados en esta
                obra. No incluye letra, porcentajes o contactos privados.
            </p>
            <p v-else>
                Verás letra y créditos; editar requiere mantener una membership
                activa con capacidad de edición y este acceso vigente sobre la
                obra.
            </p>
            <p>
                Se comparte el borrador actual: los cambios posteriores estarán
                visibles hasta el vencimiento o revocación. No es una versión
                contractual congelada.
            </p>
            <p>
                Vence {{ invitation.expires_at }} ({{ invitation.timezone }}).
            </p>
            <p class="text-sm">
                Aceptar no te incorpora al equipo, no asigna derechos musicales
                y no permite consultar otras obras o documentos.
            </p>
            <label class="flex items-start gap-2"
                ><input
                    v-model="form.confirmation"
                    type="checkbox"
                    required
                />Acepto el acceso descrito a esta obra.</label
            >
            <ul role="alert" class="text-sm text-destructive">
                <li v-for="(error, key) in form.errors" :key="key">
                    {{ error }}
                </li>
            </ul>
            <Button :disabled="form.processing">Aceptar invitación</Button>
        </form></AuthLayout
    >
</template>
