# cipi/connectors

The infrastructure connectors of [Cipi](https://cipi.sh): Cloudflare, DigitalOcean, Hetzner, AWS, Google Cloud, Azure, OVHcloud, Vultr, Akamai, Scaleway, Contabo, UpCloud, Webdock, Mario, Porkbun, Gandi, Namecheap, Johnny, Backblaze B2, Wasabi, Postmark, Mailgun, Resend, Brevo, Newsletter, Boogle, Oh Dear, Better Stack, Sentry, Datadog, IndieStats, Aikido, Hackly and Hub.

One definition per provider, used by both programs that show them:

- **[cipi/gui](https://github.com/cipi-sh/gui)** — Infrastructure and Integrations pages of the web panel;
- **[Cipi Desktop](https://github.com/cipi-sh/desktop)** — the same pages on the Mac, through `bin/cipi-connectors`.

A connector *describes*: the fields of an account, how to check it, and the tabs of its page — `Section`s of `Column`s with row `Action`s, toolbar forms of `Field`s, and the `Outcome` of what it runs. The program that hosts it draws and runs them.

## What a host gives the connectors

`Cipi\Connectors\Context` is all they read from the program around them:

```php
Cipi\Connectors\Context::use(
    servers: fn (): array => ['mozart' => '203.0.113.10'],        // DNS records may point at a server by name
    connected: fn (): array => ['cloudflare', 'hetzner'],          // the connectors with an account
    clients: fn (string $connector): array => [/* API clients */], // e.g. every Cloudflare account, to publish DNS
);
```

cipi/gui sets it from its database in its service provider.

## The host for programs that are not Laravel

`bin/cipi-connectors` reads one JSON request a line on standard input and answers one line on standard output. Every request carries the credentials it needs: the host keeps nothing on disk.

```bash
composer install --no-dev
echo '{"id":1,"method":"catalog"}' | bin/cipi-connectors
```

| Method | Params | Result |
|---|---|---|
| `catalog` | — | every connector: label, group, icon, docs, the fields of an account |
| `context` | `servers` (name → ip), `accounts` (connector → list of credentials) | how many of each |
| `verify` | `connector`, `credentials` | the account's status line (`ok · who`) |
| `sections` | `connector` | the tabs: columns, row actions, toolbar forms, filters, child tabs |
| `list` | `connector`, `credentials`, `section`, `context` | `rows` (id, drawn cells, applicable actions, raw row) or `info` |
| `options` | … `action`, `toolbar`, `field` | the options of a field whose list comes from the provider |
| `run` | … `action`, `toolbar`, `row`, `input` | an outcome (`message`, `title`, `data`, `poll`) or `opens` + `scope` for a child tab |
| `poll` | `connector`, `credentials`, `token` | the outcome of work the provider runs in the background |

Errors are `{"error": {"message": "...", "kind": "connector" | "request" | "unexpected"}}` — `connector` is the provider's own answer, to show as is.

## Tests

`php tests/standalone-infrastructure.php` (in cipi/gui) checks every connector and the host against canned answers, without `vendor/`.

## License

MIT.
