import type { EvidenceVersion } from './connection';
import type { OwnershipRequirement } from './ownership';
export interface AdministrationSource {
    ownership_id: string;
    revision_id: string;
    activation_id: string;
    mandant_party_id: string;
    mandant_name: string;
    mandant_version: number;
    percentage: string;
    territory_mode: 'worldwide' | 'countries';
    country_codes: string[];
    valid_from: string;
    end_mode: 'date' | 'open';
    valid_until: string | null;
}
export interface AdministrationSnapshot {
    profile: string;
    base: string;
    base_percentage: string;
    work_id: string;
    work_title: string;
    source: AdministrationSource;
    administrator: {
        tenant_party_id: string;
        name: string;
        party_version: number;
    } | null;
    percentage: string | null;
    equivalent_work_percentage: string | null;
    territory_mode: 'unspecified' | 'worldwide' | 'countries';
    country_codes: string[];
    valid_from: string | null;
    end_mode: 'unspecified' | 'date' | 'open';
    valid_until: string | null;
    source_note: string | null;
    can_view_evidence: boolean;
    evidence?: EvidenceVersion[];
    requirements?: OwnershipRequirement[];
}
export interface AdministrationRecord extends AdministrationSnapshot {
    id: string;
    version: number;
    status: string;
    payload_sha256: string;
    can_update: boolean;
    revision_id: string;
    activated_at: string | null;
    can_review: boolean;
    can_activate: boolean;
    can_correct: boolean;
    is_preparer: boolean;
    preparation_blockers: string[];
    source_administration_id: string | null;
}
export interface AdministrationRevision {
    version: number;
    recorded_at: string;
    payload_sha256: string;
    snapshot: AdministrationSnapshot;
}
export interface AdministrationChoices {
    parties: { id: string; display_name: string }[];
    sources: {
        work_id: string;
        work_title: string;
        source: AdministrationSource;
    }[];
    territories: { code: string; name: string }[];
    can_view_evidence: boolean;
    evidence: EvidenceVersion[];
}
