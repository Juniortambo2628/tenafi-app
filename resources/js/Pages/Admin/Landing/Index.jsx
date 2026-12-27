import React, { useState, useCallback, useEffect } from 'react';
import { router } from '@inertiajs/react';
import PageShell from '@/Layouts/PageShell';
import { TitledCard } from '@/Components/Dashboard/Facts';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import SectionEditor from '@/Components/CMS/SectionEditor';
import { notify } from '@/Components/Toast';
import { Eye, FileText, GripVertical } from 'lucide-react';
import './Index.css';

export default function Index({ pages = [], currentPage, sections: initialSections, mediaConfig }) {
    const activePage = pages.find((p) => p.slug === currentPage);
    const [sections, setSections] = useState(initialSections);
    const [draggedIndex, setDraggedIndex] = useState(null);
    const [isSaving, setIsSaving] = useState(false);
    // "Replace picture" on the public site links here with ?section=<id>&slot=<media key>.
    const [focus] = useState(() => {
        if (typeof window === 'undefined') return {};
        const query = new URLSearchParams(window.location.search);
        return { section: Number(query.get('section')) || null, slot: query.get('slot') || null };
    });

    // Sync local state whenever Inertia hands us a fresh sections prop
    // (after a toggle, a save, or a manual router.reload). Without this the
    // enable/disable switch reads stale `is_active` and never appears to
    // flip.
    useEffect(() => {
        setSections(initialSections);
    }, [initialSections]);

    const applyLocalToggle = useCallback((sectionId, nextValue) => {
        setSections((prev) => prev.map((s) => (
            s.id === sectionId ? { ...s, is_active: nextValue } : s
        )));
    }, []);

    const handleDragStart = (e, index) => {
        setDraggedIndex(index);
        e.dataTransfer.effectAllowed = 'move';
    };

    const handleDragOver = (e, index) => {
        e.preventDefault();
        if (draggedIndex === null || draggedIndex === index) return;

        const newSections = [...sections];
        const dragged = newSections[draggedIndex];
        newSections.splice(draggedIndex, 1);
        newSections.splice(index, 0, dragged);

        setDraggedIndex(index);
        setSections(newSections);
    };

    const handleDragEnd = () => {
        setDraggedIndex(null);
        saveOrder();
    };

    const saveOrder = () => {
        setIsSaving(true);
        const order = sections.map(s => s.id);

        router.post(route('admin.landing.sections.reorder'), { order }, {
            preserveScroll: true,
            onFinish: () => setIsSaving(false),
            onSuccess: () => notify.success('Section order updated'),
            onError: () => notify.error('Failed to reorder sections'),
        });
    };

    const handleSectionUpdate = useCallback(() => {
        router.reload({ only: ['sections'], data: { page: currentPage }, preserveScroll: true });
    }, []);

    return (
        <PageShell
            title="Public Pages CMS"
            subtitle="Manage content, images and section order for every public page"
            headTitle="Public Pages CMS"
            breadcrumbs={[{ label: 'Public Pages', href: route('admin.landing.index') }]}
            rootRoute="admin.dashboard"
            actions={activePage?.url ? [
                {
                    label: 'View Live Page',
                    onClick: () => window.open(activePage.url, '_blank'),
                    variant: 'primary',
                    icon: <Eye size={14} />,
                },
            ] : []}
        >
            <ViewSwitcher
                label="Public pages"
                views={pages.map((p) => ({ id: p.slug, label: p.name, icon: FileText, description: p.url || 'Shared by all pages' }))}
                value={currentPage}
                onChange={(slug) => router.get(route('admin.landing.index'), { page: slug }, { preserveScroll: true })}
            />

            <TitledCard
                title={activePage?.name ?? 'Sections'}
                text={`${sections.filter((s) => s.is_active).length} of ${sections.length} sections shown. Drag to reorder, press Edit to change one. Changes save by themselves.`}
                end={isSaving ? <span className="text-sm text-soft" role="status">Saving…</span> : null}
            >
                <div className="landing-cms__sections">
                    {sections.map((section, index) => (
                        <div
                            key={section.id}
                            className={`landing-cms__section-wrapper ${draggedIndex === index ? 'landing-cms__section-wrapper--dragging' : ''}`}
                            draggable
                            onDragStart={(e) => handleDragStart(e, index)}
                            onDragOver={(e) => handleDragOver(e, index)}
                            onDragEnd={handleDragEnd}
                        >
                            <div className="landing-cms__drag-handle">
                                <GripVertical size={16} />
                            </div>
                            <div className="landing-cms__section-editor">
                                <SectionEditor
                                    section={section}
                                    pageSlug={currentPage}
                                    onUpdate={handleSectionUpdate}
                                    onMediaUpload={handleSectionUpdate}
                                    onMediaDelete={handleSectionUpdate}
                                    onToggleActive={applyLocalToggle}
                                    focusSlot={focus.section === section.id ? focus.slot : null}
                                />
                            </div>
                        </div>
                    ))}
                </div>

            </TitledCard>
        </PageShell>
    );
}
