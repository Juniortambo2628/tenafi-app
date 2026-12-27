import React, { useEffect, useMemo, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { Search, ArrowLeft, ArrowRight, MessageCircle, Mail, LifeBuoy, BookOpen, Lightbulb } from 'lucide-react';
import PageShell from '@/Layouts/PageShell';
import GlassCard from '@/Components/Dashboard/GlassCard';
import { TitledCard } from '@/Components/Dashboard/Facts';
import { useOnPageBar } from '@/Components/Dashboard/PageBar';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import EmptyState from '@/Components/Dashboard/EmptyState';
import { hasRoute } from '@/lib/route';
import { HELP_ARTICLES, HELP_CATEGORIES } from '@/lib/helpArticles';
import './Help.css';

const readArticle = () => {
    if (typeof window === 'undefined') return null;
    return new URLSearchParams(window.location.search).get('a');
};

/**
 * The Help Center: how-to guides for the reader's kind of account (admins
 * see everything), searchable, one guide at a time, and how to reach us.
 */
export default function Help({ support = {} }) {
    const { auth } = usePage().props;
    const role = auth.user?.role;
    const isAdmin = role === 'admin';
    const type = auth.account?.type || 'host';
    const isTeamMember = !!auth.team?.member;

    const articles = useMemo(() => HELP_ARTICLES.filter((a) => isAdmin || a.for.includes('all') || a.for.includes(type)), [isAdmin, type]);
    const [query, setQuery] = useState('');
    const [slug, setSlug] = useState(readArticle);
    const article = articles.find((a) => a.slug === slug) || null;

    // Keep ?a=<guide> in the address so a guide can be shared and Back works.
    useEffect(() => {
        const onPop = () => setSlug(readArticle());
        window.addEventListener('popstate', onPop);
        return () => window.removeEventListener('popstate', onPop);
    }, []);
    const open = (next) => {
        setSlug(next);
        const url = next ? `${route('help')}?a=${next}` : route('help');
        window.history.pushState({}, '', url);
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    // A link is shown only where the reader can actually open it.
    const canOpen = (name) => {
        if (!hasRoute(name)) return false;
        if (name.startsWith('admin.')) return isAdmin;
        if (name.startsWith('host.')) {
            if (role !== 'host') return false;
            if (isTeamMember && /^host\.(marketing|billing|team)\./.test(name)) return false;
            if (name.startsWith('host.events.') && type !== 'event') return false;
            if (name.startsWith('host.visitors.') && !auth.visitorLog) return false;
            if (name.startsWith('host.team.') && !auth.team?.enabled) return false;
        }
        return true;
    };

    const topics = HELP_CATEGORIES.map((cat) => ({ ...cat, list: articles.filter((a) => a.category === cat.id) })).filter((cat) => cat.list.length);
    const [topicId, setTopicId] = useState(topics[0].id);
    const topic = topics.find((cat) => cat.id === (article?.category ?? topicId)) ?? topics[0];

    const q = query.trim().toLowerCase();
    const results = q
        ? articles.filter((a) => [a.title, a.summary, ...(a.body || []), ...(a.steps || []), ...(a.tips || [])].join(' ').toLowerCase().includes(q))
        : null;

    return (
        <PageShell
            headTitle={article ? `${article.title} · Help` : 'Help'}
                title={article ? article.title : 'Help Center'}
                subtitle={article ? article.summary : 'How everything in TenaFi works, step by step.'}
                breadcrumbs={article ? [{ label: 'Help', href: route('help') }, { label: article.title }] : [{ label: 'Help' }]}
                actions={article ? [{ label: 'All guides', icon: ArrowLeft, onClick: () => open(null) }] : []}
                rootRoute={isAdmin ? 'admin.dashboard' : role === 'staff' ? 'staff.dashboard' : 'host.dashboard'}
        >

            <HelpSearch query={query} onChange={setQuery} />
            <ViewSwitcher
                label="Help topics"
                views={topics.map((topic) => ({ id: topic.id, label: topic.label, icon: BookOpen, count: topic.list.length }))}
                value={topic.id}
                onChange={(id) => { setTopicId(id); setQuery(''); if (article) open(null); }}
            />

            <div className="help-page__main">
                {results ? (
                    <TitledCard title={`${results.length} ${results.length === 1 ? 'guide' : 'guides'} for “${query.trim()}”`}>
                        {results.length ? <ArticleList list={results} onOpen={(s) => { setQuery(''); open(s); }} /> : (
                            <EmptyState icon={Search} message="Nothing found" hint="Try another word, or contact support below." compact />
                        )}
                    </TitledCard>
                ) : article ? (
                    <Article article={article} articles={articles} canOpen={canOpen} support={support} onOpen={open} />
                ) : (
                    <TitledCard title={topic.label}><ArticleList list={topic.list} onOpen={open} /></TitledCard>
                )}
                {!article?.contact && <SupportCard support={support} />}
            </div>
        </PageShell>
    );
}

/** The search is on the page's bar, where every page has it. */
function HelpSearch({ query, onChange }) {
    useOnPageBar('table', { search: { placeholder: 'Search help…', value: query, onChange }, fill: false }, query);
    return null;
}

function ArticleList({ list, onOpen }) {
    return (
        <ul className="help-page__list">
            {list.map((a) => (
                <li key={a.slug}>
                    <button type="button" onClick={() => onOpen(a.slug)}>
                        <BookOpen size={18} aria-hidden="true" />
                        <span><b>{a.title}</b><small>{a.summary}</small></span>
                        <ArrowRight size={16} aria-hidden="true" className="help-page__list-go" />
                    </button>
                </li>
            ))}
        </ul>
    );
}

function Article({ article, articles, canOpen, support, onOpen }) {
    const links = (article.links || []).filter((l) => canOpen(l.route));
    const related = (article.related || []).map((s) => articles.find((a) => a.slug === s)).filter(Boolean);

    return (
        <>
            <GlassCard padding="p-6 sm:p-8">
                <article className="help-article">
                    {(article.body || []).map((p, i) => <p key={i}>{p}</p>)}
                    {article.steps?.length > 0 && (
                        <>
                            <h3>Step by step</h3>
                            <ol>{article.steps.map((s, i) => <li key={i}>{s}</li>)}</ol>
                        </>
                    )}
                    {article.tips?.length > 0 && (
                        <div className="help-article__tips">
                            <p><Lightbulb size={16} aria-hidden="true" /> Good to know</p>
                            <ul>{article.tips.map((t, i) => <li key={i}>{t}</li>)}</ul>
                        </div>
                    )}
                    {article.contact && <SupportActions support={support} />}
                </article>
                {links.length > 0 && (
                    <div className="help-article__links">
                        {links.map((l) => (
                            <Link key={l.route} href={route(l.route)} className="help-article__link" prefetch>{l.label} <ArrowRight size={14} /></Link>
                        ))}
                    </div>
                )}
            </GlassCard>
            {related.length > 0 && (
                <TitledCard title="Related guides"><ArticleList list={related} onOpen={onOpen} /></TitledCard>
            )}
        </>
    );
}

function SupportActions({ support }) {
    const wa = support.whatsapp ? support.whatsapp.replace(/[^\d]/g, '') : '';
    return (
        <div className="help-support__actions">
            {wa && <a className="help-support__btn help-support__btn--wa" href={`https://wa.me/${wa}`} target="_blank" rel="noopener noreferrer"><MessageCircle size={16} /> WhatsApp {support.whatsapp}</a>}
            {support.email && <a className="help-support__btn" href={`mailto:${support.email}`}><Mail size={16} /> {support.email}</a>}
        </div>
    );
}

function SupportCard({ support }) {
    if (!support.email && !support.whatsapp) return null;
    return (
        <GlassCard padding="p-6">
            <div className="help-support">
                <span className="help-support__ic"><LifeBuoy size={20} /></span>
                <div>
                    <h2 className="help-page__h2">Still stuck?</h2>
                    <p>TenaFi runs the WiFi for you. Tell us the site and what you saw, and we’ll sort it out.</p>
                    <SupportActions support={support} />
                </div>
            </div>
        </GlassCard>
    );
}
