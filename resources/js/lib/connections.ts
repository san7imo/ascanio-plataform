import * as affiliations from '@/routes/party-affiliations';
import * as relationships from '@/routes/party-relationships';
import type { ConnectionKind, ConnectionRecord } from '@/types/connection';
export const connectionUi = (kind: ConnectionKind) =>
    kind === 'relationship'
        ? { label: 'Relaciones', singular: 'relación', routes: relationships }
        : {
              label: 'Afiliaciones',
              singular: 'afiliación',
              routes: affiliations,
          };
export const connectionTitle = (r: Partial<ConnectionRecord>) =>
    `${r.representative_name || r.party_name || ''} → ${r.represented_name || r.organization_name || ''}`;
export const relationshipLabels: Record<string, string> = {
    management: 'Management',
    representation: 'Representación',
    agency: 'Agencia',
    other: 'Otra relación',
};
export const affiliationLabels: Record<string, string> = {
    collecting_society: 'Sociedad de gestión',
    publisher: 'Publisher',
    professional_association: 'Asociación profesional',
    other: 'Otra afiliación',
};
export const scopeLabels: Record<string, string> = {
    party: 'Contraparte representada',
    work: 'Obra',
    recording: 'Grabación',
    artist_profile: 'Perfil artístico',
    release: 'Lanzamiento',
};
