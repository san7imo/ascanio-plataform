<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\Work;
use App\Modules\Catalog\Queries\WorkQueries;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkGrantAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class SharedWorkController extends Controller
{
    public function index(Request $request, WorkGrantAccess $access)
    {
        $request->validate(['search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1']]);
        $search = $request->string('search')->toString();
        $grants = $access->query($request->user())->join('works as w', function ($join) {
            $join->on('w.tenant_id', '=', 'resource_grants.tenant_id')->on('w.id', '=', 'resource_grants.work_id');
        })->when($search !== '', fn ($q) => $q->where('w.title', 'ilike', '%'.$search.'%'))
            ->select(['resource_grants.id', 'resource_grants.projection', 'w.title'])->orderBy('resource_grants.created_at')->orderBy('resource_grants.id')->paginate(10, ['resource_grants.id', 'resource_grants.projection', 'w.title'])
            ->through(fn ($grant) => ['id' => $grant->id, 'title' => $grant->title, 'projection' => $grant->projection]);

        return Inertia::render('works/SharedIndex', ['works' => $grants, 'search' => $search]);
    }

    public function show(Request $request, string $grant, WorkGrantAccess $access, WorkQueries $queries, RecordAudit $audit)
    {
        $grant = $access->find($request->user(), $grant);
        Gate::authorize('view', $grant);
        $tenant = Tenant::query()->findOrFail($grant->tenant_id);
        $work = Work::query()->where('tenant_id', $tenant->id)->findOrFail($grant->work_id);
        $audit->execute($request->user(), $tenant, 'work.shared_viewed', 'work', $work->id, ['grant_id' => $grant->id, 'version' => $work->version]);
        $projection = $queries->project($work, $grant->projection);
        // Local identity IDs are not part of the external recipient projection.
        if (isset($projection['contributors'])) {
            $projection['contributors'] = array_map(fn ($credit) => ['credited_name' => $credit->credited_name, 'role_code' => $credit->role_code, 'role_name' => $credit->role_name], $projection['contributors']);
        }
        unset($projection['id']);

        return Inertia::render('works/SharedShow', ['work' => $projection, 'source' => ['name' => $tenant->name, 'expires_at' => $grant->expires_at->setTimezone($tenant->timezone)->format('Y-m-d H:i'), 'timezone' => $tenant->timezone]])
            ->toResponse($request)->header('Cache-Control', 'no-store, private');
    }
}
