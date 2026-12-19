<?php

/**
 * Demo: AWS and Lambda for the apps of a server (`cipi aws`, `cipi serverless`).
 * Invented data. fra1 is on EC2 with both set up, nyc1 is on EC2 with neither
 * (the setup steps), staging is not on EC2.
 */
function demoAwsSeed(string $profile): array
{
    return match ($profile) {
        'fra1' => ['ec2' => true, 'installed' => true, 'guard' => true, 'installed_at' => time() - 86400 * 41, 'sls' => true, 'sls_at' => time() - 86400 * 12, 'nat' => 'instance'],
        'staging' => ['ec2' => false, 'installed' => false, 'guard' => false, 'installed_at' => null, 'sls' => false, 'sls_at' => null, 'nat' => 'instance'],
        default => ['ec2' => true, 'installed' => false, 'guard' => false, 'installed_at' => null, 'sls' => false, 'sls_at' => null, 'nat' => 'instance'],
    };
}

function demoAwsStatus(array $a, array $s): array
{
    $apps = array_keys($s['apps'] ?? []);
    $rows = [];
    if ($a['installed']) {
        foreach (array_slice($apps, 0, 3) as $i => $app) {
            $rows[] = [
                'app' => $app,
                'mail' => $i < 2 ? "{$app}.example.com" : null, 'mail_attached' => $i === 0,
                'bucket' => $i !== 1 ? "cipi-{$app}-files-eu" : null, 'storage_attached' => true,
                'database' => $i === 0 ? 'cipi-shared-db' : null, 'database_attached' => true,
                'cache' => $i === 0 ? 'cipi-shared-cache' : null, 'cache_attached' => false,
                'queues' => $i === 2 ? ["{$app}-cipi-default", "{$app}-cipi-mail"] : null, 'queues_attached' => true,
            ];
        }
    }

    return [
        'installed' => $a['installed'], 'ec2' => $a['ec2'],
        'account' => $a['ec2'] ? '123456789012' : null, 'region' => $a['ec2'] ? 'eu-central-1' : null,
        'role' => $a['installed'] ? 'cipi-server' : null, 'installed_at' => $a['installed_at'], 'guard' => $a['guard'],
        'boundary_policy' => 'cipi-app-boundary', 'suggested_role' => 'cipi-server',
        'apps' => $rows,
        'instances' => $a['installed'] ? [
            ['id' => 'cipi-shared-db', 'kind' => 'database', 'engine' => 'mariadb', 'version' => '11.4', 'class' => 'db.t4g.small', 'shared' => true, 'status' => 'available', 'apps' => array_slice($apps, 0, 1)],
            ['id' => 'cipi-shared-cache', 'kind' => 'cache', 'engine' => 'valkey', 'version' => '8.0', 'class' => 'cache.t4g.micro', 'shared' => true, 'status' => 'available', 'apps' => array_slice($apps, 0, 1)],
        ] : [],
        'network' => $a['installed'] ? ['vpc' => 'vpc-0a1b2c3d4e5f67890', 'cidrs' => ['172.31.200.0/26', '172.31.200.64/26'], 'sg' => 'sg-0f1e2d3c4b5a69788'] : null,
    ];
}

