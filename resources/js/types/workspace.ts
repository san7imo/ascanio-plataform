export type Workspace = {
    id: string;
    name: string;
    locale: string;
    timezone: string;
    can_view_administrations: boolean;
    can_view_master_ownerships: boolean;
    can_view_ownerships: boolean;
    can_view_relationships: boolean;
    can_view_affiliations: boolean;
    can_view_releases: boolean;
    can_view_recordings: boolean;
    can_view_artists: boolean;
    can_view_works: boolean;
    can_view_documents: boolean;
    can_view_parties: boolean;
    can_update: boolean;
    can_view_members: boolean;
    can_revoke_members: boolean;
    can_invite_members: boolean;
    can_manage_roles: boolean;
    can_assign_roles: boolean;
    can_transfer_ownership: boolean;
};

export type Paginated<T> = {
    data: T[];
    total: number;
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
