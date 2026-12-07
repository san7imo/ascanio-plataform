<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Building2, LayoutGrid } from 'lucide-vue-next';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as sharedArtists } from '@/routes/shared-artists';
import { index as sharedDocuments } from '@/routes/shared-documents';
import { index as sharedRecordings } from '@/routes/shared-recordings';
import { index as sharedReleases } from '@/routes/shared-releases';
import { index as sharedWorks } from '@/routes/shared-works';
import { index as workspaces } from '@/routes/workspaces';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Inicio',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Documentos compartidos',
        href: sharedDocuments(),
        icon: Building2,
    },
    { title: 'Obras compartidas', href: sharedWorks(), icon: Building2 },
    {
        title: 'Grabaciones compartidas',
        href: sharedRecordings(),
        icon: Building2,
    },
    {
        title: 'Lanzamientos compartidos',
        href: sharedReleases(),
        icon: Building2,
    },
    { title: 'Perfiles compartidos', href: sharedArtists(), icon: Building2 },
    { title: 'Mis espacios', href: workspaces(), icon: Building2 },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
