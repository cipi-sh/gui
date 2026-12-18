import { LogViewer } from '@/components/log-viewer';
import { Metrics } from '@/components/metrics';
import { Skeleton } from '@/components/ui/skeleton';
import { MountScreen } from '@/hooks/use-screen';

import type { SectionProps } from './types';

/** Metrics and logs: screens of their own, mounted from what the app's screen signed for them. */
export function AppMetrics({ s }: SectionProps) {
    return (
        <MountScreen token={s.children.metrics} fallback={<Skeleton className="h-64 w-full" />}>
            {(metrics) => <Metrics s={metrics} />}
        </MountScreen>
    );
}

export function AppLogs({ s }: SectionProps) {
    return (
        <MountScreen token={s.children['log-viewer']} fallback={<Skeleton className="h-64 w-full" />}>
            {(logs) => <LogViewer s={logs} />}
        </MountScreen>
    );
}
