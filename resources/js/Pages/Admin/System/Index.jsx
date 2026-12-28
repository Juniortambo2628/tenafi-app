import React, { useState } from 'react';
import { Activity, Code2, Database, TriangleAlert } from 'lucide-react';
import PageShell from '@/Layouts/PageShell';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import Facts, { Rows, TitledCard } from '@/Components/Dashboard/Facts';

const STATUS = { ok: ['Working', 'success'], warning: ['Have a look', 'warning'], error: ['Not working', 'danger'] };
const KINDS = { task: 'Scheduled task', job: 'Background job', error: 'Error' };

export default function Index({ checks, problems, phpVersion, laravelVersion, dbSize, serverTime }) {
    const [view, setView] = useState('health');
    const badge = (status) => <StatusBadge status={STATUS[status][0]} tone={STATUS[status][1]} />;

    return (
        <PageShell
            title="System Status"
            subtitle="What is working, what went wrong and what the server is running."
            breadcrumbs={[{ label: 'System', href: route('admin.system.index') }]}
            rootRoute="admin.dashboard"
        >
            <ViewSwitcher
                label="System"
                views={[
                    { id: 'health', label: 'Health', icon: Activity },
                    { id: 'problems', label: 'What went wrong', icon: TriangleAlert, count: problems.length },
                    { id: 'software', label: 'Software', icon: Code2 },
                    { id: 'data', label: 'Database', icon: Database },
                ]}
                value={view}
                onChange={setView}
            />
            {view === 'health' && (
                <TitledCard title="Health" text="Admins get one message in the morning when something here needs a look.">
                    <Rows rows={checks.map((c) => ({ id: c.name, title: c.label, sub: c.message, end: badge(c.status) }))} />
                </TitledCard>
            )}
            {view === 'problems' && (
                <TitledCard title="What went wrong" text="The last 7 days. The details are in the server’s log.">
                    <Rows
                        rows={problems.map((p) => ({ id: p.id, title: p.name, sub: `${KINDS[p.kind]} · last ${p.last}`, end: p.times === 1 ? 'Once' : `${p.times} times` }))}
                        empty="Nothing has gone wrong in the last 7 days."
                    />
                </TitledCard>
            )}
            {view === 'software' && (
                <TitledCard title="Software">
                    <Facts items={[['PHP version', phpVersion], ['Laravel', `v${laravelVersion}`], ['Server time', serverTime]]} />
                </TitledCard>
            )}
            {view === 'data' && <TitledCard title="Database"><Facts items={[['Size', dbSize]]} /></TitledCard>}
        </PageShell>
    );
}
