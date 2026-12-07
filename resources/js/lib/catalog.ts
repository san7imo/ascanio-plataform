import * as artists from '@/routes/artists';
import * as artistSharing from '@/routes/artists/sharing';
import * as recordings from '@/routes/recordings';
import * as recordingSharing from '@/routes/recordings/sharing';
import * as sharedArtists from '@/routes/shared-artists';
import * as sharedRecordings from '@/routes/shared-recordings';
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
