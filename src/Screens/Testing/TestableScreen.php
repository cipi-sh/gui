<?php

namespace CipiGui\Screens\Testing;

use CipiGui\Screens\ScreenRunner;
use CipiGui\Screens\Screens;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * A screen in a test: opened, acted on as its page would, and looked at.
 *
 *     Screens::test(Apps::class)->set('q', 'shop')->call('search')->assertSet('q', 'shop');
 *
 * Every step goes through {@see ScreenRunner} — the signed state out and back
 * in — so a test does what a browser does, and nothing a browser could not.
 *
 * What a page shows is the screen's data and state, not HTML: assertSee()
 * looks for a text in what the page is given (state, data, messages, what
 * was dispatched), which is where a text the server made has to be. A label
 * the page writes itself is the page's.
 */
final class TestableScreen
{
    /** @var array<string, mixed> the last answer */
    private array $answer;

    /** @var list<array{name: string, params: array<string, mixed>}> everything dispatched so far */
    private array $events = [];

    private ?string $redirect = null;

    /** What the last step answered: 200, or the status of the refusal it ended in (403, 419…), as a browser gets it. */
    private int $status = 200;

    /** Why the last step was refused, until the test has looked at it (assertStatus, assertForbidden). */
    private ?string $refused = null;

    /** @param  array<string, mixed>  $params  @param  array<string, mixed>  $query */
    public function __construct(private string $name, array $params = [], array $query = [])
    {
        // Opened as its page is: on a request whose address has the query (?server=… is read from it too).
        $request = request();
        $before = $request->query->all();
        $request->query->replace($query + $before);
        try {
            $this->take(ScreenRunner::open($name, $params, $query));
        } finally {
            $request->query->replace($before);
        }
    }

    /** @param  class-string|string  $screen  @param  array<string, mixed>  $params */
    public static function open(string $screen, array $params = [], array $query = []): self
    {
        return new self(isset(Screens::MAP[$screen]) ? $screen : Screens::nameOf($screen), $params, $query);
    }

    /** Open a screen on an address with this query: TestableScreen::query(['tab' => 'env'])->test(AppDetail::class, …). */
    public static function query(array $query): object
    {
        return new class($query)
        {
            public function __construct(private array $query) {}

            public function test(string $screen, array $params = []): TestableScreen
            {
                return TestableScreen::open($screen, $params, $this->query);
            }
        };
    }

