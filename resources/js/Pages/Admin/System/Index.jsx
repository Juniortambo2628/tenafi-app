import React from 'react';
import PageShell from '@/Layouts/PageShell';
import Facts, { TitledCard } from '@/Components/Dashboard/Facts';

export default function Index({ phpVersion, laravelVersion, dbSize, serverTime }) {
    return (
        <PageShell
            title="System Status"
            subtitle="What the server is running."
            breadcrumbs={[{ label: 'System', href: route('admin.system.index') }]}
            rootRoute="admin.dashboard"
        >
            <TitledCard title="Server">
                <Facts items={[
                    ['PHP version', phpVersion],
                    ['Laravel', `v${laravelVersion}`],
                    ['Database', dbSize],
                    ['Server time', serverTime],
                ]} />
            </TitledCard>
        </PageShell>
    );
}
