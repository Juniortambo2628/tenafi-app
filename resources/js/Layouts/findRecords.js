import { Building2, CalendarDays, Clipboard, FileText, Globe, Home, User, Users, Wifi } from 'lucide-react';

const KINDS = {
    guest: { group: 'Guests', icon: Users },
    property: { group: 'Properties', icon: Home },
    access_point: { group: 'Access points', icon: Wifi },
    event: { group: 'Events', icon: CalendarDays },
    host: { group: 'Hosts', icon: Building2 },
    user: { group: 'Users', icon: User },
    registration: { group: 'Sign-ups', icon: Clipboard },
    policy: { group: 'Policies', icon: FileText },
    landing_section: { group: 'Public pages', icon: Globe },
};

// The search before this one kept the last guests opened (names and emails) on
// the device for good. The kit's keeps them until the tab closes.
if (typeof window !== 'undefined') {
    try { window.localStorage.removeItem('tena_recent_searches'); } catch { /* storage switched off */ }
}

/** The header search's records, from the account's own search route; `t` is its words (guests, patients…). */
export const findRecords = (routeName, t) => async (query, { signal } = {}) => {
    const res = await fetch(`${route(routeName)}?q=${encodeURIComponent(query)}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        signal,
    });
    if (!res.ok) throw new Error(`Search failed (${res.status})`);
    const { results } = await res.json();
    return results.map((r) => {
        const { group, icon } = KINDS[r.type] ?? { group: 'Other', icon: FileText };
        return { to: r.url, title: r.title, text: r.subtitle, group: t(group), icon };
    });
};
