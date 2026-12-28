import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import PageShell from '@/Layouts/PageShell';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import BulkActions from '@/Components/Dashboard/BulkActions';
import { FileText, Globe, PencilLine, Plus, Eye, Edit3, Trash2, ToggleRight } from 'lucide-react';
import { notify } from '@/Components/Toast';
import { useConfirm } from '@/hooks/useConfirm';
import { safeRoute } from '@/lib/route';
import { formatDay } from '@/lib/dates';

const typeLabels = {
    privacy_policy: 'Privacy Policy',
    terms_of_service: 'Terms of Service',
    cookie_policy: 'Cookie Policy',
    refund_policy: 'Refund Policy',
    acceptable_use: 'Acceptable Use',
    data_processing: 'Data Processing',
    other: 'Other',
};

export default function PolicyIndex({ policies }) {
    const [view, setView] = useState('all');
    const [selectedIds, setSelectedIds] = useState([]);
    const { confirm, ConfirmDialogEl } = useConfirm();

    const handleDelete = async (policy) => {
        const result = await confirm({
            title: 'Delete Policy',
            message: `Are you sure you want to delete "${policy.title}"?`,
            confirmLabel: 'Delete',
            variant: 'danger',
        });
        if (result) {
            router.delete(route('admin.policies.destroy', policy.slug), {
                onSuccess: () => notify.success('Policy deleted.'),
                onError: () => notify.error('Failed to delete policy.'),
            });
        }
    };

    const handleTogglePublish = (policy) => {
        router.post(route('admin.policies.toggle', policy.slug), {}, {
            preserveScroll: true,
            onSuccess: () => notify.success(`Policy ${policy.is_published ? 'unpublished' : 'published'}.`),
            onError: () => notify.error('Failed to update policy status.'),
        });
    };

    const columns = [
        {
            id: 'title',
            accessorFn: (item) => item.title,
            header: 'Policy',
            cell: ({ row: { original: item } }) => <Stack title={item.title} sub={typeLabels[item.type]} />,
        },
        { id: 'version', accessorFn: (item) => item.version, header: 'Version', cell: ({ getValue }) => `v${getValue()}`, enableSorting: false },
        {
            id: 'status',
            accessorFn: (item) => (item.is_published ? 'Published' : 'Draft'),
            header: 'Status',
            cell: ({ getValue }) => <StatusBadge status={getValue()} colors={{ published: 'success' }} />,
        },
        { id: 'effective_date', accessorFn: (item) => item.effective_date, header: 'Effective date', cell: ({ getValue }) => formatDay(getValue(), '-') },
    ];

    const tableActions = [
        {
            key: 'view',
            label: 'View',
            icon: <Eye size={14} />,
            onClick: (item) => router.visit(route('admin.policies.show', item.slug)),
        },
        {
            key: 'edit',
            label: 'Edit',
            icon: Edit3,
            variant: 'main',
            onClick: (item) => router.visit(route('admin.policies.edit', item.slug)),
        },
        {
            key: 'toggle',
            label: (item) => (item.is_published ? 'Unpublish' : 'Publish'),
            icon: <ToggleRight size={14} />,
            onClick: (item) => handleTogglePublish(item),
        },
        {
            key: 'delete',
            label: 'Delete',
            icon: <Trash2 size={14} />,
            variant: 'danger',
            onClick: (item) => handleDelete(item),
        },
    ];

    const publishedCount = policies.filter(p => p.is_published).length;
    const draftCount = policies.filter(p => !p.is_published).length;

    const bulkActions = [
        {
            label: 'Publish',
            icon: <ToggleRight size={16} />,
            variant: 'success',
            onClick: async () => {
                for (const id of selectedIds) {
                    const policy = policies.find(p => p.id === id);
                    if (policy && !policy.is_published) {
                        await new Promise((resolve, reject) => {
                            router.post(route('admin.policies.toggle', policy.slug), {}, {
                                preserveScroll: true,
                                onSuccess: resolve,
                                onError: reject,
                            });
                        });
                    }
                }
                notify.success(`${selectedIds.length} policy(ies) published`);
                setSelectedIds([]);
            },
        },
        {
            label: 'Delete',
            icon: <Trash2 size={16} />,
            variant: 'danger',
            onClick: async () => {
                const result = await confirm({
                    title: 'Delete Policies',
                    message: `Delete ${selectedIds.length} policy(ies)?`,
                    confirmLabel: 'Delete',
                    variant: 'danger',
                });
                if (result) {
                    for (const id of selectedIds) {
                        const policy = policies.find(p => p.id === id);
                        if (policy) {
                            await new Promise((resolve, reject) => {
                                router.delete(route('admin.policies.destroy', policy.slug), {
                                    preserveScroll: true,
                                    onSuccess: resolve,
                                    onError: reject,
                                });
                            });
                        }
                    }
                    notify.success(`${selectedIds.length} policy(ies) deleted`);
                    setSelectedIds([]);
                }
            },
        },
    ];

    return (
        <PageShell
            title="Policies & Terms"
            breadcrumbs={[{ label: 'Policies', href: safeRoute('admin.policies.index') }]}
            rootRoute="admin.dashboard"
            stats={[
                { label: 'Total', value: policies.length },
                { label: 'Published', value: publishedCount },
                { label: 'Drafts', value: draftCount },
            ]}
            actions={[
                { label: 'New Policy', href: route('admin.policies.create'), variant: 'primary', icon: <Plus size={16} /> },
            ]}
        >
            <ViewSwitcher
                label="Policies"
                views={[
                    { id: 'all', label: 'All policies', icon: FileText, count: policies.length },
                    { id: 'published', label: 'Published', icon: Globe, count: publishedCount },
                    { id: 'draft', label: 'Drafts', icon: PencilLine, count: draftCount },
                ]}
                value={view}
                onChange={setView}
            />

            <DataTable
                data={policies.filter((p) => view === 'all' || Boolean(p.is_published) === (view === 'published'))}
                columns={columns}
                rowActions={tableActions}
                emptyMessage={view === 'all' ? 'No policies created yet' : view === 'draft' ? 'No drafts' : 'Nothing published yet'}
                enableSelection
                selectedIds={selectedIds}
                onSelectionChange={setSelectedIds}
                searchPlaceholder="Search policies..."
            />

            <BulkActions
                selectedCount={selectedIds.length}
                onClearSelection={() => setSelectedIds([])}
                actions={bulkActions}
            />
            {ConfirmDialogEl}
        </PageShell>
    );
}
