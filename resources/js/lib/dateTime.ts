// The words are always in English, like the rest of the app, but the time zone
// is the one the device is set to.
const formatter = new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
});

// A date and time from the server as people read it, such as
// 30 Dec 2026, 14:05.
export function formatDateTime(value: string): string {
    return formatter.format(new Date(value));
}
