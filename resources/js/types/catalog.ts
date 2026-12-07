export type CatalogKind = 'recording' | 'artist_profile';
export interface CatalogPerson {
    tenant_party_id?: string;
    credited_name: string;
}
export interface RecordingCredit extends CatalogPerson {
    role_code: string;
    role_name?: string;
    artist_profile_id?: string | null;
    artist_name?: string | null;
}
export interface CatalogRecord {
    id: string;
    version: number;
    status: string;
    title?: string;
    version_name?: string | null;
    duration_ms?: number | null;
    isrc?: string | null;
    explicit?: boolean | null;
    name?: string;
    kind?: 'solo' | 'group' | 'project';
    aliases?: string[];
    bio?: string | null;
    members?: CatalogPerson[];
    contributors?: RecordingCredit[];
    works?: { id: string; title: string }[];
    projection?: 'summary' | 'credits' | 'editor';
    can_update?: boolean;
    can_share?: boolean;
    can_link_works?: boolean;
    can_link_profiles?: boolean;
}
export interface CatalogChoices {
    parties: { id: string; display_name: string }[];
    roles?: { code: string; name: string }[];
    profiles?: { id: string; name: string }[];
    works?: { id: string; title: string }[];
    can_link_works?: boolean;
    can_link_profiles?: boolean;
}
export interface CatalogRevision {
    version: number;
    recorded_at: string;
    snapshot: Partial<CatalogRecord>;
}