function demoAwsPolicy(): array
{
    $doc = fn (array $statements) => ['Version' => '2012-10-17', 'Statement' => $statements];

    return [
        'account' => '123456789012', 'region' => 'eu-central-1',
        'boundary_name' => 'cipi-app-boundary', 'role_name' => 'cipi-server',
        'boundary_policy' => $doc([
            ['Sid' => 'SesSend', 'Effect' => 'Allow', 'Action' => ['ses:SendEmail', 'ses:SendRawEmail'], 'Resource' => '*'],
            ['Sid' => 'OwnBucket', 'Effect' => 'Allow', 'Action' => ['s3:GetObject', 's3:PutObject', 's3:DeleteObject', 's3:ListBucket'], 'Resource' => ['arn:aws:s3:::cipi-${aws:username}-*', 'arn:aws:s3:::cipi-${aws:username}-*/*']],
        ]),
        'server_policy' => $doc([
            ['Sid' => 'UsersUnderCipi', 'Effect' => 'Allow', 'Action' => ['iam:CreateUser', 'iam:PutUserPolicy', 'iam:CreateAccessKey'], 'Resource' => 'arn:aws:iam::123456789012:user/cipi/*', 'Condition' => ['StringEquals' => ['iam:PermissionsBoundary' => 'arn:aws:iam::123456789012:policy/cipi-app-boundary']]],
            ['Sid' => 'SesIdentities', 'Effect' => 'Allow', 'Action' => ['ses:CreateEmailIdentity', 'ses:GetEmailIdentity'], 'Resource' => '*'],
        ]),
        'server_lambda_policy_name' => 'cipi-server-lambda',
        'server_lambda_policy' => $doc([
            ['Sid' => 'FunctionsUnderCipi', 'Effect' => 'Allow', 'Action' => ['lambda:CreateFunction', 'lambda:UpdateFunctionCode', 'lambda:PublishVersion'], 'Resource' => 'arn:aws:lambda:eu-central-1:123456789012:function:cipi-*'],
        ]),
        'server_data_policy_name' => 'cipi-server-data',
        'server_data_policy' => $doc([
            ['Sid' => 'InstancesNamedCipi', 'Effect' => 'Allow', 'Action' => ['rds:CreateDBInstance', 'rds:DescribeDBInstances', 'elasticache:CreateReplicationGroup'], 'Resource' => '*', 'Condition' => ['StringLike' => ['aws:ResourceTag/Name' => 'cipi-*']]],
        ]),
    ];
}

function demoServerlessStatus(array $a, array $s): array
{
    $apps = array_keys($s['apps'] ?? []);

    return [
        'setup' => $a['sls'], 'nat' => $a['nat'],
        'vpc' => $a['sls'] ? 'vpc-0a1b2c3d4e5f67890' : null, 'subnet' => $a['sls'] ? 'subnet-0123456789abcdef0' : null, 'cidr' => $a['sls'] ? '172.31.201.0/26' : null,
        'private_ip' => $a['sls'] ? '172.31.14.72' : null, 'bucket' => $a['sls'] ? 'cipi-fra1-prod-lambda-packages' : null,
        'proxy' => $a['sls'], 'ports' => $a['sls'] ? [3306, 6379, 587] : [], 'setup_at' => $a['sls_at'],
        'apps' => $a['sls'] ? [
            ['app' => $apps[0] ?? 'shop', 'mode' => 'offload', 'version' => '14', 'routes' => ['/api/reports/*', '/exports/*'], 'live' => false],
            ['app' => $apps[1] ?? 'shopapi', 'mode' => 'primary', 'version' => '6', 'routes' => [], 'live' => true],
        ] : [],
    ];
}

/** @return array{0: int, 1: array}|null */
function demoAwsRoute(string $method, string $route, array $body, array &$s, array &$state, string $profile): ?array
{
    if (! preg_match('#^/(aws|serverless)(/[a-z]+)?$#', $route, $m)) {
        return null;
    }
    $s['aws'] ??= demoAwsSeed($profile);
    $a = &$s['aws'];
    [$what, $sub] = [$m[1], $m[2] ?? ''];

    if ($what === 'aws') {
        if ($method === 'GET' && $sub === '') {
            return [200, ['data' => demoAwsStatus($a, $s)]];
        }
        if ($method === 'GET' && $sub === '/policy') {
            return $a['ec2'] ? [200, ['data' => demoAwsPolicy()]] : [409, ['error' => 'This server is not an EC2 instance']];
        }
        if ($method === 'POST' && $sub === '/install') {
            return $a['ec2'] ? [202, dispatchJob($state, $profile, 'aws-install', [])] : [409, ['error' => 'This server is not an EC2 instance']];
        }

        return null;
    }
    if ($method === 'GET' && $sub === '') {
        return $a['installed'] || ! $a['ec2'] ? [200, ['data' => demoServerlessStatus($a, $s)]] : [409, ['error' => 'AWS is not set up on this server yet (cipi aws install).']];
    }
    if ($method === 'POST' && $sub === '/setup') {
        $nat = in_array($body['nat'] ?? null, ['instance', 'gateway'], true) ? $body['nat'] : $a['nat'];

        return $a['installed'] ? [202, dispatchJob($state, $profile, 'serverless-setup', ['nat' => $nat])] : [409, ['error' => 'AWS is not set up on this server yet (cipi aws install).']];
    }

    return null;
}
