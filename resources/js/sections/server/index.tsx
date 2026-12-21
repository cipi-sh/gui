import type { ComponentType } from 'react';

import { ApiAccess, Ssh } from './access';
import { Audit } from './audit';
import { Backups } from './backups';
import { ServerBalancers } from './balancers';
import { Certificates } from './certificates';
import { Aws, Lambda } from './cloud';
import { Disk } from './disk';
import { ServerDocker } from './docker';
import { Domain } from './domain';
import { Engines } from './engines';
import { ServerMailer } from './mailer';
import { Firewall, Notifications, ServerMetrics } from './mounted';
import { Node } from './node';
import { Overview } from './overview';
import { Php } from './php';
import { ServerEncryption, ServerScanner, ServerShield } from './security';
import { Services } from './services';
import { Packages, Search } from './stack';
import { ServerStorage } from './storage';
import { Sync } from './sync';
import { Updates } from './updates';
import { ServerAnalytics, ServerOptimizer, ServerTraffic, ServerWordpress } from './web';
import { ZeroTrust } from './zero-trust';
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
    ssh: Ssh,
    ip: ApiAccess,
    search: Search,
    packages: Packages,
    firewall: Firewall,
    metrics: ServerMetrics,
    notifications: Notifications,
    backups: Backups,
    domain: Domain,
    certificates: Certificates,
    updates: Updates,
    aws: Aws,
    serverless: Lambda,
    sync: Sync,
    zt: ZeroTrust,
    audit: Audit,
    shield: ServerShield,
    scanner: ServerScanner,
    encryption: ServerEncryption,
    traffic: ServerTraffic,
    analytics: ServerAnalytics,
    optimizer: ServerOptimizer,
    wordpress: ServerWordpress,
    docker: ServerDocker,
    balancers: ServerBalancers,
    mailer: ServerMailer,
    storage: ServerStorage,
};
