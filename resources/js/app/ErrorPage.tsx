import { AccountPanel } from '../shared/ui';

/** Heading and explanation for each HTTP status, in the game's voice. */
const errors: Record<number, [string, string]> = {
    401: ['Not Signed In', 'Sign in to take command of your fleet.'],
    403: ['No Boarding', 'You are not permitted aboard this vessel.'],
    404: ['Lost at Sea', 'No chart shows these waters. The page may have moved, or never existed.'],
    419: ['The Tide Has Turned', 'Your session expired while the page was open. Reload and try again.'],
    429: ['Hold Your Fire', 'Too many orders at once. Wait a moment, then try again.'],
    500: ['Taking on Water', 'Something went wrong below deck. The crew is on it; please try again shortly.'],
    503: ['In Dry Dock', 'Naval Battle is down for maintenance. Check back soon.'],
};

/** Game-styled page for HTTP errors and unknown routes. */
export function ErrorPage({ status }: { status: number }) {
    const [title, message] = errors[status] ?? (status >= 500 ? errors[500] : ['Rough Waters', 'That request could not be completed.']);

    return <AccountPanel aria-labelledby="error-heading">
        <p className="font-display text-sm font-semibold tracking-widest text-brass">ERROR {status}</p>
        <h1 id="error-heading" className="text-2xl font-bold text-gold">{title}</h1>
        <p className="text-muted">{message}</p>
        <a className="justify-self-start" href="/">Return to port</a>
    </AccountPanel>;
}
