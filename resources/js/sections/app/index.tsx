import type { ComponentType } from 'react';

import { Cache } from './cache';
import { Domains } from './domains';
import { Overview } from './overview';
import { Routing } from './routing';
import type { SectionProps } from './types';

/** The sections of an app's page, by the name of their tab. */
export const SECTIONS: Record<string, ComponentType<SectionProps>> = {
    overview: Overview,
    domains: Domains,
    routing: Routing,
    cache: Cache,
};
