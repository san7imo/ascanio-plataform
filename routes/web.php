<?php

use App\Http\Controllers\Catalog\CatalogController;
use App\Http\Controllers\Catalog\CatalogSharingController;
use App\Http\Controllers\Catalog\SharedCatalogController;
use App\Http\Controllers\Catalog\SharedWorkController;
use App\Http\Controllers\Catalog\WorkController;
use App\Http\Controllers\Catalog\WorkSharingController;
use App\Http\Controllers\Documents\DocumentController;
use App\Http\Controllers\Documents\DocumentSharingController;
use App\Http\Controllers\Documents\SharedDocumentController;
use App\Http\Controllers\Parties\PartyConnectionController;
use App\Http\Controllers\Parties\TenantPartyController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\ResourceInvitationClaimController;
use App\Http\Controllers\Rights\CompositionAdministrationController;
use App\Http\Controllers\Rights\CompositionOwnershipController;
use App\Http\Controllers\Rights\MasterOwnershipController;
use App\Http\Controllers\TeamInvitationClaimController;
use App\Http\Controllers\Workspaces\GovernanceController;
use App\Http\Controllers\Workspaces\TeamInvitationController;
use App\Http\Controllers\Workspaces\WorkspaceController;
use App\Http\Middleware\ResolveWorkspace;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicSiteController::class, 'home'])->name('home');

Route::name('public.')->group(function () {
    foreach ([
        'distribucion-digital' => 'distribution',
        'publishing' => 'publishing',
        'identidad-visual' => 'visual-identity',
        'desarrollo-web' => 'web',
        'medios-de-comunicacion' => 'media',
        'social-media' => 'social',
    ] as $path => $service) {
        Route::get($path, [PublicSiteController::class, 'service'])->defaults('service', $service)->name($service);
    }

    Route::get('tus-primeros-pasos', [PublicSiteController::class, 'guide'])->name('guide');
    Route::get('contacto', [PublicSiteController::class, 'contact'])->name('contact');
    Route::get('shop', [PublicSiteController::class, 'shop'])->name('shop');

    foreach ([
        'distribucion-vevo' => 'vevo',
        'sincronizacion' => 'sync',
        'smart-url' => 'smart',
    ] as $path => $product) {
        Route::get('product/'.$path, [PublicSiteController::class, 'product'])->defaults('product', $product)->name('products.'.$product);
    }

    foreach ([
        'privacy-policy' => 'privacy',
        'aviso-legal' => 'notice',
        'politica-de-cookies' => 'cookies',
    ] as $path => $legal) {
        Route::get($path, [PublicSiteController::class, 'legal'])->defaults('legal', $legal)->name('legal.'.$legal);
    }
});

Route::get('team-invitations/review', [TeamInvitationClaimController::class, 'review'])->middleware(['auth', 'verified'])->name('team-invitations.review');
Route::post('team-invitations/accept', [TeamInvitationClaimController::class, 'accept'])->middleware(['auth', 'verified', 'throttle:10,1'])->name('team-invitations.accept');
Route::get('team-invitations/{invitation}', [TeamInvitationClaimController::class, 'landing'])->whereUuid('invitation')->name('team-invitations.landing');
Route::post('team-invitations/{invitation}/claim', [TeamInvitationClaimController::class, 'claim'])->whereUuid('invitation')->middleware('throttle:10,1')->name('team-invitations.claim');

