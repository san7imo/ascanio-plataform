<?php

namespace App\Modules\Parties\Data;

use App\Modules\Parties\Models\PartyAffiliation;
use App\Modules\Parties\Models\PartyRelationship;

enum ConnectionKind: string
{
    case Relationship = 'relationship';
    case Affiliation = 'affiliation';

    public function table(): string
    {
        return $this === self::Relationship ? 'party_relationships' : 'party_affiliations';
    }

    public function model(): string
    {
        return $this === self::Relationship ? PartyRelationship::class : PartyAffiliation::class;
    }

    public function foreign(): string
    {
        return $this->value.'_id';
    }

    public function revisions(): string
    {
        return 'party_'.$this->value.'_revisions';
    }

    public function evidence(): string
    {
        return 'party_'.$this->value.'_evidence';
    }

    public function capability(string $action): string
    {
        return 'parties.'.$this->value.'.'.$action;
    }

    public function route(): string
    {
        return 'party-'.$this->value.'s';
    }

    public function summary(): array
    {
        return ['id', 'tenant_id', 'version', 'status', 'valid_from', 'valid_until', ...($this === self::Relationship ? ['representative_name', 'represented_name', 'relationship_type'] : ['party_name', 'organization_name', 'affiliation_type'])];
    }

    public function attributes(): array
    {
        return ['valid_from', 'valid_until', 'territory', 'source_note', ...($this === self::Relationship
            ? ['representative_id', 'represented_id', 'representative_name', 'represented_name', 'relationship_type', 'authority', 'scope_kind', 'scope_label', 'work_id', 'recording_id', 'artist_profile_id', 'release_id']
            : ['tenant_party_id', 'organization_id', 'party_name', 'organization_name', 'affiliation_type', 'membership_reference', 'rights_scope'])];
    }
}
