<?php

namespace App\Modules\Catalog\Data;

use App\Modules\Catalog\Models\ArtistProfile;
use App\Modules\Catalog\Models\Recording;

enum CatalogKind: string
{
    case Recording = 'recording';
    case ArtistProfile = 'artist_profile';

    public function table(): string
    {
        return $this === self::Recording ? 'recordings' : 'artist_profiles';
    }

    public function model(): string
    {
        return $this === self::Recording ? Recording::class : ArtistProfile::class;
    }

    public function target(): string
    {
        return $this->value.'_id';
    }

    public function capability(string $action): string
    {
        return 'catalog.'.$this->value.'.'.$action;
    }

    public function purpose(): string
    {
        return $this->value.'_access';
    }

    public function label(): string
    {
        return $this === self::Recording ? 'Grabaciones' : 'Perfiles artísticos';
    }

    public function route(): string
    {
        return $this === self::Recording ? 'recordings' : 'artists';
    }
}
