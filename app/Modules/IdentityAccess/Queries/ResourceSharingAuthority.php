<?php

namespace App\Modules\IdentityAccess\Queries;

use App\Modules\Catalog\Data\CatalogKind;
use Illuminate\Database\Eloquent\Builder;

final class ResourceSharingAuthority
{
    public function __construct(private DocumentSharingAuthority $documents, private WorkSharingAuthority $works, private CatalogSharingAuthority $catalog) {}

    public function constrain(Builder $query, string $table): Builder
    {
        // Explicit typed alternatives; this does not accept arbitrary resource IDs.
        $documentIds = $this->documents->constrain($query->getModel()->newQuery(), $table)->whereNotNull($table.'.document_version_id')->select($table.'.id');
        $workIds = $this->works->constrain($query->getModel()->newQuery(), $table)->select($table.'.id');

        return $query->where(function ($q) use ($table, $query, $documentIds, $workIds) {
            $q->whereIn($table.'.id', $documentIds)->orWhereIn($table.'.id', $workIds);
            foreach (CatalogKind::cases() as $kind) {
                $ids = $this->catalog->constrain($query->getModel()->newQuery(), $table, $kind)->select($table.'.id');
                $q->orWhereIn($table.'.id', $ids);
            }
        });
    }
}
