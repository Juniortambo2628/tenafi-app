import React, { Children, isValidElement } from 'react';
import { CardTabs as KitCardTabs } from '@okjt/dashboard';
import { useTerms } from './Terms';
import './CardTabs.css';

/**
 * The kit's CardTabs for this dashboard's cards: each child (ChartCard,
 * TitledCard) is a tab, named by its `tab` or `title` in the account's words.
 * The part chosen has the card to itself, so nothing is cut off at its edge.
 */
export default function CardTabs({ label, children }) {
    const t = useTerms();
    const tabs = Children.toArray(children).filter(isValidElement).map((part) => {
        const name = part.props.tab ?? part.props.title;
        return { id: name, label: t(name), content: part };
    });

    return <KitCardTabs className="card-tabs" label={label} tabs={tabs} />;
}
