<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { accept } from '@/routes/resource-invitations';
import type { CatalogKind } from '@/types/catalog';
defineProps<{
    catalogKind: CatalogKind;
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
    <Head title="Revisar invitación de catálogo" /><AuthLayout
        title="Revisar acceso compartido"
        description="Comprueba qué datos recibirás antes de aceptar."
        ><form
            class="grid min-w-0 gap-4"
            @submit.prevent="form.post(accept().url)"
        >
            <h2 class="font-semibold break-words">{{ invitation.title }}</h2>
            <p>Compartido desde {{ invitation.workspace }}.</p>
            <p v-if="invitation.projection === 'summary'">
                {{
                    catalogKind === 'release'
                        ? 'Consultarás título, tipo, UPC declarado y fecha del lanzamiento. No incluye la lista de pistas.'
                        : catalogKind === 'recording'
                          ? 'Consultarás título, nombre de versión, duración, ISRC y explicit declarados. No incluye créditos u obras vinculadas.'
                          : 'Consultarás nombre, tipo y otros nombres del perfil. No incluye biografía o integrantes.'
                }}
            </p>
            <p v-else-if="invitation.projection === 'tracks'">
                Consultarás el resumen y la lista completa de pistas, con disco,
                posición, título y versión capturados. No abre grabaciones,
                obras, perfiles ni archivos relacionados.
            </p>
            <p v-else-if="invitation.projection === 'credits'">
                {{
                    catalogKind === 'recording'
                        ? 'Consultarás el resumen y todos los nombres/roles acreditados, incluidos los nombres artísticos capturados. No abre los perfiles u obras vinculados.'
                        : 'Consultarás el resumen y los nombres de todos los integrantes declarados. No incluye bio o contactos privados.'
                }}
            </p>
            <p v-else>
                Consultarás la metadata completa{{
                    catalogKind === 'artist_profile'
                        ? ', biografía e integrantes'
                        : catalogKind === 'release'
                          ? ' y lista de pistas'
                          : ' y créditos'
                }}. Editar requiere membership activa, capacidad y alcance sobre
                este registro. No habilita recursos relacionados.
            </p>
            <p>
                Se comparte el borrador actual y los cambios posteriores hasta
                vencimiento o revocación; no es una versión contractual
                congelada.
            </p>
            <p>
                Vence {{ invitation.expires_at }} ({{ invitation.timezone }}).
            </p>
            <p class="text-sm">
                Aceptar no crea membership, no asigna derechos y no permite
                consultar otros perfiles, grabaciones, obras, documentos o
                fichas privadas.
            </p>
            <label class="flex items-start gap-2"
                ><input
                    v-model="form.confirmation"
                    type="checkbox"
                    required
                />Acepto el acceso descrito a este registro.</label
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
