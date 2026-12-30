/** What a total stood at after each step, worked back from today's: the line under a figure. */
export function runningTotals(total, steps) {
    return steps.map((_, i) => total - steps.slice(i + 1).reduce((sum, n) => sum + n, 0));
}

/**
 * A chart from rows like { name: 'Jul', guests: 12 }, or nothing while every
 * row is 0: a flat line says less than no chart. With `total` it draws what
 * the total stood at after each row; otherwise each row by itself.
 */
export function series(rows = [], key, { total, ...chart } = {}) {
    const steps = rows.map((row) => Number(row[key]) || 0);
    if (!steps.some(Boolean)) return undefined;
    return { ...chart, values: total === undefined ? steps : runningTotals(total, steps), labels: rows.map((row) => row.name) };
}

const short = new Intl.NumberFormat('en', { notation: 'compact', maximumSignificantDigits: 3 });

/** Money on a card: whole shillings while they fit on one line, then "KES 154K". */
export const kes = (value) => `KES ${value < 100000 ? Math.round(value).toLocaleString('en') : short.format(value)}`;
