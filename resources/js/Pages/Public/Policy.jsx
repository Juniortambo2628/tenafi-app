import React from 'react';
import PublicLayout from '@/Layouts/PublicLayout';
import { SectionWrapper, SectionHeader } from '@/Components/Welcome/layouts';
import { sanitizeHtml } from '@/lib/cms';
import './Policy.css';
import { formatDay } from '@okjt/ui/helpers';

/**
 * Privacy Policy / Terms, edited under Admin -> Policies.
 */
export default function Policy({ page, document, site = {}, seo = {} }) {
    const updated = document.effective_date || document.updated_at;

    return (
        <PublicLayout site={site} page={page} seo={seo} joinHref="/#paths" hasSections={false}>
            <SectionWrapper bg="white" width="narrow" padding="lg" className="policy-page">
                <SectionHeader
                    title={document.title}
                    subtitle={updated ? `Version ${document.version || '1.0'} · Last updated ${formatDay(updated, { month: 'long' })}` : null}
                />
                <article
                    className="policy-page__content rich-text"
                    dangerouslySetInnerHTML={{ __html: sanitizeHtml(document.content) }}
                />
                {page.slug === 'privacy-policy' && (
                    <p className="policy-page__ask">Want us to delete your details? <a href="/delete-my-details">Ask here</a>. You don’t need an account.</p>
                )}
            </SectionWrapper>
        </PublicLayout>
    );
}
