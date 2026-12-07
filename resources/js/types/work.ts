export interface WorkCredit {
    tenant_party_id?: string;
    credited_name: string;
    role_code: string;
    role_name?: string;
}
export interface WorkSummary {
    id: string;
    title: string;
    language: string | null;
    iswc: string | null;
    status: string;
    version: number;
}
export interface WorkDetail extends WorkSummary {
    alternate_titles: string[];
    lyrics?: string | null;
    contributors?: WorkCredit[];
    projection: 'summary' | 'credits' | 'editor';
    can_update: boolean;
    can_share: boolean;
}
export interface WorkChoices {
    parties: { id: string; display_name: string }[];
    roles: { code: string; name: string }[];
}

export interface WorkRevision {
    version: number;
    recorded_at: string;
    snapshot: Pick<
        WorkDetail,
        | 'title'
        | 'alternate_titles'
        | 'language'
        | 'iswc'
        | 'lyrics'
        | 'contributors'
        | 'status'
    >;
}
