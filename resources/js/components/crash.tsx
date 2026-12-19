import { Component, type ErrorInfo, type ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';

/**
 * A page that fails to draw says so, with what went wrong, instead of leaving
 * the window empty. Nothing was changed on a server by this: it is the page
 * that broke, and reloading it draws it again from what the server has.
 */
export class Crash extends Component<{ children: ReactNode }, { error: Error | null }> {
    state: { error: Error | null } = { error: null };

    static getDerivedStateFromError(error: Error) {
        return { error };
    }

    componentDidCatch(error: Error, info: ErrorInfo) {
        console.error(error, info.componentStack);
    }

    render() {
        const { error } = this.state;
        if (!error) {
            return this.props.children;
        }

        return (
            <div role="alert" className="grid min-h-svh place-items-center bg-background p-6">
                <div className="w-full max-w-lg border bg-card p-6">
                    <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">cipi</p>
                    <h1 className="mt-1 text-xl font-bold tracking-tight">{t('This page could not be drawn')}</h1>
                    <p className="mt-2 text-sm text-muted-foreground">{t('Nothing was changed on your servers by this. Reload the page; if it happens again, the line below is what to report.')}</p>
                    <pre className="mt-4 max-h-40 overflow-auto border bg-muted/50 p-3 font-mono text-xs whitespace-pre-wrap">{String(error.message || error)}</pre>
                    <div className="mt-4 flex gap-2">
                        <Button onClick={() => window.location.reload()}>{t('Reload the page')}</Button>
                        <Button variant="outline" asChild>
                            <a href="https://github.com/cipi-sh/gui/issues" target="_blank" rel="noopener">
                                {t('Report it')}
                            </a>
                        </Button>
                    </div>
                </div>
            </div>
        );
    }
}
