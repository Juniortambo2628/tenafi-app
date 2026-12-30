import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { AdminPageHero, AdminPageLayout, AdminSummaryCards } from '@okjt/dashboard';
import { labelCase } from '@okjt/ui';
import { PageBarContext } from '@/Components/Dashboard/PageBar';
import { useTerms } from '@/Components/Dashboard/Terms';
import '@/Components/Forms/FormPrimitives.css';
import './PageShell.css';

/** An icon given as an element (<Plus size={16} />), as the component the kit takes. */
const asIcon = (icon) => (React.isValidElement(icon) ? icon.type : icon);

/** The page's own buttons for the floating bar: the main one is filled. */
const toBar = (t) => (action, index) => ({
    id: action.id ?? `${action.label}-${index}`,
    label: labelCase(t(action.label)),
    icon: asIcon(action.icon),
    variant: action.variant === 'danger' ? 'danger' : ['primary', 'secondary'].includes(action.variant) ? 'secondary' : 'primary',
    disabled: action.disabled,
    onClick: action.onClick ?? (() => router.visit(action.href)),
});

/**
 * Every dashboard page (the frame around it, DashboardLayout, is set in
 * app.jsx), arranged as in Mkreativity (Kevin, 23 December 2026): a short top
 * with the page's figures beside its title, then one card that fits the screen
 * with the page's parts in the panel beside it, and everything someone can do
 * on the floating bar. Only the card's inside scrolls, never the page (a phone,
 * or a short window, scrolls the page).
 *
 * What the page's own pieces add (see PageBar):
 *   ViewSwitcher  its tabs are the side panel (a row of chips on a phone);
 *                 every page has one (tests/accessibility checks it)
 *   DataTable     it is the card, and its search, sorting and the picked row's
 *                 actions are on the bar
 *   anything else is put in the card: cards inside it (GlassCard, TitledCard,
 *                 ChartCard) lose their own edge and are its parts
 *   FormActions   a page's form saves from the bar
 *
 * @param {Array}   [actions]  [{ label, icon, onClick | href, variant }]
 * @param {Array}   [stats]    [{ label, value, trend? }]; with a `chart` on any of them they are cards above the
 *                             page's own, [{ …, hint, format, chart: { values, labels, kind }, contrast }],
 *                             where `contrast` marks the one to see first
 * @param {boolean} [bare]     the page brings its own card, fitted to the space (the two studios)
 * @param {node}    [aside]    what the page's data is chosen by (a day, a site), above it
 */
