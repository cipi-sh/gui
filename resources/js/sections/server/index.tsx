import type { ComponentType } from 'react';

import { Disk } from './disk';
import { Engines } from './engines';
import { Node } from './node';
import { Overview } from './overview';
import { Php } from './php';
import { Services } from './services';
import { Health, Monitor } from './status';
import type { SectionProps } from './types';

/** The sections of a server's page, by the name of their tab. */
export const SECTIONS: Record<string, ComponentType<SectionProps>> = {
    overview: Overview,
    disk: Disk,
    php: Php,
    node: Node,
    engines: Engines,
    services: Services,
    health: Health,
    monitor: Monitor,
};
