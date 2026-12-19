import type { ComponentType } from 'react';

import { Access } from './access';
import { Aws } from './aws';
import { Cache } from './cache';
import { Deploy } from './deploy';
import { Domains } from './domains';
import { Environment } from './env';
import { Health, Php } from './health';
import { AppLogs, AppMetrics } from './mounted';
import { Analytics } from './analytics';
import { Octane } from './octane';
import { Traffic } from './traffic';
import { Wordpress } from './wordpress';
import { Optimizer } from './optimizer';
import { Overview } from './overview';
import { Previews } from './previews';
import { Routing } from './routing';
import { Sbom } from './sbom';
import { Scanner } from './scanner';
import { Serverless } from './serverless';
import { Shield } from './shield';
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
    php: Php,
    health: Health,
    sbom: Sbom,
    aws: Aws,
    serverless: Serverless,
    metrics: AppMetrics,
    logs: AppLogs,
    shield: Shield,
    scanner: Scanner,
    optimizer: Optimizer,
    analytics: Analytics,
    traffic: Traffic,
    wordpress: Wordpress,
};
