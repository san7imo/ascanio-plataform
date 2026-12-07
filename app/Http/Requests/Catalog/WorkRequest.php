<?php

namespace App\Http\Requests\Catalog;

use App\Modules\Catalog\Data\WorkInput;
use App\Modules\Catalog\Models\Work;
use App\Modules\Catalog\Queries\WorkQueries;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class WorkRequest extends FormRequest
{
    public function authorize(): bool
    {
        $tenant = $this->route('workspace');
        if ($this->isMethod('post')) {
            return Gate::allows('create', [Work::class, $tenant]);
        }
        $work = app(WorkQueries::class)->find($this->user(), $tenant, $this->route('work'));

        return Gate::allows('update', [$work, $tenant]);
    }

    public function rules(): array
    {
        $tenant = $this->route('workspace');
        $rules = WorkInput::rules($tenant->id, ! $this->isMethod('post'));
        if (! app(WorkspaceAccess::class)->allows($this->user(), $tenant, 'parties.view')) {
            $ids = DB::table('work_contributors')->where('tenant_id', $tenant->id)->where('work_id', $this->route('work'))->pluck('tenant_party_id')->all();
            $rules['contributors.*.tenant_party_id'] = ['required', 'uuid', Rule::in($ids)];
        }

        return $rules;
    }
}
