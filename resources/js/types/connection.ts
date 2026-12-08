export type ConnectionKind = 'relationship' | 'affiliation';
export type ScopeKind =
    'party' | 'work' | 'recording' | 'artist_profile' | 'release';
export interface EvidenceVersion {
    version_id: string;
    document_id: string;
    title: string;
    number: number;
    filename: string;
    scan_status: string;
    sha256: string;
    can_download: boolean;
}
export interface ConnectionRecord {
    id: string;
    version: number;
    status: string;
    representative_id?: string;
    represented_id?: string;
    representative_name?: string;
    represented_name?: string;
    relationship_type?: string;
    authority?: string | null;
    scope_kind?: ScopeKind;
    scope_label?: string | null;
    work_id?: string | null;
    recording_id?: string | null;
    artist_profile_id?: string | null;
    release_id?: string | null;
    tenant_party_id?: string;
    organization_id?: string;
    party_name?: string;
    organization_name?: string;
    affiliation_type?: string;
    membership_reference?: string | null;
    rights_scope?: string | null;
    valid_from: string | null;
    valid_until: string | null;
    territory: string | null;
    source_note: string | null;
    can_update?: boolean;
    can_edit_scope?: boolean;
    can_view_evidence?: boolean;
    evidence?: EvidenceVersion[];
}
export interface ConnectionChoices {
    parties: { id: string; display_name: string; kind: string }[];
    resources: Partial<Record<ScopeKind, { id: string; label: string }[]>>;
    can_edit_scope: boolean;
    can_view_evidence: boolean;
    evidence: EvidenceVersion[];
}
export interface ConnectionRevision {
    version: number;
    recorded_at: string;
    snapshot: Partial<ConnectionRecord>;
}
