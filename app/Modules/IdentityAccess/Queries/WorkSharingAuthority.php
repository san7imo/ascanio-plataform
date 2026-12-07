<?php

namespace App\Modules\IdentityAccess\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

final class WorkSharingAuthority
{
    public function constrain(Builder $query, string $table): Builder
    {
        $query->join('tenants as custody', 'custody.id', '=', $table.'.tenant_id')
            ->join('tenant_memberships as source', function (JoinClause $join) use ($table) {
                $join->on('source.tenant_id', '=', $table.'.tenant_id')->on('source.id', '=', $table.'.source_membership_id')
                    ->on('source.user_id', '=', $table.'.inviter_id')->on('source.access_version', '=', $table.'.source_access_version');
            })->join('users as author', 'author.id', '=', 'source.user_id')
            ->whereNotNull($table.'.work_id')->where('custody.status', 'active')->where('source.status', 'active')
            ->where('author.status', 'active')->whereNotNull('author.email_verified_at');
        foreach (['tenant.view' => false, 'catalog.work.share' => false, 'catalog.work.view' => true, 'catalog.work.update' => true] as $code => $delegable) {
            $predicate = function ($exists) use ($code, $delegable) {
                $exists->selectRaw('1')->from('membership_roles as mr')->join('role_permissions as rp', function (JoinClause $join) {
                    $join->on('rp.tenant_id', '=', 'mr.tenant_id')->on('rp.role_id', '=', 'mr.role_id');
                })->join('permissions as p', 'p.id', '=', 'rp.permission_id')
                    ->whereColumn('mr.tenant_id', 'source.tenant_id')->whereColumn('mr.membership_id', 'source.id')
                    ->where('mr.access_scope', 'tenant')->where('p.code', $code)->when($delegable, fn ($q) => $q->where('rp.is_delegable', true));
            };
            if ($code === 'catalog.work.update') {
                $query->where(fn ($q) => $q->where($table.'.capability', 'catalog.work.view')->orWhereExists($predicate));
            } else {
                $query->whereExists($predicate);
            }
        }

        if ($table === 'resource_invitations') {
            $query->where(fn ($q) => $q->where($table.'.projection', '<>', 'editor')->orWhereExists(function ($members) use ($table) {
                $members->selectRaw('1')->from('tenant_memberships as editing_member')->join('users as editing_user', 'editing_user.id', '=', 'editing_member.user_id')
                    ->whereColumn('editing_member.tenant_id', $table.'.tenant_id')->whereColumn('editing_user.email', $table.'.recipient_email')
                    ->where('editing_member.status', 'active')->where('editing_user.status', 'active')->whereNotNull('editing_user.email_verified_at');
            }));
        }

        return $query->select($table.'.*');
    }
}
