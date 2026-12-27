import { createContext, createElement, useCallback, useContext, useEffect, useLayoutEffect, useMemo, useState } from 'react';

const KEY = 'tenafi-theme';
export const THEMES = ['light', 'dark', 'system'];

const stored = () => {
    try {
        const value = window.localStorage.getItem(KEY);
        return THEMES.includes(value) ? value : 'light';
    } catch {
        return 'light';
    }
};

const prefersDark = () => typeof window !== 'undefined' && window.matchMedia?.('(prefers-color-scheme: dark)').matches;

/**
 * The dashboard theme the user picked on this device: light (the default),
 * dark, or system (follow the device). While the dashboard is open it puts
 * .dark (TenaFi's own colours, theme.css) and data-theme="dark" (the kit's,
 * okjt.config.js) on <html>, so dialogs rendered outside the layout are dark
 * too; both come off again on public pages.
 */
export function useTheme() {
    const [theme, setThemeState] = useState(() => (typeof window === 'undefined' ? 'light' : stored()));
    const [systemDark, setSystemDark] = useState(prefersDark);

    useEffect(() => {
        const media = window.matchMedia?.('(prefers-color-scheme: dark)');
        if (!media) return undefined;
        const onChange = (e) => setSystemDark(e.matches);
        media.addEventListener?.('change', onChange);
        return () => media.removeEventListener?.('change', onChange);
    }, []);

    const dark = theme === 'dark' || (theme === 'system' && systemDark);

    // Layout effect: it lets go before a public page opened next sets its own mode.
    useLayoutEffect(() => {
        const root = document.documentElement;
        root.classList.toggle('dark', dark);
        if (dark) root.setAttribute('data-theme', 'dark');
        else root.removeAttribute('data-theme');
        return () => {
            root.classList.remove('dark');
            root.removeAttribute('data-theme');
        };
    }, [dark]);

    const setTheme = useCallback((next) => {
        setThemeState(next);
        try {
            window.localStorage.setItem(KEY, next);
        } catch {
            // Private mode: the choice lasts until the page is closed.
        }
    }, []);

    return { theme, setTheme, dark };
}

const DashboardThemeContext = createContext({ theme: 'light', setTheme: () => {}, dark: false });

/** One theme for the whole dashboard frame (its header's switch and its charts read the same one). */
export function DashboardThemeProvider({ children }) {
    const { theme, setTheme, dark } = useTheme();
    const value = useMemo(() => ({ theme, setTheme, dark }), [theme, setTheme, dark]);
    return createElement(DashboardThemeContext.Provider, { value }, children);
}

export const useDashboardTheme = () => useContext(DashboardThemeContext);
