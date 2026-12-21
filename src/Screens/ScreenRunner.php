<?php

namespace CipiGui\Screens;

use CipiGui\Screens\Attributes\Locked;
use CipiGui\Screens\Attributes\On;
use CipiGui\Screens\Attributes\Title;
use CipiGui\Screens\Attributes\Url;
use CipiGui\Services\Access;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\ValidationException;

/**
 * Opens a screen, and runs an action on one.
 *
 * A screen lives for one request. Between two, its state — its public
 * properties — is with the browser, signed: an HMAC over the screen's name,
 * the state and the user it was made for. What comes back without that
 * signature is refused, so a property the page shows cannot be rewritten into
 * something the server never set; a property marked #[Locked] cannot be
 * written by the page at all (a server's id, an app's name: what the access
 * checks were made on).
 *
 * What the page may call is a public method the screen itself declares. Not
 * mount(), not the hooks (boot, hydrate, updated…), nothing of {@see Screen}.
 */
final class ScreenRunner
{
    /** Never called from the page, whatever the screen declares. */
    private const HOOKS = ['mount', 'boot', 'booted', 'hydrate', 'dehydrate', 'render', 'updated', 'updating', 'rendering', 'rendered'];

    private const HOOK_PREFIXES = ['updated', 'updating', 'hydrate', 'dehydrate', 'boot', 'mount'];

    /** @var array<class-string, array<string, mixed>> */
    private static array $meta = [];

    // ── opening ──

    /**
     * Open a screen: mount it with the values the server chose, read from the
     * address what it keeps there, and say what its page shows.
     *
     * @param  array<string, mixed>  $params  mount()'s, by name
     * @param  array<string, mixed>  $query   the address's query
     * @return array<string, mixed>
     */
    public static function open(string $name, array $params = [], array $query = []): array
    {
        $screen = self::make($name);
        self::hook($screen, 'boot');
        // What is kept in the address is read before mount(), as mount() expects.
        foreach (self::meta($screen)['url'] as $prop => $url) {
            $value = $query[$url['as']] ?? null;
            if (is_scalar($value) && $url['server']) {
                // A server: its UUID in the address, its number in the screen (an unknown one: none).
                self::assign($screen, $prop, \CipiGui\Support\PublicId::serverId($value) ?? $url['except']);
            } elseif (is_scalar($value)) {
                self::assign($screen, $prop, $value);
            } elseif (is_array($value) && is_array($screen->{$prop} ?? null)) {
                // A map kept in the address (scope[zone]=…): names to texts, one level, a handful of them.
                $map = [];
                foreach (array_slice($value, 0, 20, true) as $key => $item) {
                    if (is_scalar($item) && strlen((string) $key) <= 64) {
                        $map[(string) $key] = (string) $item;
                    }
                }
                self::assign($screen, $prop, $map);
            }
        }
        if (method_exists($screen, 'mount')) {
            app()->call([$screen, 'mount'], $params);
        }
        self::hook($screen, 'booted');

        return self::answer($name, $screen);
    }

    /**
     * Run an action.
     *
     * @param  array<string, mixed>  $updates  property (or path.into.one) => value, set before the call
     * @param  array{method: string, params?: list<mixed>}|null  $call
     * @return array<string, mixed>
     */
    public static function act(string $snapshot, array $updates = [], ?array $call = null): array
    {
        [$name, $screen] = self::hydrate($snapshot);
        $download = null;

        try {
            foreach ($updates as $path => $value) {
                self::update($screen, (string) $path, $value);
            }
            if ($call !== null) {
                $method = self::action($screen, (string) ($call['method'] ?? ''));
                if ($method !== null) {
                    $download = self::download($screen->{$method}(...self::arguments($screen, $method, array_values((array) ($call['params'] ?? [])))));
                }
            }
        } catch (ValidationException $e) {
            // What did not pass stops the action; the page shows why.
            $screen->setErrorBag(new MessageBag(array_merge($screen->getErrorBag()->toArray(), $e->errors())));
        }

        return self::answer($name, $screen) + ($download !== null ? ['download' => $download] : []);
    }

    /**
     * An action that answers with a file (a report, an export): its name, its
     * type and its bytes go back with the state, and the page saves it. For
     * files a screen builds in memory — never a path on the disk.
     *
     * @return array{name: string, type: string, content: string}|null
     */
    private static function download(mixed $returned): ?array
    {
        if (! $returned instanceof \Symfony\Component\HttpFoundation\StreamedResponse) {
            return null;
        }
        ob_start();
        try {
            $returned->sendContent();
        } finally {
            $content = (string) ob_get_clean();
        }
        $disposition = (string) $returned->headers->get('Content-Disposition', '');
        $name = preg_match('/filename="?([^";]+)"?/', $disposition, $m) === 1 ? basename($m[1]) : 'download';

        return [
            'name' => $name,
            'type' => (string) $returned->headers->get('Content-Type', 'application/octet-stream'),
            'content' => base64_encode($content),
        ];
    }

