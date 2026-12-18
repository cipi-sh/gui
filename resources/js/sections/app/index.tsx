import type { ComponentType } from 'react';

import { Access } from './access';
import { Cache } from './cache';
import { Deploy } from './deploy';
import { Domains } from './domains';
import { Environment } from './env';
import { Octane } from './octane';
import { Overview } from './overview';
import { Previews } from './previews';
import { Routing } from './routing';
import { Artisan, AuthJson, Commands } from './tools';
import type { SectionProps } from './types';
import { Yml } from './yml';

/** The sections of an app's page, by the name of their tab. */
export const SECTIONS: Record<string, ComponentType<SectionProps>> = {
    overview: Overview,
    domains: Domains,
    routing: Routing,
    cache: Cache,
    octane: Octane,
    deploy: Deploy,
    previews: Previews,
    yml: Yml,
    env: Environment,
    authjson: AuthJson,
    artisan: Artisan,
    run: Commands,
    access: Access,
};
