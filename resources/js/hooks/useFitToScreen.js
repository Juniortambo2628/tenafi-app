import { useEffect } from 'react';

/**
 * Sizes the studio to the screen, from where it starts down to the floating
 * bar, so the editor's tabs and Back/Next stay put and only its middle scrolls.
 */
export function useFitToScreen(ref) {
    useEffect(() => {
        const el = ref.current;
        if (!el) return undefined;
        const fit = () => {
            const top = el.getBoundingClientRect().top + window.scrollY;
            el.style.setProperty('--studio-h', `${Math.max(480, window.innerHeight - top - 112)}px`);
        };
        fit();
        window.addEventListener('resize', fit);
        return () => window.removeEventListener('resize', fit);
    }, [ref]);
}
