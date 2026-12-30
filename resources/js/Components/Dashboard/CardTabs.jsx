import React, { Children, isValidElement, useState } from 'react';
import { SegmentedControl, labelCase } from '@okjt/ui';
import { useTerms } from './Terms';
import './CardTabs.css';

/**
 * What a card holds more of than fits, one part at a time: each child
 * (ChartCard, TitledCard) is a tab, named by its `tab` or `title`. The part
 * chosen has the card to itself, so nothing is cut off at its edge.
 */
export default function CardTabs({ label = 'Parts', children }) {
    const t = useTerms();
    const parts = Children.toArray(children).filter(isValidElement);
    const name = (part) => part.props.tab ?? part.props.title;
    const [chosen, setChosen] = useState(null);
    const shown = parts.find((part) => name(part) === chosen) ?? parts[0];

    return (
        <div className="card-tabs">
            {parts.length > 1 && (
                <div className="card-tabs__bar">
                    <SegmentedControl
                        sliding
                        size="sm"
                        aria-label={label}
                        options={parts.map((part) => ({ value: name(part), label: labelCase(t(name(part))) }))}
                        value={name(shown)}
                        onChange={setChosen}
                    />
                </div>
            )}
            {shown}
        </div>
    );
}
