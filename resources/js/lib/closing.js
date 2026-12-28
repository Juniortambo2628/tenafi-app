// What closing an account does, in words. `closing` is App\Services\Accounts\AccountCloser::summary().
const count = (n, one, many) => (n ? `${n.toLocaleString()} ${n === 1 ? one : many}` : null);

export function whatGoes({ goes }) {
    const parts = [
        count(goes.places, 'place', 'places'),
        count(goes.guests, 'guest', 'guests'),
        count(goes.campaigns, 'campaign', 'campaigns'),
        count(goes.team, 'team member’s sign-in', 'team members’ sign-ins'),
    ].filter(Boolean);
    if (!parts.length) return null;

    return parts.length === 1 ? parts[0] : `${parts.slice(0, -1).join(', ')} and ${parts.at(-1)}`;
}

/** The answer to a deletion from a list: closed, or why not. */
export const refusal = (page) => page.props.flash?.error;