    /**
     * The screen a signed state is of, as it was when the state was signed.
     *
     * @return array{0: string, 1: Screen}
     */
    public static function hydrate(string $snapshot): array
    {
        $memo = self::verify($snapshot);
        $name = (string) $memo['n'];
        $screen = self::make($name);
        self::hook($screen, 'boot');
        foreach ((array) $memo['s'] as $prop => $value) {
            self::assign($screen, (string) $prop, $value, trusted: true);
        }
        $screen->setErrorBag((array) ($memo['e'] ?? []));
        self::hook($screen, 'hydrate');
        self::hook($screen, 'booted');

        return [$name, $screen];
    }

    /**
     * What mounts a screen inside another's page: its name and the values it
     * is opened with, signed. The page hands it back; it cannot make one.
     *
     * @param  array<string, mixed>  $params
     */
    public static function mountToken(string $screen, array $params = []): string
    {
        Screens::classOf($screen);

        return self::sign(['mount' => $screen, 'p' => $params, 'u' => self::user()]);
    }

    /** @return array<string, mixed> */
    public static function openToken(string $token, array $query = []): array
    {
        $memo = self::unsign($token);
        if (! isset($memo['mount']) || ($memo['u'] ?? null) !== self::user()) {
            throw ScreenException::badState();
        }

        return self::open((string) $memo['mount'], (array) ($memo['p'] ?? []), $query);
    }

    // ── a screen and what it declares ──

    private static function make(string $name): Screen
    {
        $class = Screens::classOf($name);
        if (Screens::adminOnly($name) && ! Access::isAdmin(auth()->user())) {
            abort(403, 'Only admins can open this page.');
        }

        return app()->make($class);
    }

    private static function hook(Screen $screen, string $name): void
    {
        if (method_exists($screen, $name)) {
            app()->call([$screen, $name]);
        }
        // A trait's own: bootManagesSync(), hydrateManagesSync().
        foreach (class_uses_recursive($screen) as $trait) {
            $own = $name.class_basename($trait);
            if (method_exists($screen, $own)) {
                app()->call([$screen, $own]);
            }
        }
    }

    /**
     * @return array{props: array<string, \ReflectionProperty>, locked: list<string>, url: array<string, array{as: string, except: mixed, server: bool}>, listeners: array<string, string>, title: ?string}
     */
    private static function meta(Screen $screen): array
    {
        $class = $screen::class;
        if (isset(self::$meta[$class])) {
            return self::$meta[$class];
        }
        $props = []; $locked = []; $url = []; $listeners = [];
        $ref = new \ReflectionClass($class);
        foreach ($ref->getProperties(\ReflectionProperty::IS_PUBLIC) as $p) {
            if ($p->isStatic() || $p->getDeclaringClass()->getName() === Screen::class) {
                continue;
            }
            $props[$p->getName()] = $p;
            if ($p->getAttributes(Locked::class) !== []) {
                $locked[] = $p->getName();
            }
            foreach ($p->getAttributes(Url::class) as $a) {
                $u = $a->newInstance();
                $url[$p->getName()] = ['as' => $u->as ?? $p->getName(), 'except' => $u->except, 'server' => $u->server];
            }
        }
        foreach ($ref->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
            foreach ($m->getAttributes(On::class) as $a) {
                $listeners[$a->newInstance()->event] = $m->getName();
            }
        }
        $title = ($ref->getAttributes(Title::class)[0] ?? null)?->newInstance()->title;

        return self::$meta[$class] = compact('props', 'locked', 'url', 'listeners', 'title');
    }

    /**
     * @param  array<string, array{as: string, except: mixed, server: bool}>  $url
     * @param  array<string, mixed>  $state
     * @return array<string, string>
     */
    private static function urlValues(array $url, array $state): array
    {
        $out = [];
        foreach ($url as $prop => $u) {
            $value = $state[$prop] ?? null;
            if ($u['server'] && is_scalar($value) && (string) $value !== (string) $u['except'] && (int) $value > 0) {
                $out[$prop] = (string) (\CipiGui\Support\PublicId::server((int) $value) ?? $value);
            }
        }

        return $out;
    }

    /** The state: every public property, by name. @return array<string, mixed> */
    public static function stateOf(Screen $screen): array
    {
        $state = [];
        foreach (self::meta($screen)['props'] as $name => $prop) {
            $state[$name] = $prop->isInitialized($screen) ? $prop->getValue($screen) : null;
        }

        return $state;
    }

