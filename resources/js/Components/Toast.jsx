import React from 'react';
import { ToastContainer, toast } from 'react-toastify';
import 'react-toastify/dist/ReactToastify.css';
import './Toast.css';

export function ToastProvider() {
    return (
        <ToastContainer
            position="bottom-right"
            autoClose={3000}
            hideProgressBar={false}
            newestOnTop
            closeOnClick
            rtl={false}
            pauseOnFocusLoss={false}
            draggable
            pauseOnHover={false}
            theme="light"
            toastClassName="tena-toast"
            progressClassName="tena-toast-progress"
        />
    );
}

// What the server said about the last action, until it has been shown.
let unsaid = null;
let lastKey = null;

/**
 * Show the server's message for an action (`with('success' | 'error', ...)`),
 * once. A page's own message comes first, except that a page can't say
 * "saved" when the server said it wasn't.
 */
export function sayFromServer(flash) {
    if (!flash?.key || flash.key === lastKey) return;
    lastKey = flash.key;
    unsaid = flash;
    setTimeout(() => {
        const said = unsaid;
        unsaid = null;
        const type = said && ['error', 'success', 'info'].find((t) => said[t]);
        if (type) notify[type](said[type]);
    }, 50);
}

export const notify = {
    success: (message) => {
        const refused = unsaid?.error;
        unsaid = null;
        return refused ? notify.error(refused) : showSuccess(message);
    },
    error: (message) => {
        unsaid = null;
        return showError(message);
    },
    info: (message) => toast.info(message),
    warning: (message) => toast.warning(message),
};

function showSuccess(message) {
    return toast.success(message, {
        icon: () => <svg className="w-5 h-5 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" /></svg>,
    });
}

function showError(message) {
    return toast.error(message, {
        autoClose: 8000, // time to read what went wrong
        icon: () => <svg className="w-5 h-5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" /></svg>,
    });
}