Route::get('resource-invitations/{invitation}', [ResourceInvitationClaimController::class, 'landing'])->whereUuid('invitation')->middleware('cache.headers:private;no_store')->name('resource-invitations.landing');
Route::post('resource-invitations/{invitation}/claim', [ResourceInvitationClaimController::class, 'claim'])->whereUuid('invitation')->middleware(['throttle:10,1', 'cache.headers:private;no_store'])->name('resource-invitations.claim');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::middleware('cache.headers:private;no_store')->group(function () {
        Route::get('resource-invitations/review/current', [ResourceInvitationClaimController::class, 'review'])->name('resource-invitations.review');
        Route::post('resource-invitations/accept/current', [ResourceInvitationClaimController::class, 'accept'])->middleware('throttle:10,1')->name('resource-invitations.accept');
        foreach (['recordings' => 'recording', 'artists' => 'artist_profile', 'releases' => 'release'] as $prefix => $kind) {
            Route::get('shared-'.$prefix, [SharedCatalogController::class, 'index'])->defaults('catalog_kind', $kind)->name('shared-'.$prefix.'.index');
            Route::get('shared-'.$prefix.'/{grant}', [SharedCatalogController::class, 'show'])->whereUuid('grant')->defaults('catalog_kind', $kind)->name('shared-'.$prefix.'.show');
        }
        Route::get('shared-works', [SharedWorkController::class, 'index'])->name('shared-works.index');
        Route::get('shared-works/{grant}', [SharedWorkController::class, 'show'])->whereUuid('grant')->name('shared-works.show');
        Route::get('shared-documents', [SharedDocumentController::class, 'index'])->name('shared-documents.index');
        Route::get('shared-documents/{grant}', [SharedDocumentController::class, 'show'])->whereUuid('grant')->name('shared-documents.show');
        Route::get('shared-documents/{grant}/download', [SharedDocumentController::class, 'download'])->whereUuid('grant')->middleware('throttle:30,1')->name('shared-documents.download');
    });
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    Route::get('workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
    Route::get('workspaces/create', [WorkspaceController::class, 'create'])->name('workspaces.create');
    Route::post('workspaces', [WorkspaceController::class, 'store'])->middleware('throttle:10,1')->name('workspaces.store');

    Route::prefix('workspaces/{workspace}')->whereUuid('workspace')->middleware(ResolveWorkspace::class)->group(function () {
        Route::middleware('cache.headers:private;no_store')->group(function () {
            Route::post('composition-ownerships/{ownership}/review', [CompositionOwnershipController::class, 'review'])->whereUuid('ownership')->middleware('throttle:10,1')->name('composition-ownerships.review');
            Route::post('composition-ownerships/{ownership}/activate', [CompositionOwnershipController::class, 'activate'])->whereUuid('ownership')->middleware('throttle:10,1')->name('composition-ownerships.activate');
            Route::post('composition-ownerships/{ownership}/correct', [CompositionOwnershipController::class, 'correct'])->whereUuid('ownership')->middleware('throttle:10,1')->name('composition-ownerships.correct');
            Route::post('master-ownerships/{ownership}/review', [MasterOwnershipController::class, 'review'])->whereUuid('ownership')->middleware('throttle:10,1')->name('master-ownerships.review');
            Route::post('master-ownerships/{ownership}/activate', [MasterOwnershipController::class, 'activate'])->whereUuid('ownership')->middleware('throttle:10,1')->name('master-ownerships.activate');
            Route::post('master-ownerships/{ownership}/correct', [MasterOwnershipController::class, 'correct'])->whereUuid('ownership')->middleware('throttle:10,1')->name('master-ownerships.correct');
            Route::get('composition-ownerships', [CompositionOwnershipController::class, 'index'])->name('composition-ownerships.index');
            Route::get('composition-ownerships/create', [CompositionOwnershipController::class, 'create'])->name('composition-ownerships.create');
            Route::post('composition-ownerships', [CompositionOwnershipController::class, 'store'])->middleware('throttle:30,1')->name('composition-ownerships.store');
            Route::get('composition-ownerships/{ownership}', [CompositionOwnershipController::class, 'show'])->whereUuid('ownership')->name('composition-ownerships.show');
            Route::get('composition-ownerships/{ownership}/edit', [CompositionOwnershipController::class, 'edit'])->whereUuid('ownership')->name('composition-ownerships.edit');
            Route::patch('composition-ownerships/{ownership}', [CompositionOwnershipController::class, 'update'])->whereUuid('ownership')->middleware('throttle:30,1')->name('composition-ownerships.update');
            Route::get('master-ownerships', [MasterOwnershipController::class, 'index'])->name('master-ownerships.index');
            Route::get('master-ownerships/create', [MasterOwnershipController::class, 'create'])->name('master-ownerships.create');
            Route::post('master-ownerships', [MasterOwnershipController::class, 'store'])->middleware('throttle:30,1')->name('master-ownerships.store');
            Route::get('master-ownerships/{ownership}', [MasterOwnershipController::class, 'show'])->whereUuid('ownership')->name('master-ownerships.show');
            Route::get('master-ownerships/{ownership}/edit', [MasterOwnershipController::class, 'edit'])->whereUuid('ownership')->name('master-ownerships.edit');
            Route::patch('master-ownerships/{ownership}', [MasterOwnershipController::class, 'update'])->whereUuid('ownership')->middleware('throttle:30,1')->name('master-ownerships.update');
            Route::get('composition-administrations', [CompositionAdministrationController::class, 'index'])->name('composition-administrations.index');
            Route::get('composition-administrations/create', [CompositionAdministrationController::class, 'create'])->name('composition-administrations.create');
            Route::post('composition-administrations', [CompositionAdministrationController::class, 'store'])->middleware('throttle:30,1')->name('composition-administrations.store');
            Route::post('composition-administrations/{administration}/review', [CompositionAdministrationController::class, 'review'])->whereUuid('administration')->middleware('throttle:10,1')->name('composition-administrations.review');
            Route::post('composition-administrations/{administration}/activate', [CompositionAdministrationController::class, 'activate'])->whereUuid('administration')->middleware('throttle:10,1')->name('composition-administrations.activate');
            Route::post('composition-administrations/{administration}/correct', [CompositionAdministrationController::class, 'correct'])->whereUuid('administration')->middleware('throttle:30,1')->name('composition-administrations.correct');
            Route::get('composition-administrations/{administration}', [CompositionAdministrationController::class, 'show'])->whereUuid('administration')->name('composition-administrations.show');
            Route::get('composition-administrations/{administration}/edit', [CompositionAdministrationController::class, 'edit'])->whereUuid('administration')->name('composition-administrations.edit');
            Route::patch('composition-administrations/{administration}', [CompositionAdministrationController::class, 'update'])->whereUuid('administration')->middleware('throttle:30,1')->name('composition-administrations.update');

            foreach (['party-relationships' => 'relationship', 'party-affiliations' => 'affiliation'] as $prefix => $kind) {
                Route::get($prefix, [PartyConnectionController::class, 'index'])->defaults('connection_kind', $kind)->name($prefix.'.index');
                Route::get($prefix.'/create', [PartyConnectionController::class, 'create'])->defaults('connection_kind', $kind)->name($prefix.'.create');
                Route::post($prefix, [PartyConnectionController::class, 'store'])->defaults('connection_kind', $kind)->middleware('throttle:30,1')->name($prefix.'.store');
                Route::get($prefix.'/{connection}', [PartyConnectionController::class, 'show'])->whereUuid('connection')->defaults('connection_kind', $kind)->name($prefix.'.show');
                Route::get($prefix.'/{connection}/edit', [PartyConnectionController::class, 'edit'])->whereUuid('connection')->defaults('connection_kind', $kind)->name($prefix.'.edit');
                Route::patch($prefix.'/{connection}', [PartyConnectionController::class, 'update'])->whereUuid('connection')->defaults('connection_kind', $kind)->middleware('throttle:30,1')->name($prefix.'.update');
            }

            foreach (['recordings' => 'recording', 'artists' => 'artist_profile', 'releases' => 'release'] as $prefix => $kind) {
                $controller = CatalogController::class;
                $sharing = CatalogSharingController::class;
                Route::get($prefix, [$controller, 'index'])->defaults('catalog_kind', $kind)->name($prefix.'.index');
                Route::get($prefix.'/create', [$controller, 'create'])->defaults('catalog_kind', $kind)->name($prefix.'.create');
                Route::post($prefix, [$controller, 'store'])->defaults('catalog_kind', $kind)->middleware('throttle:30,1')->name($prefix.'.store');
                Route::get($prefix.'/{resource}', [$controller, 'show'])->whereUuid('resource')->defaults('catalog_kind', $kind)->name($prefix.'.show');
                Route::get($prefix.'/{resource}/edit', [$controller, 'edit'])->whereUuid('resource')->defaults('catalog_kind', $kind)->name($prefix.'.edit');
                Route::patch($prefix.'/{resource}', [$controller, 'update'])->whereUuid('resource')->defaults('catalog_kind', $kind)->middleware('throttle:30,1')->name($prefix.'.update');
                Route::get($prefix.'/{resource}/sharing', [$sharing, 'index'])->whereUuid('resource')->defaults('catalog_kind', $kind)->name($prefix.'.sharing.index');
                Route::post($prefix.'/{resource}/invitations', [$sharing, 'store'])->whereUuid('resource')->defaults('catalog_kind', $kind)->middleware('throttle:workspace-governance')->name($prefix.'.sharing.store');
                Route::delete($prefix.'/{resource}/invitations/{invitation}', [$sharing, 'revoke'])->whereUuid(['resource', 'invitation'])->defaults('catalog_kind', $kind)->middleware('throttle:workspace-governance')->name($prefix.'.sharing.revoke');
                Route::post($prefix.'/{resource}/invitations/{invitation}/resend', [$sharing, 'resend'])->whereUuid(['resource', 'invitation'])->defaults('catalog_kind', $kind)->middleware('throttle:workspace-governance')->name($prefix.'.sharing.resend');
            }
            Route::get('works', [WorkController::class, 'index'])->name('works.index');
            Route::get('works/create', [WorkController::class, 'create'])->name('works.create');
            Route::post('works', [WorkController::class, 'store'])->middleware('throttle:30,1')->name('works.store');
            Route::get('works/{work}', [WorkController::class, 'show'])->whereUuid('work')->name('works.show');
            Route::get('works/{work}/edit', [WorkController::class, 'edit'])->whereUuid('work')->name('works.edit');
            Route::patch('works/{work}', [WorkController::class, 'update'])->whereUuid('work')->middleware('throttle:30,1')->name('works.update');
            Route::get('works/{work}/sharing', [WorkSharingController::class, 'index'])->whereUuid('work')->name('works.sharing.index');
            Route::post('works/{work}/invitations', [WorkSharingController::class, 'store'])->whereUuid('work')->middleware('throttle:workspace-governance')->name('works.sharing.store');
            Route::delete('works/{work}/invitations/{invitation}', [WorkSharingController::class, 'revoke'])->whereUuid(['work', 'invitation'])->middleware('throttle:workspace-governance')->name('works.sharing.revoke');
            Route::post('works/{work}/invitations/{invitation}/resend', [WorkSharingController::class, 'resend'])->whereUuid(['work', 'invitation'])->middleware('throttle:workspace-governance')->name('works.sharing.resend');
        });
        Route::get('/', [WorkspaceController::class, 'show'])->name('workspaces.show');
        Route::post('select', [WorkspaceController::class, 'select'])->name('workspaces.select');
        Route::patch('/', [WorkspaceController::class, 'update'])->middleware('throttle:30,1')->name('workspaces.update');
        Route::middleware('cache.headers:private;no_store')->group(function () {
            Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
            Route::post('documents', [DocumentController::class, 'store'])->middleware('throttle:10,1')->name('documents.store');
            Route::get('documents/{document}/sharing', [DocumentSharingController::class, 'index'])->whereUuid('document')->name('documents.sharing.index');
            Route::post('documents/{document}/versions/{version}/invitations', [DocumentSharingController::class, 'store'])->whereUuid('document')->whereUuid('version')->middleware('throttle:workspace-governance')->name('documents.sharing.store');
            Route::delete('documents/{document}/sharing/{invitation}', [DocumentSharingController::class, 'revoke'])->whereUuid('document')->whereUuid('invitation')->middleware('throttle:workspace-governance')->name('documents.sharing.revoke');
            Route::post('documents/{document}/sharing/{invitation}/resend', [DocumentSharingController::class, 'resend'])->whereUuid('document')->whereUuid('invitation')->middleware('throttle:workspace-governance')->name('documents.sharing.resend');
            Route::get('documents/{document}', [DocumentController::class, 'show'])->whereUuid('document')->name('documents.show');
            Route::post('documents/{document}/versions', [DocumentController::class, 'upload'])->whereUuid('document')->middleware('throttle:10,1')->name('documents.versions.store');
            Route::get('documents/{document}/versions/{version}/download', [DocumentController::class, 'download'])->whereUuid('document')->whereUuid('version')->middleware('throttle:30,1')->name('documents.download');
            Route::post('documents/{document}/versions/{version}/retry', [DocumentController::class, 'retry'])->whereUuid('document')->whereUuid('version')->middleware('throttle:10,1')->name('documents.retry');
        });
        Route::get('parties', [TenantPartyController::class, 'index'])->name('parties.index');
        Route::get('parties/create', [TenantPartyController::class, 'create'])->name('parties.create');
        Route::post('parties', [TenantPartyController::class, 'store'])->middleware('throttle:30,1')->name('parties.store');
        Route::get('parties/{party}', [TenantPartyController::class, 'show'])->whereUuid('party')->name('parties.show');
        Route::get('parties/{party}/edit', [TenantPartyController::class, 'edit'])->whereUuid('party')->name('parties.edit');
        Route::patch('parties/{party}', [TenantPartyController::class, 'update'])->whereUuid('party')->middleware('throttle:30,1')->name('parties.update');
        Route::get('members', [WorkspaceController::class, 'members'])->name('workspaces.members');
        Route::get('roles', [GovernanceController::class, 'roles'])->name('workspaces.roles');
        Route::get('invitations', [TeamInvitationController::class, 'index'])->name('workspaces.invitations');
        Route::middleware('throttle:workspace-governance')->group(function () {
            Route::post('invitations', [TeamInvitationController::class, 'store'])->name('workspaces.invitations.store');
            Route::delete('invitations/{invitation}', [TeamInvitationController::class, 'revoke'])->whereUuid('invitation')->name('workspaces.invitations.revoke');
            Route::post('invitations/{invitation}/resend', [TeamInvitationController::class, 'resend'])->whereUuid('invitation')->name('workspaces.invitations.resend');
            Route::post('roles', [GovernanceController::class, 'storeRole'])->name('workspaces.roles.store');
            Route::patch('roles/{role}', [GovernanceController::class, 'updateRole'])->whereUuid('role')->name('workspaces.roles.update');
            Route::delete('roles/{role}', [GovernanceController::class, 'deleteRole'])->whereUuid('role')->name('workspaces.roles.destroy');
            Route::put('members/{membership}/roles', [GovernanceController::class, 'assignRoles'])->whereUuid('membership')->name('workspaces.members.roles');
            Route::patch('members/{membership}/status', [GovernanceController::class, 'changeStatus'])->whereUuid('membership')->name('workspaces.members.status');
            Route::delete('members/{membership}', [WorkspaceController::class, 'revoke'])->whereUuid('membership')->name('workspaces.members.revoke');
            Route::post('ownership/transfer', [GovernanceController::class, 'transfer'])->name('workspaces.ownership.transfer');
        });
    });
});

require __DIR__.'/settings.php';