    /** @param  array<string, mixed>  $answer */
    private function take(array $answer): void
    {
        // As the browser reads it: through JSON, so nothing but plain values is left.
        $this->answer = json_decode(json_encode($answer, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        foreach ($this->answer['events'] as $event) {
            $this->events[] = ['name' => $event['name'], 'params' => (array) $event['params']];
        }
        $this->redirect = $this->answer['redirect'] ?? $this->redirect;
    }

    // ── acting ──

    /** @param  string|array<string, mixed>  $name */
    public function set(string|array $name, mixed $value = null): static
    {
        return $this->step(fn () => ScreenRunner::act($this->answer['snapshot'], is_array($name) ? $name : [$name => $value]));
    }

    public function call(string $method, mixed ...$params): static
    {
        return $this->step(fn () => ScreenRunner::act($this->answer['snapshot'], [], ['method' => $method, 'params' => array_values($params)]));
    }

    /**
     * One request of the page. A refusal (abort(403), a state that was not
     * signed here…) is what the browser would get — a status, the page left
     * as it was — and assertForbidden() or assertStatus() reads it, as
     * Livewire's tests did. Any other exception is the test's.
     *
     * @param  \Closure(): array<string, mixed>  $request
     */
    private function unrefused(): void
    {
        Assert::assertNull($this->refused, "The last step was refused ({$this->refused}): assertStatus() or assertForbidden() first.");
    }

    private function step(\Closure $request): static
    {
        try {
            $this->take($request());
            $this->status = 200;
            $this->refused = null;
        } catch (HttpExceptionInterface $e) {
            $this->status = $e->getStatusCode();
            $this->refused = "{$this->status}: ".$e->getMessage();
        }

        return $this;
    }

    public function refresh(): static
    {
        return $this->call('$refresh');
    }

    /** What another screen said: the method that listens for it is called, as the page would. */
    public function dispatch(string $event, mixed ...$params): static
    {
        $method = $this->answer['listeners'][$event] ?? null;
        Assert::assertNotNull($method, "The screen '{$this->name}' does not listen for '{$event}'.");

        return $this->call($method, ...array_values($params));
    }

    // ── reading ──

    public function get(string $name): mixed
    {
        return Arr::get($this->answer['state'], $name);
    }

    public function __get(string $name): mixed
    {
        return $this->get($name);
    }

    /** What the page is given to show, or one value of it ("apps.0.name"). */
    public function data(?string $path = null): mixed
    {
        return $path === null ? $this->answer['data'] : Arr::get($this->answer['data'], $path);
    }

    /** What render() gave under a name — as viewData() read it from a view. */
    public function viewData(string $key): mixed
    {
        return $this->data($key);
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return (array) $this->answer['errors'];
    }

    /** The screen itself, as it stands now — to read what a method of it says. */
    public function instance(): \CipiGui\Screens\Screen
    {
        return ScreenRunner::hydrate($this->answer['snapshot'])[1];
    }

    /** Every text the page is given, as one string (there is no HTML: the page is made in the browser). */
    public function html(): string
    {
        return $this->haystack();
    }

    /** @return array<string, mixed> */
    public function answer(): array
    {
        return $this->answer;
    }

    public function snapshot(): string
    {
        return $this->answer['snapshot'];
    }

    /** Every text the page is given: state, data, messages, what was dispatched — one string to look into. */
    private function haystack(): string
    {
        $parts = [];
        $walk = function (mixed $value) use (&$walk, &$parts): void {
            if (is_array($value)) {
                foreach ($value as $key => $item) {
                    if (is_string($key)) {
                        $parts[] = $key;
                    }
                    $walk($item);
                }
            } elseif (is_bool($value)) {
                $parts[] = $value ? 'true' : 'false';
            } elseif ($value !== null) {
                $parts[] = (string) $value;
            }
        };
        $walk($this->answer['state']);
        $walk($this->answer['data']);
        $walk($this->answer['errors']);
        $walk($this->events);
        $walk([$this->answer['title'] ?? '']);

        return implode("\n", $parts);
    }

    // ── asserting ──

    public function assertSet(string $name, mixed $value, bool $strict = false): static
    {
        $this->unrefused();
        $actual = $this->get($name);
        if ($value instanceof \Closure) {
            Assert::assertTrue((bool) $value($actual), "Failed asserting that '{$name}' is as expected.");
        } elseif ($strict) {
            Assert::assertSame($value, $actual, "Failed asserting that '{$name}' is set.");
        } else {
            Assert::assertEquals($value, $actual, "Failed asserting that '{$name}' is set.");
        }

        return $this;
    }

    public function assertNotSet(string $name, mixed $value): static
    {
        $this->unrefused();
        Assert::assertNotEquals($value, $this->get($name), "Failed asserting that '{$name}' is not set to that.");

        return $this;
    }

    public function assertCount(string $name, int $count): static
    {
        $this->unrefused();
        Assert::assertCount($count, (array) $this->get($name), "Failed asserting the size of '{$name}'.");

        return $this;
    }

    public function assertData(string $path, mixed $value): static
    {
        $this->unrefused();
        $actual = $this->data($path);
        if ($value instanceof \Closure) {
            Assert::assertTrue((bool) $value($actual), "Failed asserting that the page's '{$path}' is as expected.");
        } else {
            Assert::assertEquals($value, $actual, "Failed asserting the page's '{$path}'.");
        }

        return $this;
    }

    /** @param  string|list<string>  $values */
    public function assertSee(string|array $values, bool $escape = true): static
    {
        $this->unrefused();
        $haystack = $this->haystack();
        foreach ((array) $values as $value) {
            Assert::assertStringContainsString((string) $value, $haystack, "The page is not given the text '{$value}'.");
        }

        return $this;
    }

    /**
     * Some item of the list the page is given at $path — in its data, or its
     * state when the data has none there — has these values:
     * assertListed('rows', ['app' => 'shop', 'server_id' => 2]).
     *
     * @param  array<string, mixed>  $values
     */
    public function assertListed(string $path, array $values): static
    {
        $this->unrefused();
        Assert::assertTrue($this->listed($path, $values), "The page's '{$path}' lists nothing with ".json_encode($values).'.');

        return $this;
    }

    /** @param  array<string, mixed>  $values */
    public function assertNotListed(string $path, array $values): static
    {
        $this->unrefused();
        Assert::assertFalse($this->listed($path, $values), "The page's '{$path}' lists something with ".json_encode($values).'.');

        return $this;
    }

    /** @param  array<string, mixed>  $values */
    private function listed(string $path, array $values): bool
    {
        $list = $this->data($path) ?? $this->get($path);
        Assert::assertIsArray($list, "The page is given no list at '{$path}'.");
        foreach ($list as $item) {
            if (is_array($item) && array_filter($values, fn ($v, $k) => Arr::get($item, $k) !== $v, ARRAY_FILTER_USE_BOTH) === []) {
                return true;
            }
        }

        return false;
    }

    /** @param  string|list<string>  $values */
    public function assertDontSee(string|array $values, bool $escape = true): static
    {
        $this->unrefused();
        $haystack = $this->haystack();
        foreach ((array) $values as $value) {
            Assert::assertStringNotContainsString((string) $value, $haystack, "The page is given the text '{$value}'.");
        }

        return $this;
    }

    /**
     * A text the page writes itself — a label, a heading, a hint — is in its
     * source, not in what it is given: this looks for it in the page the
     * screen is drawn by and every file of the panel that page imports.
     * It says the page can show it; when it is shown is the page's, and what
     * decides it is in the data (assertData, assertSet) — and in dev/smoke.
     *
     * @param  string|list<string>  $values
     */
    public function assertPageSays(string|array $values): static
    {
        $this->unrefused();
        $page = (string) ($this->answer['page'] ?? $this->name);
        $source = PageSource::of($page);
        foreach ((array) $values as $value) {
            Assert::assertStringContainsString((string) $value, $source, "The page {$page} does not write '{$value}'.");
        }

        return $this;
    }

    /** @param  list<string>  $values */
    public function assertSeeInOrder(array $values): static
    {
        $this->unrefused();
        $haystack = $this->haystack();
        $from = 0;
        foreach ($values as $value) {
            $at = strpos($haystack, (string) $value, $from);
            Assert::assertNotFalse($at, "The page is not given '{$value}' after what comes before it.");
            $from = $at + strlen((string) $value);
        }

        return $this;
    }

    /** @param  string|list<string|array<string, mixed>>|array<string, mixed>  $keys */
    public function assertHasErrors(string|array $keys = []): static
    {
        $this->unrefused();
        $errors = $this->errors();
        Assert::assertNotEmpty($errors, 'The screen has no errors.');
        foreach ((array) $keys as $key => $value) {
            // ['field'] and ['field' => 'rule'] both name the field: the message is the page's to show.
            $field = is_int($key) ? $value : $key;
            Assert::assertArrayHasKey((string) $field, $errors, "There is no error for '{$field}'.");
        }

        return $this;
    }

    /** @param  string|list<string>  $keys */
    public function assertHasNoErrors(string|array $keys = []): static
    {
        $this->unrefused();
        $errors = $this->errors();
        if ($keys === [] || $keys === '') {
            Assert::assertSame([], $errors, 'The screen has errors: '.json_encode($errors));
        }
        foreach ((array) $keys as $field) {
            Assert::assertArrayNotHasKey((string) $field, $errors, "There is an error for '{$field}'.");
        }

        return $this;
    }

    public function assertDispatched(string $event, mixed ...$params): static
    {
        $this->unrefused();
        Assert::assertTrue(self::matches($this->events, $event, $params), "'{$event}' was not dispatched".($params === [] ? '.' : ' with that.').' Dispatched: '.json_encode($this->events));

        return $this;
    }

    /**
     * @param  list<array{name: string, params: array<string, mixed>}>  $events
     * @param  array<int|string, mixed>  $params
     */
    private static function matches(array $events, string $event, array $params): bool
    {
        foreach ($events as $e) {
            if ($e['name'] !== $event) {
                continue;
            }
            if ($params === []) {
                return true;
            }
            if (count($params) === 1 && array_key_first($params) === 0 && $params[0] instanceof \Closure) {
                if ((bool) $params[0]($event, $e['params'])) {
                    return true;
                }

                continue;
            }
            $match = true;
            foreach ($params as $key => $value) {
                $match = $match && array_key_exists($key, $e['params']) && $e['params'][$key] == $value;
            }
            if ($match) {
                return true;
            }
        }

        return false;
    }

    /** Not dispatched by the last step — as Livewire checked it: an earlier step may have, and said so then. */
    public function assertNotDispatched(string $event, mixed ...$params): static
    {
        $this->unrefused();
        $last = array_map(fn (array $e) => ['name' => $e['name'], 'params' => (array) $e['params']], $this->answer['events']);
        Assert::assertFalse(self::matches($last, $event, $params), "'{$event}' was dispatched".($params === [] ? '.' : ' with that.'));

        return $this;
    }

    public function assertRedirect(?string $url = null): static
    {
        $this->unrefused();
        Assert::assertNotNull($this->redirect, 'The screen did not redirect.');
        if ($url !== null) {
            Assert::assertSame($url, $this->redirect);
        }

        return $this;
    }

    public function assertNoRedirect(): static
    {
        $this->unrefused();
        Assert::assertNull($this->redirect, 'The screen redirected to '.$this->redirect);

        return $this;
    }

    public function assertOk(): static
    {
        return $this->assertStatus(200);
    }

    public function assertStatus(int $status): static
    {
        Assert::assertSame($status, $this->status, "The last step answered {$this->status}.");
        $this->refused = null;

        return $this;
    }

    public function assertForbidden(): static
    {
        return $this->assertStatus(403);
    }
}
