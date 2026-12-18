import type { ComponentType } from 'react';

import { Cache } from './cache';
import { Deploy } from './deploy';
import { Domains } from './domains';
import { Octane } from './octane';
import { Overview } from './overview';
import { Routing } from './routing';
import type { SectionProps } from './types';

/** The sections of an app's page, by the name of their tab. */
export const SECTIONS: Record<string, ComponentType<SectionProps>> = {
    overview: Overview,
    domains: Domains,
    routing: Routing,
    cache: Cache,
    octane: Octane,
    deploy: Deploy,
};
