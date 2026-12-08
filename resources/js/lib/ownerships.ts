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
