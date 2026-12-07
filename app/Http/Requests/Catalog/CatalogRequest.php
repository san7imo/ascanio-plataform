<?php

namespace App\Http\Requests\Catalog;

use App\Modules\Catalog\Data\CatalogInput;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\Catalog\Queries\CatalogQueries;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CatalogRequest extends FormRequest
{
    public function catalogKind(): CatalogKind
    {
        // Route defaults are server constants, never a request body/header type.
        return CatalogKind::from($this->route('catalog_kind'));
    }

    public function record()
    {
        return $this->isMethod('post') ? null : app(CatalogQueries::class)->find($this->user(), $this->route('workspace'), $this->catalogKind(), $this->route('resource'));
    }

    public function authorize(): bool
    {
        $record = $this->record();

        return Gate::allows($record ? 'update' : 'create', $record ? [$record, $this->route('workspace')] : [$this->catalogKind()->model(), $this->route('workspace')]);
    }

    public function rules(): array
    {
        return CatalogInput::rules($this->user(), $this->route('workspace'), $this->catalogKind(), $this->record());
    }
}
