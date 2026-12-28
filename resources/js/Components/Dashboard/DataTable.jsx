import React, { useEffect, useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { AdminListPanel, AdminPagination, AdminRecordTable, useRowSelection } from '@okjt/dashboard';
import { labelCase } from '@okjt/ui';
import EmptyState from './EmptyState';
import { textOf, useOnPageBar } from './PageBar';
import { useTerms } from './Terms';
import './DataTable.css';

/** Two lines in a cell: what it is, and a smaller line under it. */
export function Stack({ title, sub = null }) {
    return (
        <>
            <span className="data-table__line">{title}</span>
            {sub && <span className="data-table__line data-table__line--sub">{sub}</span>}
        </>
    );
}

const PAGE_SIZE = 25;
const DATE = /^\d{4}-\d{2}-\d{2}/;

const read = (column, row) => {
    if (column.accessorFn) return column.accessorFn(row);
    return column.accessorKey?.split('.').reduce((value, key) => value?.[key], row);
};
const idOf = (column) => column.id ?? column.accessorKey;
const isStatus = (column) => ['status', 'is_active'].includes(idOf(column));
const labelOf = (column) => column.meta?.label ?? (textOf(column.header) || idOf(column));
const cellOf = (column, row) => (column.cell
    ? column.cell({ row: { original: row }, getValue: () => read(column, row) })
    : read(column, row));

/** A status column fits its longest badge: about half a rem a letter, and the badge's own edges. */
const statusWidth = (column, rows) => {
    const longest = Math.max(0, ...rows.map((row) => String(textOf(cellText(column, row)) ?? '').length));
    return `calc(${Math.min(10.5, Math.max(8.5, 4 + longest * 0.48))}rem - var(--cell-saved, 0rem))`;
};

/** How a column sorts: words from A, numbers from the highest, dates from the newest. */
const sortOf = (column, data) => {
    const sample = data.map((row) => read(column, row)).find((v) => v !== null && v !== undefined && v !== '');
    if (sample === undefined || typeof sample === 'object') return null;
    if (typeof sample === 'number' || (typeof sample === 'string' && sample.trim() !== '' && !Number.isNaN(Number(sample)))) return { by: 'highest first', compare: (a, b) => Number(b ?? 0) - Number(a ?? 0) };
    if (typeof sample === 'string' && DATE.test(sample)) return { by: 'newest first', compare: (a, b) => String(b ?? '').localeCompare(String(a ?? '')) };
    return { by: 'A to Z', compare: (a, b) => String(a ?? '').localeCompare(String(b ?? '')) };
};

/**
 * Every dashboard table: the kit's AdminRecordTable in its own card. Pick a row
 * and its actions are on the floating bar, with the table's search and sorting;
 * the arrows at a row's end open everything about it. It never scrolls
 * sideways: a narrow card keeps the first column and the status.
 *
 * columns: [{ id | accessorKey, header, accessorFn?, cell?({ row, getValue }), meta }]
 *   meta: label, width ('9rem'), align ('right'), phone (also on a narrow
 *         card), detailOnly (only in the row's details)
 *   The first column names the row: words or a <Stack>, never a link or a
 *   button (it's what you press to pick the row).
 * rowActions: [{ key, label, icon, variant: 'danger' | 'main', onClick(row) | href(row), hidden(row) }]
 *   label and icon may be functions of the row.
 */
export default function DataTable({
    data,
    columns,
    title = null,
    searchPlaceholder = 'Search...',
    searchValue = '',
    serverPagination = null,
    onSearch = null,
    enableSelection = false,
    // The ticked rows' ids, for something done to several at once (BulkActions).
    selectedIds = [],
    onSelectionChange = null,
    getRowId = (row) => row.id,
    emptyMessage = 'No results found',
    emptyIcon,
    emptyAction = null,
    rowActions = [],
    // Shown under the values in a row's details.
    detail = null,
    // Something of the page's own beside the title (a list to choose from).
    toolbar = null,
    // Whether the page fits the screen around this table; not where it is one part of a longer page.
    fill = true,
}) {
    const t = useTerms();
    const [query, setQuery] = useState(searchValue ?? '');
    const [sort, setSort] = useState('listed');
    const [page, setPage] = useState(1);
    const searchTimer = useRef(null);

    const changeQuery = (value) => {
        setQuery(value);
        setPage(1);
        if (!onSearch) return;
        clearTimeout(searchTimer.current);
        searchTimer.current = setTimeout(() => onSearch(value), 300);
    };
    useEffect(() => () => clearTimeout(searchTimer.current), []);

    const sorts = useMemo(() => columns
        .filter((c) => c.enableSorting !== false && !c.meta?.detailOnly)
        .map((c) => ({ id: idOf(c), column: c, label: t(labelOf(c)), ...sortOf(c, data) }))
        .filter((s) => s.compare), [columns, data]); // eslint-disable-line react-hooks/exhaustive-deps

    const found = useMemo(() => {
        const words = onSearch ? '' : query.trim().toLowerCase();
        const kept = words
            ? data.filter((row) => columns.some((c) => String(read(c, row) ?? '').toLowerCase().includes(words)
                || textOf(cellText(c, row)).toLowerCase().includes(words)))
            : data;
        const by = sorts.find((s) => s.id === sort);
        return by ? [...kept].sort((a, b) => by.compare(read(by.column, a), read(by.column, b))) : kept;
    }, [data, columns, query, sort, sorts, onSearch]);

    const pages = Math.max(1, Math.ceil(found.length / PAGE_SIZE));
    const current = Math.min(page, pages);
    const rows = serverPagination ? found : found.slice((current - 1) * PAGE_SIZE, current * PAGE_SIZE);

    // Keeps the current query (search, filters) and changes only the page.
    const goTo = (next) => {
        if (!serverPagination) { setPage(next); return; }
        const url = new URL(window.location.href);
        url.searchParams.set('page', next);
        router.get(url.pathname + url.search, {}, { preserveState: true, replace: true });
    };

    const primary = columns[0];
    const nameOf = (row) => {
        const node = cellOf(primary, row);
        return textOf(node?.type === Stack ? node.props.title : node).trim() || 'This row';
    };
    const of = (value, row) => (typeof value === 'function' ? value(row) : value);

    const pick = useRowSelection(rows, (row) => ({
        label: nameOf(row),
        actions: rowActions.filter((a) => !a.hidden?.(row)).map((a) => ({
            id: a.key,
            label: labelCase(t(of(a.label, row))),
            icon: a.icon,
            variant: a.variant === 'danger' ? 'danger' : a.variant === 'main' ? 'secondary' : 'primary',
            onClick: () => (a.href ? router.visit(a.href(row)) : a.onClick(row)),
        })),
    }), { rowId: getRowId });

    const search = { placeholder: t(searchPlaceholder), value: query, onChange: changeQuery };
    const hasSearch = data.length > 0 || query !== '';
    const selection = pick.selection?.actions.length ? pick.selection : null;

    // Rows that change underneath (saved, reloaded) bring the bar up to date too.
    const version = useRef({ data: null, n: 0 });
    if (version.current.data !== data) version.current = { data, n: version.current.n + 1 };
    const onBar = useOnPageBar(
        'table',
        {
            search: hasSearch ? search : null,
            filters: sorts.length && data.length > 1 ? {
                sort: {
                    options: [{ id: 'listed', label: 'As listed' }, ...sorts.map((s) => ({ id: s.id, label: `${s.label}, ${s.by}` }))],
                    value: sort,
                    defaultValue: 'listed',
                    onChange: (id) => { setSort(id); setPage(1); },
                },
            } : undefined,
            selection,
            fill,
        },
        JSON.stringify([query, sort, hasSearch, selection?.label, selection?.actions.map((a) => a.label), version.current.n]),
    );

    const ticks = enableSelection && onSelectionChange;
    const ticked = new Set(selectedIds);
    const tick = (ids, on) => onSelectionChange(on ? [...new Set([...selectedIds, ...ids])] : selectedIds.filter((id) => !ids.includes(id)));
    const pageIds = rows.map(getRowId);

    const kitColumns = [
        ...columns.map((c, index) => ({
            id: idOf(c),
            label: t(labelOf(c)),
            primary: index === 0,
            width: c.meta?.width ?? (index === 0 ? 'var(--name-width, auto)' : isStatus(c) ? statusWidth(c, rows) : undefined),
            align: c.meta?.align,
            phone: c.meta?.phone ?? isStatus(c),
            detailOnly: c.meta?.detailOnly,
            render: (row) => cellOf(c, row),
        })),
        ...(ticks ? [{
            id: 'select',
            label: 'Select',
            width: 'var(--select-width, 4.5rem)',
            phone: true,
            detail: () => null,
            render: (row) => (
                <input
                    type="checkbox"
                    checked={ticked.has(getRowId(row))}
                    onChange={(e) => tick([getRowId(row)], e.target.checked)}
                    aria-label={`Select ${nameOf(row)}`}
                    className="data-table__checkbox"
                />
            ),
        }] : []),
    ];

    const total = serverPagination ? serverPagination.total : found.length;
    const footer = (serverPagination ? serverPagination.last_page : pages) > 1 && (
        <div className="data-table__footer">
            <AdminPagination
                currentPage={serverPagination ? serverPagination.current_page : current}
                pageSize={serverPagination ? serverPagination.per_page : PAGE_SIZE}
                totalItems={total}
                onPageChange={goTo}
            />
        </div>
    );
    const allTicked = ticks && pageIds.length > 0 && pageIds.every((id) => ticked.has(id));

    const header = (title || toolbar || (!onBar && hasSearch) || (ticks && selectedIds.length > 0)) && (
        <div className="data-table__header">
            {title && <h2 className="data-table__title">{labelCase(t(title))}</h2>}
            {toolbar}
            {ticks && selectedIds.length > 0 && (
                <label className="data-table__all">
                    <input type="checkbox" checked={allTicked} onChange={(e) => tick(pageIds, e.target.checked)} className="data-table__checkbox" />
                    All on this page
                </label>
            )}
            {!onBar && hasSearch && (
                <label className="data-table__search">
                    <Search size={16} aria-hidden="true" />
                    <input type="search" value={query} onChange={(e) => changeQuery(e.target.value)} placeholder={search.placeholder} aria-label={search.placeholder} />
                </label>
            )}
        </div>
    );

    return (
        <AdminListPanel header={header || null} footer={footer || null} className="data-table">
            <AdminRecordTable
                {...(rowActions.length ? pick.table : { rowId: getRowId })}
                columns={kitColumns}
                rows={rows}
                label={t(title ?? searchPlaceholder.replace(/^Search /, '').replace(/\.*$/, ''))}
                detailTitle={nameOf}
                detail={detail}
                empty={<EmptyState icon={emptyIcon} message={query ? 'Nothing matches your search' : emptyMessage} action={query ? null : emptyAction} />}
            />
        </AdminListPanel>
    );
}

/** A cell's words, for searching what people see as well as the value under it. */
function cellText(column, row) {
    const node = cellOf(column, row);
    if (node?.type === Stack) return [node.props.title, ' ', node.props.sub];
    return node?.props?.status ?? node;
}
