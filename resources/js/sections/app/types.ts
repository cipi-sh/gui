import type { Screen } from '@/hooks/use-screen';
import type { useConfirm } from '@/components/confirm';

/** The app's screen as its sections read it: a large state, read by name. */
export type AppScreen = Screen<Record<string, any>, Record<string, any>>;
export type Ask = ReturnType<typeof useConfirm>['ask'];
export type SectionProps = { s: AppScreen; ask: Ask };
