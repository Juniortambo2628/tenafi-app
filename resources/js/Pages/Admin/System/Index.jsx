import React, { useState } from 'react';
import { Code2, Database } from 'lucide-react';
import PageShell from '@/Layouts/PageShell';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import Facts, { TitledCard } from '@/Components/Dashboard/Facts';

export default function Index({ phpVersion, laravelVersion, dbSize, serverTime }) {
    const [view, setView] = useState('software');

    return (
        <PageShell
            title="System Status"
            subtitle="What the server is running."
            breadcrumbs={[{ label: 'System', href: route('admin.system.index') }]}
            rootRoute="admin.dashboard"
        >
            <ViewSwitcher
                label="System"
                views={[
                    { id: 'software', label: 'Software', icon: Code2 },
                    { id: 'data', label: 'Database', icon: Database },
                ]}
                value={view}
                onChange={setView}
            />
            <TitledCard title={view === 'software' ? 'Software' : 'Database'}>
                <Facts items={view === 'software' ? [
                    ['PHP version', phpVersion],
                    ['Laravel', `v${laravelVersion}`],
                    ['Server time', serverTime],
                ] : [['Size', dbSize]]} />
            </TitledCard>
        </PageShell>
    );
}
