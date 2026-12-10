<?php

namespace App\Modules\IdentityAccess;

final class CapabilityCatalog
{
    public const OWNER = ['tenant.view', 'tenant.settings.update', 'tenant.members.view', 'tenant.members.revoke', 'tenant.roles.manage', 'tenant.members.assign_roles', 'tenant.ownership.transfer', 'tenant.members.invite', 'parties.view', 'parties.view_private', 'parties.create', 'parties.update', 'documents.view', 'documents.upload', 'documents.download', 'documents.share', 'catalog.work.view', 'catalog.work.create', 'catalog.work.update', 'catalog.work.share', 'catalog.recording.view', 'catalog.recording.create', 'catalog.recording.update', 'catalog.recording.share', 'catalog.artist_profile.view', 'catalog.artist_profile.create', 'catalog.artist_profile.update', 'catalog.artist_profile.share', 'catalog.release.view', 'catalog.release.create', 'catalog.release.update', 'catalog.release.share', 'parties.relationship.view', 'parties.relationship.create', 'parties.relationship.update', 'parties.affiliation.view', 'parties.affiliation.create', 'parties.affiliation.update', 'rights.composition.view', 'rights.composition.create', 'rights.composition.update', 'rights.composition.confirm', 'rights.composition.activate', 'rights.master.view', 'rights.master.create', 'rights.master.update', 'rights.master.confirm', 'rights.master.activate', 'rights.composition_administration.view', 'rights.composition_administration.create', 'rights.composition_administration.update', 'rights.composition_administration.confirm', 'rights.composition_administration.activate'];

    public const DELEGABLE = ['tenant.view', 'tenant.settings.update', 'tenant.members.view', 'tenant.members.revoke', 'tenant.roles.manage', 'tenant.members.assign_roles', 'tenant.members.invite', 'parties.view', 'parties.view_private', 'parties.create', 'parties.update', 'documents.view', 'documents.upload', 'documents.download', 'documents.share', 'catalog.work.view', 'catalog.work.create', 'catalog.work.update', 'catalog.work.share', 'catalog.recording.view', 'catalog.recording.create', 'catalog.recording.update', 'catalog.recording.share', 'catalog.artist_profile.view', 'catalog.artist_profile.create', 'catalog.artist_profile.update', 'catalog.artist_profile.share', 'catalog.release.view', 'catalog.release.create', 'catalog.release.update', 'catalog.release.share', 'parties.relationship.view', 'parties.relationship.create', 'parties.relationship.update', 'parties.affiliation.view', 'parties.affiliation.create', 'parties.affiliation.update', 'rights.composition.view', 'rights.composition.create', 'rights.composition.update', 'rights.composition.confirm', 'rights.composition.activate', 'rights.master.view', 'rights.master.create', 'rights.master.update', 'rights.master.confirm', 'rights.master.activate', 'rights.composition_administration.view', 'rights.composition_administration.create', 'rights.composition_administration.update', 'rights.composition_administration.confirm', 'rights.composition_administration.activate'];

    public const LABELS = [
        'rights.composition_administration.confirm' => 'Revisar y confirmar administración de composiciones', 'rights.composition_administration.activate' => 'Activar administración de composiciones',
        'rights.composition_administration.view' => 'Consultar borradores de administración', 'rights.composition_administration.create' => 'Crear borradores de administración', 'rights.composition_administration.update' => 'Editar borradores de administración',
        'rights.master.confirm' => 'Revisar y confirmar titularidad de masters', 'rights.master.activate' => 'Activar titularidad de masters',
        'rights.master.view' => 'Consultar titularidad de masters', 'rights.master.create' => 'Crear borradores de titularidad de masters', 'rights.master.update' => 'Editar borradores de titularidad de masters',
        'rights.composition.confirm' => 'Revisar y confirmar titularidad de composiciones', 'rights.composition.activate' => 'Activar titularidad de composiciones',
        'rights.composition.view' => 'Consultar titularidad de composiciones', 'rights.composition.create' => 'Crear borradores de titularidad', 'rights.composition.update' => 'Editar borradores de titularidad',
        'parties.relationship.view' => 'Consultar relaciones privadas', 'parties.relationship.create' => 'Crear relaciones privadas', 'parties.relationship.update' => 'Editar relaciones privadas',
        'parties.affiliation.view' => 'Consultar afiliaciones privadas', 'parties.affiliation.create' => 'Crear afiliaciones privadas', 'parties.affiliation.update' => 'Editar afiliaciones privadas',
        'catalog.release.view' => 'Consultar lanzamientos',
        'catalog.release.create' => 'Crear lanzamientos',
        'catalog.release.update' => 'Editar lanzamientos',
        'catalog.release.share' => 'Compartir lanzamientos',
        'catalog.recording.view' => 'Consultar grabaciones',
        'catalog.recording.create' => 'Crear grabaciones',
        'catalog.recording.update' => 'Editar grabaciones',
        'catalog.recording.share' => 'Compartir grabaciones',
        'catalog.artist_profile.view' => 'Consultar perfiles artísticos',
        'catalog.artist_profile.create' => 'Crear perfiles artísticos',
        'catalog.artist_profile.update' => 'Editar perfiles artísticos',
        'catalog.artist_profile.share' => 'Compartir perfiles artísticos',

        'catalog.work.view' => 'Consultar obras de composición', 'catalog.work.create' => 'Crear obras de composición',
        'catalog.work.update' => 'Editar obras y créditos autorizados', 'catalog.work.share' => 'Compartir acceso a una obra concreta',
        'documents.share' => 'Compartir versiones concretas de documentos',
        'documents.view' => 'Consultar documentos y versiones', 'documents.upload' => 'Cargar versiones y solicitar análisis', 'documents.download' => 'Descargar versiones autorizadas',
        'parties.view' => 'Consultar fichas de contrapartes', 'parties.view_private' => 'Consultar datos privados e historial de contrapartes',
        'parties.create' => 'Crear fichas de contrapartes', 'parties.update' => 'Editar fichas de contrapartes',
        'tenant.members.invite' => 'Invitar al equipo',
        'tenant.view' => 'Consultar el espacio', 'tenant.settings.update' => 'Editar ajustes',
        'tenant.members.view' => 'Consultar membresías', 'tenant.members.revoke' => 'Gestionar estados de membresía',
        'tenant.roles.manage' => 'Administrar roles', 'tenant.members.assign_roles' => 'Asignar roles',
        'tenant.ownership.transfer' => 'Transferir el gobierno del espacio',
    ];
}