export default function PageShell({
    children,
    title,
    headTitle,
    subtitle,
    breadcrumbs = [],
    actions = [],
    stats = [],
    rootRoute = 'host.dashboard',
    hideHero = false,
    bare = false,
    aside = null,
}) {
    const t = useTerms();
    // { slot: { id of the piece: its latest value } }; the last one mounted shows.
    const [slots, setSlots] = useState({});
    const set = useCallback((slot, id, latest) => setSlots((now) => {
        const { [id]: _was, ...rest } = now[slot] ?? {};
        return { ...now, [slot]: latest ? { ...rest, [id]: latest } : rest };
    }), []);
    const forms = Object.keys(slots.form ?? {}).length;
    const bar = useMemo(() => ({ set, forms }), [set, forms]);

    const latest = (slot) => Object.values(slots[slot] ?? {}).at(-1);
    const panel = latest('panel')?.current;
    const form = forms === 1 ? latest('form').current : null;
    const table = latest('table')?.current;
    const bulk = latest('bulk')?.current;

    // The pieces' own functions are looked up when they're pressed, so they are never a render behind.
    const live = (slot, find) => (...args) => find(latest(slot).current)?.(...args);
    const actionsOf = (slot, list, from) => list.map((action) => ({
        ...action,
        icon: asIcon(action.icon),
        label: labelCase(t(action.label)),
        onClick: live(slot, (now) => from(now)?.find((a) => a.id === action.id)?.onClick),
    }));
    const selection = bulk
        ? { label: bulk.label, onClear: live('bulk', (now) => now.onClear), actions: actionsOf('bulk', bulk.actions, (now) => now.actions) }
        : table?.selection
            ? { label: table.selection.label, onClear: live('table', (now) => now.selection?.onClear), actions: actionsOf('table', table.selection.actions, (now) => now.selection?.actions) }
            : undefined;

    const own = actions.filter(Boolean).map(toBar(t));
    const figures = stats.some((stat) => stat.chart);
    const inCard = !bare && !table?.fill;

    return (
        <PageBarContext.Provider value={bar}>
            <Head title={t(headTitle ?? title)} />
            <AdminPageLayout
                compact
                fill
                hero={hideHero ? null : (
                    <AdminPageHero
                        title={labelCase(t(title))}
                        description={t(subtitle)}
                        breadcrumb={[
                            { label: 'Dashboard', path: new URL(route(rootRoute), 'http://x').pathname },
                            ...breadcrumbs.map((crumb) => ({ label: labelCase(t(crumb.label)), path: crumb.href && new URL(crumb.href, 'http://x').pathname })),
                        ]}
                    />
                )}
                summary={stats.length > 0 && !hideHero && !figures ? (
                    <AdminSummaryCards
                        variant="stats"
                        cards={stats.map(({ label, value, trend, format }) => ({
                            label: trend ? `${t(label)} (${trend > 0 ? '+' : ''}${trend}%)` : t(label),
                            value: format ? format(value) : value,
                        }))}
                    />
                ) : null}
                panel={panel ? {
                    id: 'views',
                    title: labelCase(t(panel.title)),
                    items: panel.items.map((item) => ({ ...item, label: labelCase(t(item.label)), icon: asIcon(item.icon), nameOnly: true })),
                    activeId: panel.activeId,
                    onChange: (id) => latest('panel').current.onChange(id),
                } : undefined}
                search={table?.search ? { ...table.search, onChange: (value) => latest('table').current.search.onChange(value) } : undefined}
                filters={table?.filters}
                selection={selection}
                // Back first, then the form's save, then the rest.
                actions={[
                    ...own.filter((action) => action.label === 'Back'),
                    ...(form ? actionsOf('form', form.actions, (now) => now.actions) : []),
                    ...own.filter((action) => action.label !== 'Back'),
                ]}
            >
                {figures && (
                    <div className="page-figures">
                        <AdminSummaryCards
                            variant="plain"
                            countUp
                            columns={stats.length}
                            cards={stats.map(({ label, hint, ...stat }) => ({ ...stat, label: t(label), hint: t(hint) }))}
                        />
                    </div>
                )}
                {aside && <div className="page-aside">{aside}</div>}
                <PageCard on={inCard} part={panel?.activeId} label={labelCase(t(panel?.items.find((item) => item.id === panel.activeId)?.label ?? title))}>
                    {children}
                </PageCard>
            </AdminPageLayout>
        </PageBarContext.Provider>
    );
}

/**
 * The page's one card, whose inside scrolls. `on` is false where the page has
 * its own (a table): the element stays, so nothing on the page starts again.
 */
function PageCard({ on, part, label, children }) {
    const card = useRef(null);
    const [scrolls, setScrolls] = useState(false);

    // Another part starts at its top.
    useEffect(() => { card.current.scrollTop = 0; }, [part]);
    // A tab stop only while there is something to scroll to.
    useEffect(() => {
        const el = card.current;
        if (!on || typeof ResizeObserver === 'undefined') { setScrolls(false); return undefined; }
        const check = () => setScrolls(el.scrollHeight > el.clientHeight + 1 && getComputedStyle(el).overflowY === 'auto');
        const observer = new ResizeObserver(check);
        [el, ...el.children].forEach((node) => observer.observe(node));
        check();
        return () => observer.disconnect();
    }, [on, part]);

    return (
        <div
            ref={card}
            className={on ? 'page-card okjt-panel bg-surface' : 'page-card--own'}
            {...(on ? { 'data-scroll-region': true } : {})}
            {...(scrolls ? { tabIndex: 0, role: 'group', 'aria-label': label } : {})}
        >
            {children}
        </div>
    );
}
