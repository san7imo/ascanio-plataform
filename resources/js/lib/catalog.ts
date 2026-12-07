import * as artists from '@/routes/artists';
import * as artistSharing from '@/routes/artists/sharing';
import * as recordings from '@/routes/recordings';
import * as recordingSharing from '@/routes/recordings/sharing';
import * as releases from '@/routes/releases';
import * as releaseSharing from '@/routes/releases/sharing';
import * as sharedArtists from '@/routes/shared-artists';
import * as sharedRecordings from '@/routes/shared-recordings';
import * as sharedReleases from '@/routes/shared-releases';
import type { CatalogKind } from '@/types/catalog';
const config = {
    recording: {
        label: 'Grabaciones',
        singular: 'grabación',
        index: (w: string) => recordings.index(w).url,
        create: (w: string) => recordings.create(w).url,
        store: (w: string) => recordings.store(w).url,
        show: (w: string, id: string) => recordings.show([w, id]).url,
        edit: (w: string, id: string) => recordings.edit([w, id]).url,
        update: (w: string, id: string) => recordings.update([w, id]).url,
        sharing: (w: string, id: string) => recordingSharing.index([w, id]).url,
        invite: (w: string, id: string) => recordingSharing.store([w, id]).url,
        revoke: (w: string, id: string, i: string) =>
            recordingSharing.revoke([w, id, i]).url,
        resend: (w: string, id: string, i: string) =>
            recordingSharing.resend([w, id, i]).url,
        sharedIndex: sharedRecordings.index().url,
        sharedShow: (id: string) => sharedRecordings.show(id).url,
    },
    release: {
        label: 'Lanzamientos',
        singular: 'lanzamiento',
        index: (w: string) => releases.index(w).url,
        create: (w: string) => releases.create(w).url,
        store: (w: string) => releases.store(w).url,
        show: (w: string, id: string) => releases.show([w, id]).url,
        edit: (w: string, id: string) => releases.edit([w, id]).url,
        update: (w: string, id: string) => releases.update([w, id]).url,
        sharing: (w: string, id: string) => releaseSharing.index([w, id]).url,
        invite: (w: string, id: string) => releaseSharing.store([w, id]).url,
        revoke: (w: string, id: string, i: string) =>
            releaseSharing.revoke([w, id, i]).url,
        resend: (w: string, id: string, i: string) =>
            releaseSharing.resend([w, id, i]).url,
        sharedIndex: sharedReleases.index().url,
        sharedShow: (id: string) => sharedReleases.show(id).url,
    },
    artist_profile: {
        label: 'Perfiles artísticos',
        singular: 'perfil artístico',
        index: (w: string) => artists.index(w).url,
        create: (w: string) => artists.create(w).url,
        store: (w: string) => artists.store(w).url,
        show: (w: string, id: string) => artists.show([w, id]).url,
        edit: (w: string, id: string) => artists.edit([w, id]).url,
        update: (w: string, id: string) => artists.update([w, id]).url,
        sharing: (w: string, id: string) => artistSharing.index([w, id]).url,
        invite: (w: string, id: string) => artistSharing.store([w, id]).url,
        revoke: (w: string, id: string, i: string) =>
            artistSharing.revoke([w, id, i]).url,
        resend: (w: string, id: string, i: string) =>
            artistSharing.resend([w, id, i]).url,
        sharedIndex: sharedArtists.index().url,
        sharedShow: (id: string) => sharedArtists.show(id).url,
    },
};
export const catalogUi = (kind: CatalogKind) => config[kind];
export const profileKindLabels: Record<string, string> = {
    solo: 'Solista',
    group: 'Grupo',
    project: 'Proyecto',
};
export const recordingRoleLabels: Record<string, string> = {
    performer: 'Intérprete',
    producer: 'Productor/a',
    remixer: 'Remixer',
    engineer: 'Ingeniero/a de grabación',
};

export const releaseTypeLabels: Record<string, string> = {
    single: 'Single',
    ep: 'EP',
    album: 'Álbum',
    compilation: 'Compilación',
    other: 'Otro',
};
