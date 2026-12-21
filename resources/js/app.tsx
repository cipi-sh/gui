import '../css/app.css';

import { createInertiaApp, router } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';

import { Crash } from '@/components/crash';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeAppearance } from '@/hooks/use-appearance';
import { notify } from '@/hooks/use-screen';
import { setMessages } from '@/lib/i18n';
import type { SharedProps } from '@/types';

initializeAppearance();

const pages = import.meta.glob('./pages/**/*.tsx');

/** The language and its texts come with every page: a change in Settings is there on the next visit. */
function useShared(props: Partial<SharedProps> | undefined): void {
    if (props && typeof props.locale === 'string') {
        setMessages(props.locale, props.messages);
        document.documentElement.lang = props.locale;
    }
}

let lastFlash = '';

function showFlash(props: Partial<SharedProps> | undefined): void {
    const flash = props?.flash;
    if (flash && flash.message) {
        const key = `${flash.type}:${flash.message}`;
        if (key !== lastFlash) {
            lastFlash = key;
            notify(flash.type, flash.message);
            setTimeout(() => (lastFlash = ''), 1500);
        }
    }
}

// A message left for the next page (a redirect after an action), once.
router.on('success', (event) => {
    const props = event.detail.page.props as unknown as Partial<SharedProps>;
    useShared(props);
    showFlash(props);
});

createInertiaApp({
    title: (title) => (title ? `${title} — Cipi` : 'Cipi'),
    resolve: async (name) => {
        const loader = pages[`./pages/${name}.tsx`];
        if (!loader) {
            throw new Error(`Page not found: ${name}`);
        }

        return ((await loader()) as { default: never }).default;
    },
    setup({ el, App, props }) {
        const shared = props.initialPage.props as unknown as Partial<SharedProps>;
        useShared(shared);
        createRoot(el).render(
            <TooltipProvider delayDuration={200}>
                <Crash>
                    <App {...props} />
                </Crash>
                <Toaster position="bottom-right" closeButton />
            </TooltipProvider>,
        );
        showFlash(shared);
    },
    progress: {
        color: '#84CC16',
        delay: 200,
    },
});
