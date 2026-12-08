import type { EvidenceVersion } from './connection';
export interface OwnershipHolder {
    tenant_party_id: string;
    party_name: string;
    party_version: number;
    percentage: string | null;
}
export interface OwnershipSnapshot {
    work_id: string;
    work_title: string;
    profile: string;
    base: string;
    base_percentage: string;
    holders: OwnershipHolder[];
    requirements?: OwnershipRequirement[];
    territory_mode: 'unspecified' | 'worldwide' | 'countries';
    country_codes: string[];
    valid_from: string | null;
    end_mode: 'unspecified' | 'date' | 'open';
    valid_until: string | null;
    source_note: string | null;
    can_view_evidence: boolean;
    evidence?: EvidenceVersion[];
    allocation: {
        known_total: string;
        unknown_count: number;
        state: 'exact' | 'below' | 'over' | 'incomplete';
    };
}
export interface OwnershipRecord extends OwnershipSnapshot {
    id: string;
    version: number;
    status: string;
    can_update: boolean;
    payload_sha256: string;
    activated_at: string | null;
    revision_id: string;
    can_review: boolean;
    can_activate: boolean;
    can_correct: boolean;
    is_preparer: boolean;
    preparation_blockers: string[];
    source_ownership_id: string | null;
}
export interface OwnershipRevision {
    version: number;
    recorded_at: string;
    payload_sha256: string;
    snapshot: OwnershipSnapshot;
}
export interface OwnershipChoices {
    parties: { id: string; display_name: string }[];
    works: { id: string; label: string }[];
    territories: { code: string; name: string }[];
    can_view_evidence: boolean;
    evidence: EvidenceVersion[];
}

export interface OwnershipRequirement {
    document_version_id: string;
    code: 'signature' | 'representation' | 'other';
    description: string;
}
export interface OwnershipCondition {
    document_version_id: string;
    code: string;
    decision: string;
    justification: string;
}
export interface OwnershipReview {
    decision: 'observed' | 'confirmed';
    recorded_at: string;
    payload_sha256: string;
    conditions?: OwnershipCondition[];
    justification?: string;
}

export type MasterOwnershipSnapshot = Omit<
    OwnershipSnapshot,
    'work_id' | 'work_title'
> & {
    recording_id: string;
    recording_title: string;
    recording_version: number;
};
export type MasterOwnershipRecord = MasterOwnershipSnapshot &
    Pick<
        OwnershipRecord,
        'id' | 'version' | 'status' | 'can_update' | 'payload_sha256'
    >;
export type MasterOwnershipRevision = Omit<OwnershipRevision, 'snapshot'> & {
    snapshot: MasterOwnershipSnapshot;
};
export type MasterOwnershipChoices = Omit<OwnershipChoices, 'works'> & {
    recordings: { id: string; label: string }[];
};
