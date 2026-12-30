import { useEffect } from 'react';

/**
 * The side panel in the opposite colours (Kevin, 30 December 2026: "A for
 * all"): dark on the light dashboard, white on the dark one, collapsed too.
 * The kit has the colours (.okjt-contrast) but its panel no option for them
 * yet, so this marks each one as it is drawn, before the browser paints it.
 * Kit candidate: a `contrast` option on the side panel; then this goes.
 */
export default function useContrastPanel() {
    useEffect(() => {
        const mark = () => document.querySelectorAll('aside[data-side-panel]:not(.okjt-contrast)').forEach((panel) => panel.classList.add('okjt-contrast'));
        mark();
        const observer = new MutationObserver(mark);
        observer.observe(document.body, { childList: true, subtree: true });
        return () => observer.disconnect();
    }, []);
}
