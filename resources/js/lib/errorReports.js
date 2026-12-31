import { installErrorReporter } from '@okjt/ui/helpers';

// Errors in the browser are written down on our own server for 7 days, with no names or emails.
// Nothing is sent from the pages emailed, texted or printed links open: their address is a key.
// The server holds to the same list (config/okjt.php, client_errors).
export const PRIVATE_PAGES = ['reset-password', 'verify-email', 'invitation', 'delete-my-details', 'transfers', 'portal/extras', 'c/', 'r/'];

export const reportErrors = () => installErrorReporter({ skipPages: PRIVATE_PAGES.map((path) => new RegExp(`^/${path}`)) });
