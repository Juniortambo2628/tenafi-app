import { useEffect, useState } from 'react';

/**
 * Which part of a form in parts is open (its ViewSwitcher), and how many of a
 * part's fields the server turned down. parts = { id: [its field names] }. The
 * first part turned down opens, so nobody saves and sees nothing happen.
 */
export function useParts(parts, errors = {}) {
    const [part, setPart] = useState(Object.keys(parts)[0]);
    const wrong = (id) => Object.keys(errors).filter((key) => parts[id].includes(key.split('.')[0])).length;
    const first = Object.keys(parts).find((id) => wrong(id) > 0);
    const signature = Object.keys(errors).join();

    useEffect(() => { if (first) setPart(first); }, [signature]); // eslint-disable-line react-hooks/exhaustive-deps

    return { part, setPart, wrong };
}
