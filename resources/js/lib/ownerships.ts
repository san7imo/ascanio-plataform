const regions = new Intl.DisplayNames(['es'], { type: 'region' });
export const territoryName = (code: string) => regions.of(code) || code;
export const percentageLabel = (value: string | null) =>
    value === null ? 'Sin declarar' : `${value.replace(/\.?0+$/, '') || '0'}%`;
export const allocationLabels = {
    exact: 'Total declarado: 100%',
    below: 'Total inferior a 100%',
    over: 'Total superior a 100%',
    incomplete: 'Participaciones incompletas',
};

export const ownershipStates: Record<string, string> = {
    draft: 'Borrador',
    confirmed: 'Confirmada internamente',
    active: 'Activada para la vigencia declarada',
};
export const conditionLabels: Record<string, string> = {
    signature: 'Firma exigida por la fuente',
    representation: 'Facultad de representación',
    other: 'Otras condiciones de la fuente',
};
export const decisionLabels: Record<string, string> = {
    pending: 'Pendiente',
    satisfied: 'Satisfecha según revisión documental',
    not_applicable: 'No aplicable, con justificación',
};
