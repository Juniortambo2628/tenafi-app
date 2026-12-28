import { refusal } from '@/lib/closing';
import { fullName } from '@/lib/words';
import React, { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { notify } from '@/Components/Toast';
import { useConfirm } from '@/hooks/useConfirm';
import PageShell from '@/Layouts/PageShell';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import BulkActions from '@/Components/Dashboard/BulkActions';
import { CalendarDays, Eye, House, List, Store, Trash2 } from 'lucide-react';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import './Index.css';
import { formatDay } from '@/lib/dates';

// Account types (App\Support\AccountType): rentals, businesses and events.
const TYPE_LABELS = { host: 'Rentals', business: 'Business', event: 'Events' };
const TYPE_ICONS = { host: House, business: Store, event: CalendarDays };
const TYPE_VIEWS = [{ id: 'all', label: 'All', icon: List }, ...Object.entries(TYPE_LABELS).map(([id, label]) => ({ id, label, icon: TYPE_ICONS[id] }))];

export default function Index({ hosts, stats, filters = {}, typeCounts = {} }) {
    const data = useMemo(() => hosts.data || hosts, [hosts]);
    const [selectedRows, setSelectedRows] = useState([]);
    const { confirm, ConfirmDialogEl } = useConfirm();

    const summaryStats = useMemo(() => [
        { label: 'Accounts', value: stats?.total ?? Object.values(typeCounts).reduce((a, b) => a + Number(b), 0) },
        { label: 'Active', value: stats?.active ?? data.filter(h => h.is_active !== false).length },
        { label: 'Properties', value: stats?.properties ?? data.reduce((sum, h) => sum + (h.properties_count || 0), 0) },
        { label: 'New This Month', value: stats?.new_month ?? 0 },
    ], [data, stats]);

    const columns = useMemo(() => [
        {
            header: 'Account',
            id: 'name',
            accessorFn: fullName,
            cell: info => <Stack title={info.getValue() || info.row.original.username} sub={info.row.original.email || info.row.original.phone_number} />
        },
        {
            header: 'Type',
            accessorKey: 'account_type',
            cell: info => TYPE_LABELS[info.getValue()] || 'Rentals'
        },
        {
            header: 'Plan',
            accessorKey: 'billing_plan',
            cell: info => (info.getValue() ? `${info.getValue()[0].toUpperCase()}${info.getValue().slice(1)} · ${info.row.original.billing_units}` : '—')
        },
        {
            header: 'Places',
            accessorKey: 'properties_count',
            cell: info => info.getValue() ?? 0
        },
        {
            header: 'Status',
            id: 'status',
            cell: () => <StatusBadge status="active" />
        },
        {
            header: 'Joined',
            meta: { width: '5.75rem' },
            accessorKey: 'created_at',
            cell: info => formatDay(info.getValue())
        }
    ], []);

    const remove = async (host) => {
        const result = await confirm({
            title: 'Delete account',
            message: `Delete the account "${host.first_name} ${host.last_name ?? ''}" and everything in it? Records of what was paid stay.`,
            confirmLabel: 'Delete',
            variant: 'danger',
        });
        if (!result) return;
        router.delete(route('admin.hosts.destroy', host.id), {
            preserveScroll: true,
            onError: () => notify.error('Failed to delete account'),
        });
    };

    const rowActions = [
        { key: 'open', label: 'Open', icon: Eye, variant: 'main', href: (host) => route('admin.hosts.show', host.id) },
        { key: 'delete', label: 'Delete', icon: Trash2, variant: 'danger', onClick: remove },
    ];

    const bulkActions = [
        {
            label: 'Delete',
            icon: <Trash2 size={16} />,
            variant: 'danger',
            onClick: async () => {
                const result = await confirm({
                    title: 'Delete accounts',
                    message: `Delete ${selectedRows.length} account(s)?`,
                    confirmLabel: 'Delete',
                    variant: 'danger',
                });
                if (result) {
                    let refused = 0;
                    for (const id of selectedRows) {
                        await new Promise((resolve, reject) => {
                            router.delete(route('admin.hosts.destroy', id), {
                                preserveScroll: true,
                                onSuccess: (page) => { if (refusal(page)) refused += 1; resolve(); },
                                onError: reject,
                            });
                        });
                    }
                    notify.success(`${selectedRows.length - refused} account(s) deleted${refused ? `, ${refused} can’t be yet` : ''}`);
                    setSelectedRows([]);
                }
            },
        },
    ];

    return (
        <PageShell
                title="Accounts"
                subtitle="Rentals, businesses and events"
                breadcrumbs={[{ label: 'Accounts', href: route('admin.hosts.index') }]}
                rootRoute="admin.dashboard"
                stats={summaryStats}
        >

            <ViewSwitcher
                label="Account type"
                views={TYPE_VIEWS.map((v) => ({ ...v, count: v.id === 'all' ? Object.values(typeCounts).reduce((a, b) => a + Number(b), 0) : Number(typeCounts[v.id] || 0) }))}
                value={filters.type || 'all'}
                onChange={(id) => router.get(route('admin.hosts.index'), id === 'all' ? {} : { type: id }, { preserveScroll: true })}
            />

            <DataTable
                emptyMessage="No accounts yet"
                data={data}
                columns={columns}
                rowActions={rowActions}
                searchPlaceholder="Search accounts..."
                serverPagination={hosts}
                enableSelection
                selectedIds={selectedRows}
                onSelectionChange={setSelectedRows}
            />

            <BulkActions
                selectedCount={selectedRows.length}
                onSelectionChange={setSelectedRows}
                onClearSelection={() => setSelectedRows([])}
                actions={bulkActions}
            />
            {ConfirmDialogEl}
        </PageShell>
    );
}
