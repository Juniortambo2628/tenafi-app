import * as kit from '@okjt/ui/helpers';

/** How dates read across TenaFi (the kit's), with a dash, or `none`, where there's no date. */

/** "5 Jan 2027" */
export const formatDay = (value, none = '—') => kit.formatDay(value, { none });

/** "14:05" */
export const formatTime = (value, none = '—') => kit.formatTime(value, { none });

/** "5 Jan 2027, 14:05" */
export const formatDayTime = (value, none = '—') => kit.formatDayTime(value, { none });
