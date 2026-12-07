<?php

namespace App\Modules\Catalog\Data;

use App\Modules\Catalog\Models\ArtistProfile;
use App\Modules\Catalog\Models\Recording;
use App\Modules\Catalog\Models\Release;

enum CatalogKind: string
{
    case Recording = 'recording';
    case ArtistProfile = 'artist_profile';
    case Release = 'release';

    public function table(): string
    {
        return match ($this) {
            self::Recording => 'recordings', self::ArtistProfile => 'artist_profiles', self::Release => 'releases'
        };
    }

    public function model(): string
    {
        return match ($this) {
            self::Recording => Recording::class, self::ArtistProfile => ArtistProfile::class, self::Release => Release::class
        };
    }

    public function titleColumn(): string
    {
        return $this === self::ArtistProfile ? 'name' : 'title';
    }

    public function disclosure(): string
    {
        return $this === self::Release ? 'tracks' : 'credits';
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
        return match ($this) {
            self::Recording => 'Grabaciones', self::ArtistProfile => 'Perfiles artísticos', self::Release => 'Lanzamientos'
        };
    }

    public function route(): string
    {
        return match ($this) {
            self::Recording => 'recordings', self::ArtistProfile => 'artists', self::Release => 'releases'
        };
    }
}
