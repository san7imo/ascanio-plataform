<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\Catalog\Queries\CatalogQueries;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\CatalogGrantAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class SharedCatalogController extends Controller
{
    public function index(Request $request, string $catalog_kind, CatalogGrantAccess $access)
    {
        $kind = CatalogKind::from($catalog_kind);
        $request->validate(['search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1']]);
        $label = $kind === CatalogKind::Recording ? 'title' : 'name';
        $records = $access->query($request->user(), $kind)->join($kind->table().' as r', function ($j) use ($kind) {
            $j->on('r.tenant_id', '=', 'resource_grants.tenant_id')->on('r.id', '=', 'resource_grants.'.$kind->target());
        })->when($request->filled('search'), fn ($q) => $q->where('r.'.$label, 'ilike', '%'.$request->string('search').'%'))
            ->select(['resource_grants.id', 'resource_grants.projection', 'r.'.$label.' as display_name'])->orderBy('resource_grants.id')->paginate(10, ['resource_grants.id', 'resource_grants.projection', 'r.'.$label.' as display_name'])->through(fn ($r) => ['id' => $r->id, 'display_name' => $r->display_name, 'projection' => $r->projection]);

        return Inertia::render('catalog/SharedIndex', ['catalogKind' => $kind->value, 'records' => $records, 'search' => $request->string('search')->toString()]);
    }

    public function show(Request $request, string $grant, string $catalog_kind, CatalogGrantAccess $access, CatalogQueries $queries, RecordAudit $audit)
    {
        $kind = CatalogKind::from($catalog_kind);
        $grant = $access->find($request->user(), $kind, $grant);
        Gate::authorize('view', $grant);
        $tenant = Tenant::query()->findOrFail($grant->tenant_id);
        $model = $kind->model();
        $record = $model::query()->where('tenant_id', $tenant->id)->findOrFail($grant->{$kind->target()});
        $projection = $queries->project($kind, $record, $grant->projection);
        unset($projection['id']);
        $audit->execute($request->user(), $tenant, $kind->value.'.shared_viewed', $kind->value, $record->id, ['grant_id' => $grant->id, 'version' => $record->version, 'projection' => $grant->projection]);

        return Inertia::render('catalog/SharedShow', ['catalogKind' => $kind->value, 'record' => $projection, 'source' => ['name' => $tenant->name, 'expires_at' => $grant->expires_at->setTimezone($tenant->timezone)->format('Y-m-d H:i'), 'timezone' => $tenant->timezone]])->toResponse($request)->header('Cache-Control', 'no-store, private');
    }
}
