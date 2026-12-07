<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import { index } from '@/routes/shared-works';
import type { WorkDetail } from '@/types/work';
defineProps<{
    work: Omit<WorkDetail, 'id' | 'can_update' | 'can_share'>;
    source: { name: string; expires_at: string; timezone: string };
}>();
</script>
<template>
    <Head :title="work.title" /><AppLayout
        :breadcrumbs="[{ title: 'Obras compartidas', href: index() }]"
        ><article class="grid max-w-3xl gap-5 p-4 sm:p-6">
            <h1 class="text-2xl font-semibold break-words">{{ work.title }}</h1>
            <p>
                Compartida desde {{ source.name }} · Vence
                {{ source.expires_at }} ({{ source.timezone }})
            </p>
            <p class="text-sm">
                Borrador actual · Versión {{ work.version }}. Su contenido puede
                cambiar mientras el acceso esté vigente.
            </p>
            <dl class="grid gap-2">
                <dt class="font-medium">Idioma</dt>
                <dd>{{ work.language || 'Sin declarar' }}</dd>
                <dt class="font-medium">ISWC declarado</dt>
                <dd>{{ work.iswc || 'Sin declarar' }}</dd>
                <dt class="font-medium">Títulos alternativos</dt>
                <dd>
                    {{
                        work.alternate_titles.join(' · ') ||
                        'Sin títulos alternativos'
                    }}
                </dd>
            </dl>
            <section v-if="work.contributors">
                <h2 class="mb-3 font-semibold">
                    Créditos compartidos explícitamente
                </h2>
                <ul>
                    <li v-for="(credit, i) in work.contributors" :key="i">
                        {{ credit.credited_name }} · {{ credit.role_name }}
                    </li>
                </ul>
            </section>
            <section v-if="work.projection === 'editor'">
                <h2 class="mb-3 font-semibold">Letra</h2>
                <p class="break-words whitespace-pre-wrap">
                    {{ work.lyrics || 'Sin letra añadida.' }}
                </p>
                <p class="mt-3 text-sm">
                    Para editar, abre esta obra desde tu membership del espacio
                    custodio. Este portal es de consulta.
                </p>
            </section>
            <p class="text-sm text-muted-foreground">
                Este acceso no acredita titularidad ni representación y no
                incluye documentos, fichas privadas, historial o el resto del
                catálogo.
            </p>
            <Link :href="index()" class="underline"
                >Volver a obras compartidas</Link
            >
        </article></AppLayout
    >
</template>
