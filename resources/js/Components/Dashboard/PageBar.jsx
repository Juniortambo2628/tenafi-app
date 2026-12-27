import { createContext, useContext, useEffect, useId, useLayoutEffect, useRef } from 'react';

/**
 * How a page's pieces reach its frame (PageShell): its tabs become the side
 * panel, its table and its form put their controls on the floating bar. So a
 * page writes <ViewSwitcher>, <DataTable> and <FormActions> where they belong
 * in its own code, and they show where Mkreativity's arrangement has them.
 */
export const PageBarContext = createContext(null);

/** Inside a dialog: its form keeps its own buttons, its table its own search. */
export const InDialogContext = createContext(false);

export const usePageBar = () => {
    const bar = useContext(PageBarContext);
    const inDialog = useContext(InDialogContext);
    return inDialog ? null : bar;
};

/** Whether the page shows one form with a save row (then the bar saves it), or several (each keeps its own). */
export const useOneForm = () => (useContext(PageBarContext)?.forms ?? 0) < 2;

/** Words of a React node, for a button's label on the bar. */
export const textOf = (node) => {
    if (node === null || node === undefined || typeof node === 'boolean') return '';
    if (Array.isArray(node)) return node.map(textOf).join('');
    if (typeof node === 'object') return textOf(node.props?.children);
    return String(node);
};

/**
 * Give the frame something to show ('panel', 'form', 'table' or 'bulk') while mounted.
 * `signature` says when it has really changed; functions inside go through
 * `latest`, so they are always the newest without telling the frame.
 */
export function useOnPageBar(slot, value, signature) {
    const bar = usePageBar();
    const id = useId();
    const latest = useRef(value);
    latest.current = value;
    const set = bar?.set;
    const on = !!set && value !== null;

    useLayoutEffect(() => {
        if (!on) return undefined;
        set(slot, id, latest);
        return undefined;
    }, [set, on, slot, id, signature]);
    useEffect(() => (on ? () => set(slot, id, null) : undefined), [set, on, slot, id]);

    return on;
}
