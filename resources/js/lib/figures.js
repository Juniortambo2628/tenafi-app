/** What a total stood at after each step, worked back from today's: the line under a figure. */
export function runningTotals(total, steps) {
    return steps.map((_, i) => total - steps.slice(i + 1).reduce((sum, n) => sum + n, 0));
}

/**
 * A chart from rows like { name: 'Jul', guests: 12 }. With `total` it draws
 * what the total stood at after each row; otherwise each row by itself. While
 * every row is 0 it is a row of bars on the ground: nothing yet, day by day.
 */
export function series(rows = [], key, { total, ...chart } = {}) {
    if (!rows.length) return undefined;
    const steps = rows.map((row) => Number(row[key]) || 0);
    const labels = rows.map((row) => row.name);
    if (!steps.some(Boolean) && !total) return { ...chart, kind: 'bars', values: steps, labels };
    return { ...chart, values: total === undefined ? steps : runningTotals(total, steps), labels };
}

const short = new Intl.NumberFormat('en', { notation: 'compact', maximumSignificantDigits: 3 });

/** Money on a card: whole shillings while they fit on one line, then "KES 154K". */
export const kes = (value) => `KES ${value < 100000 ? Math.round(value).toLocaleString('en') : short.format(value)}`;
