<?php

namespace App\Providers;

use App\Modules\Catalog\Models\ArtistProfile;
use App\Modules\Catalog\Models\Recording;
use App\Modules\Catalog\Models\Release;
use App\Modules\Catalog\Models\Work;
use App\Modules\Catalog\Policies\ArtistProfilePolicy;
use App\Modules\Catalog\Policies\RecordingPolicy;
use App\Modules\Catalog\Policies\ReleasePolicy;
use App\Modules\Catalog\Policies\WorkPolicy;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Policies\DocumentPolicy;
use App\Modules\Documents\Storage\CapacityProbe;
use App\Modules\Documents\Storage\MalwareScanner;
use App\Modules\Documents\Storage\UnavailableCapacityProbe;
use App\Modules\Documents\Storage\UnavailableMalwareScanner;
use App\Modules\IdentityAccess\Models\ResourceGrant;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Policies\ResourceGrantPolicy;
use App\Modules\IdentityAccess\Policies\TenantPolicy;
use App\Modules\IdentityAccess\TenantContext;
use App\Modules\Parties\Models\PartyAffiliation;
use App\Modules\Parties\Models\PartyRelationship;
use App\Modules\Parties\Models\TenantParty;
use App\Modules\Parties\Policies\PartyConnectionPolicy;
use App\Modules\Parties\Policies\TenantPartyPolicy;
use App\Modules\Rights\Models\CompositionAdministration;
use App\Modules\Rights\Models\CompositionOwnership;
use App\Modules\Rights\Models\MasterOwnership;
use App\Modules\Rights\Policies\CompositionAdministrationPolicy;
use App\Modules\Rights\Policies\CompositionOwnershipPolicy;
use App\Modules\Rights\Policies\MasterOwnershipPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->bind(CapacityProbe::class, UnavailableCapacityProbe::class);
        $this->app->bind(MalwareScanner::class, UnavailableMalwareScanner::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        // Resolve on every event: daemon workers replace scoped bindings between
        // jobs. Capturing one context instance at boot would retain stale state.
        $clearContext = static fn () => app(TenantContext::class)->clear();
        Queue::before($clearContext);
        Queue::after($clearContext);
        Queue::exceptionOccurred($clearContext);
        Queue::failing($clearContext);
        Queue::looping($clearContext);
        Gate::policy(Recording::class, RecordingPolicy::class);
        Gate::policy(Release::class, ReleasePolicy::class);
        Gate::policy(ArtistProfile::class, ArtistProfilePolicy::class);
        Gate::policy(Work::class, WorkPolicy::class);
        Gate::policy(Tenant::class, TenantPolicy::class);
        Gate::policy(ResourceGrant::class, ResourceGrantPolicy::class);
        Gate::policy(Document::class, DocumentPolicy::class);
        Gate::policy(TenantParty::class, TenantPartyPolicy::class);
        Gate::policy(CompositionOwnership::class, CompositionOwnershipPolicy::class);
        Gate::policy(MasterOwnership::class, MasterOwnershipPolicy::class);
        Gate::policy(CompositionAdministration::class, CompositionAdministrationPolicy::class);
        Gate::policy(PartyRelationship::class, PartyConnectionPolicy::class);
        Gate::policy(PartyAffiliation::class, PartyConnectionPolicy::class);
        RateLimiter::for('workspace-governance', fn (Request $request) => Limit::perMinute(10)->by('governance:'.$request->user()->id));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
