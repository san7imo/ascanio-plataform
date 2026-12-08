<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { index as artists } from '@/routes/artists';
import { index as administrations } from '@/routes/composition-administrations';
import { index as ownerships } from '@/routes/composition-ownerships';
import { index as documents } from '@/routes/documents';
import { index as masterOwnerships } from '@/routes/master-ownerships';
import { index as parties } from '@/routes/parties';
import { index as affiliations } from '@/routes/party-affiliations';
import { index as relationships } from '@/routes/party-relationships';
import { index as recordings } from '@/routes/recordings';
import { index as releases } from '@/routes/releases';
import { index as works } from '@/routes/works';
import { index, invitations, members, roles, show } from '@/routes/workspaces';
import type { Workspace } from '@/types/workspace';

defineProps<{ workspace: Workspace }>();
</script>

<template>
    <nav class="flex flex-wrap gap-4 text-sm" aria-label="Espacio de trabajo">
        <Link :href="index()" class="underline">Cambiar de espacio</Link>
        <Link :href="show(workspace.id)" class="underline"
            >Resumen y ajustes</Link
        >
        <Link
            v-if="workspace.can_view_works"
            :href="works(workspace.id)"
            class="underline"
            >Obras</Link
        >
        <Link
            v-if="workspace.can_view_ownerships"
            :href="ownerships(workspace.id)"
            class="underline"
            >Titularidad de composiciones</Link
        >
        <Link
            v-if="workspace.can_view_administrations"
            :href="administrations(workspace.id)"
            class="underline"
            >Administración de composiciones</Link
        >
        <Link
            v-if="workspace.can_view_master_ownerships"
            :href="masterOwnerships(workspace.id)"
            class="underline"
            >Titularidad de masters</Link
        >
        <Link
            v-if="workspace.can_view_recordings"
            :href="recordings(workspace.id)"
            class="underline"
            >Grabaciones</Link
        >
        <Link
            v-if="workspace.can_view_releases"
            :href="releases(workspace.id)"
            class="underline"
            >Lanzamientos</Link
        >
        <Link
            v-if="workspace.can_view_artists"
            :href="artists(workspace.id)"
            class="underline"
            >Perfiles artísticos</Link
        >
        <Link
            v-if="workspace.can_view_documents"
            :href="documents(workspace.id)"
            class="underline"
            >Documentos</Link
        >
        <Link
            v-if="workspace.can_view_parties"
            :href="parties(workspace.id)"
            class="underline"
            >Contrapartes</Link
        >
        <Link
            v-if="workspace.can_view_relationships"
            :href="relationships(workspace.id)"
            class="underline"
            >Relaciones</Link
        >
        <Link
            v-if="workspace.can_view_affiliations"
            :href="affiliations(workspace.id)"
            class="underline"
            >Afiliaciones</Link
        >
        <Link
            v-if="workspace.can_view_members"
            :href="members(workspace.id)"
            class="underline"
            >Membresías</Link
        >
        <Link
            v-if="workspace.can_manage_roles"
            :href="roles(workspace.id)"
            class="underline"
            >Roles y capacidades</Link
        >
        <Link
            v-if="workspace.can_invite_members"
            :href="invitations(workspace.id)"
            class="underline"
            >Invitaciones</Link
        >
    </nav>
</template>
