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

// A date with no time is the same day everywhere, so it is read and shown in
// UTC, whatever time zone the device is set to.
const dateFormatter = new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});

// A date from the server, such as 2026-12-30, as people read it, such as
// 30 Dec 2026.
export function formatDate(value: string): string {
    return dateFormatter.format(new Date(`${value}T00:00:00Z`));
}

// Today on the user's device, as the server and date inputs write it, such as
// 2026-12-30. It is not toISOString(), which gives the day it is in UTC.
export function todayDate(): string {
    const now = new Date();

    return [
        String(now.getFullYear()).padStart(4, '0'),
        String(now.getMonth() + 1).padStart(2, '0'),
        String(now.getDate()).padStart(2, '0'),
    ].join('-');
}