    /** The public method the page asks for, if it is one the page may call. */
    private static function action(Screen $screen, string $method): ?string
    {
        if ($method === '' || $method === '$refresh') {
            return null;
        }
        $lower = strtolower($method);
        $isHook = in_array($lower, self::HOOKS, true);
        foreach (self::HOOK_PREFIXES as $prefix) {
            // updatedAuditDays() is a hook; "update" or "mounted" are not.
            $isHook = $isHook || (str_starts_with($lower, $prefix) && strlen($method) > strlen($prefix) && ctype_upper($method[strlen($prefix)]));
        }
        if ($isHook || str_starts_with($method, '__') || ! preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $method) || ! method_exists($screen, $method)) {
            throw ScreenException::notAnAction($method);
        }
        $ref = new \ReflectionMethod($screen, $method);
        if (! $ref->isPublic() || $ref->isStatic() || $ref->isAbstract() || $ref->getDeclaringClass()->getName() === Screen::class) {
            throw ScreenException::notAnAction($method);
        }

        return $ref->getName();
    }

    /**
     * The arguments of an action: what the page sent, in order, with the
     * panel's own services put where the method asks for one — a
     * TwoFactorService, never something the page could send. A method that
     * wants any other object is not for the page: it is a helper of the
     * screen's own, and calling it is refused.
     *
     * @param  list<mixed>  $sent
     * @return list<mixed>
     */
    private static function arguments(Screen $screen, string $method, array $sent): array
    {
        $out = [];
        foreach ((new \ReflectionMethod($screen, $method))->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof \ReflectionNamedType && ! $type->isBuiltin()) {
                if (! str_starts_with($type->getName(), 'CipiGui\\Services\\')) {
                    throw ScreenException::notAnAction($method);
                }
                $out[] = app($type->getName());

                continue;
            }
            if ($parameter->isVariadic()) {
                array_push($out, ...$sent);
                $sent = [];

                break;
            }
            if ($sent === []) {
                break; // the rest are the method's defaults — or, when it has none, PHP says what is missing
            }
            $out[] = self::argument($parameter, array_shift($sent));
        }

        return $out;
    }

    /**
     * An argument as the method declares it. An empty text reaches PHP as
     * null (the framework trims and empties what a request carries): for a
     * parameter that is not nullable, that is its default, or the empty value
     * of its type — `openBackupForm('')` is a call with an empty name, not
     * one with nothing.
     */
    private static function argument(\ReflectionParameter $parameter, mixed $value): mixed
    {
        $type = $parameter->getType();
        if ($value !== null || ! $type instanceof \ReflectionNamedType || $type->allowsNull()) {
            return $value;
        }
        if ($parameter->isDefaultValueAvailable()) {
            return $parameter->getDefaultValue();
        }

        return match ($type->getName()) {
            'string' => '',
            'int' => 0,
            'float' => 0.0,
            'bool' => false,
            'array' => [],
            default => $value,
        };
    }

    // ── state in, state out ──

    /** Set a property from the page: one that exists, is not locked, to a value of its kind. */
    private static function update(Screen $screen, string $path, mixed $value): void
    {
        [$prop, $rest] = array_pad(explode('.', $path, 2), 2, null);
        $meta = self::meta($screen);
        if (! isset($meta['props'][$prop]) || in_array($prop, $meta['locked'], true)) {
            throw ScreenException::badState();
        }
        self::hook($screen, 'updating'.ucfirst($prop));
        if ($rest === null) {
            self::assign($screen, $prop, $value);
        } else {
            $current = $screen->{$prop};
            if (! is_array($current)) {
                throw ScreenException::badState();
            }
            data_set($current, $rest, $value);
            $screen->{$prop} = $current;
        }
        // updatedTab($value), then updated($name, $value), as the screens expect.
        $hook = 'updated'.str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $prop)));
        if (method_exists($screen, $hook)) {
            $screen->{$hook}($rest === null ? $screen->{$prop} : $value, $rest);
        }
        if (method_exists($screen, 'updated')) {
            $screen->updated($path, $value);
        }
    }

    /** Give a property a value of the kind it declares; what cannot be one is refused. */
    private static function assign(Screen $screen, string $prop, mixed $value, bool $trusted = false): void
    {
        $ref = self::meta($screen)['props'][$prop] ?? null;
        if ($ref === null) {
            if ($trusted) {
                return; // a property an older page still carries
            }
            throw ScreenException::badState();
        }
        $type = $ref->getType();
        if ($type instanceof \ReflectionNamedType) {
            $kind = $type->getName();
            $empty = ['string' => '', 'int' => 0, 'float' => 0.0, 'bool' => false, 'array' => []];
            if ($value === null || ($value === '' && $kind !== 'string')) {
                // Nothing, or a number field left empty.
                $value = $type->allowsNull() ? null : ($empty[$kind] ?? null);
            } else {
                $value = match ($kind) {
                    'string' => is_scalar($value) ? (string) $value : throw ScreenException::badState(),
                    'int' => is_numeric($value) || is_bool($value) ? (int) $value : throw ScreenException::badState(),
                    'float' => is_numeric($value) ? (float) $value : throw ScreenException::badState(),
                    'bool' => is_bool($value) ? $value : in_array($value, [1, '1', 'true', 'on'], true),
                    'array' => is_array($value) ? $value : throw ScreenException::badState(),
                    default => $value,
                };
            }
        }
        $screen->{$prop} = $value;
    }

    /**
     * What goes back to the page: the state and its signature, what to show,
     * what happened.
     *
     * @return array<string, mixed>
     */
    private static function answer(string $name, Screen $screen): array
    {
        $view = $screen->render();
        // A screen that runs jobs says what its overlay shows of the one it follows.
        if (method_exists($screen, 'jobView')) {
            $view->data['job'] = $screen->jobView();
        }
        $state = self::stateOf($screen);
        $errors = $screen->getErrorBag()->toArray();
        $meta = self::meta($screen);

        return [
            'name' => $name,
            'page' => $view->name,
            'title' => $view->title ?? $meta['title'],
            'state' => (object) $state,
            'data' => (object) self::plain($view->data),
            'errors' => (object) array_map(fn (array $m) => $m[0] ?? '', $errors),
            'locked' => $meta['locked'],
            'url' => (object) $meta['url'],
            // What the address shows of a property that is not its value: a server's UUID for its number.
            'urlValues' => (object) self::urlValues($meta['url'], $state),
            'listeners' => (object) $meta['listeners'],
            'children' => (object) $screen->pullScreenChildren(),
            'events' => array_map(fn (array $e) => ['name' => $e['name'], 'params' => (object) self::plain($e['params'])], $screen->pullScreenEvents()),
            'redirect' => $screen->pullScreenRedirect(),
            'snapshot' => self::sign(['n' => $name, 's' => $state, 'e' => $errors, 'u' => self::user()]),
        ];
    }

    /** What render() gave, as values a page can read: no object goes out as it is. */
    public static function plain(mixed $value): mixed
    {
        return match (true) {
            is_array($value) => array_map(self::plain(...), $value),
            $value === null, is_scalar($value) => $value,
            $value instanceof \DateTimeInterface => $value->format(DATE_ATOM),
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \UnitEnum => $value->name,
            // A record is never sent whole: a screen says which of its values a page reads.
            // (An account, a server's token, an invite's link: none leaves by oversight.)
            $value instanceof \Illuminate\Database\Eloquent\Model, $value instanceof \Illuminate\Contracts\Auth\Authenticatable => null,
            $value instanceof Arrayable => self::plain($value->toArray()),
            $value instanceof \JsonSerializable => self::plain($value->jsonSerialize()),
            $value instanceof \Stringable => (string) $value,
            // A closure, a service, anything else: it was for the server's own use.
            default => null,
        };
    }

    // ── the signature ──

    private static function user(): string
    {
        return (string) (auth()->id() ?? '');
    }

    private static function key(): string
    {
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $key = (string) base64_decode(substr($key, 7));
        }
        if ($key === '') {
            throw new \RuntimeException('The application has no key (APP_KEY): the panel cannot sign what it sends.');
        }

        return hash_hmac('sha256', 'cipi-gui.screen', $key, true);
    }

    /** @param  array<string, mixed>  $payload */
    private static function sign(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        $body = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');

        return $body.'.'.hash_hmac('sha256', $body, self::key());
    }

    /** @return array<string, mixed> */
    private static function unsign(string $signed): array
    {
        [$body, $mac] = array_pad(explode('.', $signed, 2), 2, '');
        if ($body === '' || ! hash_equals(hash_hmac('sha256', $body, self::key()), $mac)) {
            throw ScreenException::badState();
        }
        $payload = json_decode((string) base64_decode(strtr($body, '-_', '+/')), true);
        if (! is_array($payload)) {
            throw ScreenException::badState();
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    private static function verify(string $snapshot): array
    {
        $memo = self::unsign($snapshot);
        // A state made for someone else — a session that changed hands — is not taken.
        if (! isset($memo['n'], $memo['s']) || ($memo['u'] ?? null) !== self::user()) {
            throw ScreenException::badState();
        }

        return $memo;
    }
}
