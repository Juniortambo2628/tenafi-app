/**
 * How dates read across TenaFi, whatever language the browser is set to:
 * "5 Jan 2027" and "5 Jan 2027, 14:05". Never 1/5/2027, which is May in Kenya
 * and January in America.
 */
const DAY = { day: 'numeric', month: 'short', year: 'numeric' };
const TIME = { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' };

/** "5 Jan 2027", or `none` where there's no date. */
export const formatDay = (value, none = '—') => (value ? new Date(value).toLocaleDateString('en-GB', DAY) : none);

/** "14:05" */
export const formatTime = (value, none = '—') => (value ? new Date(value).toLocaleTimeString('en-GB', TIME) : none);

/** "5 Jan 2027, 14:05" */
export const formatDayTime = (value, none = '—') => (value ? `${formatDay(value)}, ${formatTime(value)}` : none);
