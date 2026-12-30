import axios from 'axios';

const AWAY_AFTER = 5 * 60 * 1000;
let lastUsed = Date.now();
let lastAnswer = null;

if (typeof window !== 'undefined') {
    ['pointerdown', 'keydown', 'scroll'].forEach((event) => window.addEventListener(event, () => { lastUsed = Date.now(); }, { passive: true, capture: true }));
}

/**
 * What the kit's bell asks the server with. It asks every 30 seconds, and each
 * question keeps the session alive, so a dashboard nobody is using would never
 * sign out: after five minutes without a touch or key, or in a hidden tab, it
 * gets the last answer again instead.
 */
export const bellApi = {
    get: async (path) => {
        if (lastAnswer && (document.hidden || Date.now() - lastUsed > AWAY_AFTER)) return lastAnswer;
        lastAnswer = await axios.get(path);
        return lastAnswer;
    },
    post: (path, data) => axios.post(path, data),
};
