import { createInertiaApp, router } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

// The name comes from APP_NAME on the server, through a meta tag in the page shell,
// so it is set in one place and can change without rebuilding the front end.
const appName =
    document.head
        .querySelector('meta[name="application-name"]')
        ?.getAttribute('content') ?? '';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'Welcome':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();

// The browser's Back and Forward buttons show a page as it was when it was left,
// so fetch it again in case something on it has changed since.
router.on('navigate', ({ detail }) => {
    if (detail.type !== 'history') {
        return;
    }

    router.reload({
        // It can't be shown any more, such as when it has been deleted, so load
        // it in full to show why.
        onHttpException: () => {
            window.location.reload();

            return false;
        },
    });
});
