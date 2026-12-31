import { KeyRound, RefreshCw } from 'lucide-react';

import { Detail, Details, Hint } from '@/components/details';
import { MarketLinks, type MarketEntry } from '@/components/marketplace';
import { Section } from '@/components/page';
import { Button } from '@/components/ui/button';
import { useInit } from '@/hooks/use-screen';
import { t, tServer } from '@/lib/i18n';

import type { SectionProps } from './types';

/** Overview, for an app installed from the marketplace: which application it is, a new password for it, its update. */
export function MarketplaceCard({ s, ask }: SectionProps) {
    const st = s.state;
    const from = st.app.marketplace as { id: string; login: string | null };
    const entry = st.marketApp as MarketEntry | null;
    const canEdit = Boolean(st.can?.edit);

    useInit(() => {
        if (!st.marketAppLoaded) {
            void s.call('loadMarketApp');
        }
    }, [st.marketAppLoaded]);

    const updatable = entry !== null && entry.kind === 'files' && entry.id !== 'wordpress';

    return (
        <Section className="lg:col-span-2" title={t('From the marketplace')} description={entry ? tServer(entry.about) : t('An application Cipi installed ready to use.')}>
            <Details>
                <Detail label={t('Application')}>{entry?.name ?? from.id}</Detail>
                {from.login && <Detail label={t('Administrator')}>{from.login}</Detail>}
                {entry && (
                    <Detail label={t('Updates')}>
                        {entry.id === 'wordpress'
                            ? t('From the WordPress tab, or from wp-admin.')
                            : entry.kind === 'app'
                              ? t('Deploy the app: it takes the current version of its repository, with its migrations.')
                              : t('Update puts the current release in place. Its settings, its files and what was added to it stay.')}
                    </Detail>
                )}
            </Details>
            {entry && (
                <div className="mt-3">
                    <MarketLinks entry={entry} />
                </div>
            )}
            {canEdit && entry && (entry.login !== 'none' || updatable) && (
                <div className="mt-4 flex flex-wrap gap-2">
                    {entry.login !== 'none' && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                ask({
                                    title: entry.login === 'key' ? t('Make a new API key for :name?', { name: entry.name }) : t('Make a new password for :name?', { name: entry.name }),
                                    body: entry.login === 'key' ? t('The result of the job shows it, once.') : t('The one in use stops working. The result of the job shows the new one, once.'),
                                    confirm: entry.login === 'key' ? t('New API key') : t('New password'),
                                    run: () => void s.call('op', 'marketplace.password'),
                                })
                            }
                        >
                            <KeyRound /> {entry.login === 'key' ? t('New API key') : t('New password')}
                        </Button>
                    )}
                    {updatable && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                ask({
                                    title: t('Update :name?', { name: entry.name }),
                                    body: t('The current release replaces the files of the application. Take a backup first if you changed them by hand.'),
                                    confirm: t('Update'),
                                    run: () => void s.call('op', 'marketplace.update'),
                                })
                            }
                        >
                            <RefreshCw /> {t('Update')}
                        </Button>
                    )}
                </div>
            )}
            {!entry && st.marketAppLoaded && <Hint className="mt-3">{t('The server did not say more about it: its marketplace could not be read.')}</Hint>}
        </Section>
    );
}
