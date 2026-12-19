<?php

namespace CipiGui\Screens;

use CipiGui\Screens\Attributes\Computed;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\ValidationException;

/**
 * A screen of the panel: its state, what it shows, what can be done on it.
 *
 * The page is React; the screen is what stands behind it on the server. Its
 * public properties are its state — they travel to the browser and come back
 * signed (see {@see ScreenRunner}); its public methods are what the page may
 * call; render() says what the page is given to show.
 *
 * The screens were Livewire components until 4.x, and this keeps the few
 * things they used of it — dispatch(), addError(), validate(), reset(),
 * redirect() — so that what each of them does, and refuses to do, is what it
 * was.
 */
abstract class Screen
{
    /** @var list<array{name: string, params: array<string, mixed>}> */
    private array $screenEvents = [];

    private ?MessageBag $screenErrors = null;

    private ?string $screenRedirect = null;

    /** @var array<string, mixed> */
    private array $screenComputed = [];

    /** @var array<string, string> name of a child screen => what mounts it, signed */
    private array $screenChildren = [];

    /** What the page is given to show. */
    abstract public function render(): ScreenView;

    /** What render() returns: the page's name and its data. */
    protected function view(string $name, array $data = []): ScreenView
    {
        return new ScreenView($name, $data);
    }

    /**
     * Tell the page — and the other screens on it — that something happened:
     * dispatch('notify', type: 'success', message: 'Saved').
     */
    public function dispatch(string $event, mixed ...$params): static
    {
        $this->screenEvents[] = ['name' => $event, 'params' => $params];

        return $this;
    }

    public function addError(string $key, string $message): MessageBag
    {
        return $this->getErrorBag()->add($key, $message);
    }

    public function getErrorBag(): MessageBag
    {
        return $this->screenErrors ??= new MessageBag;
    }

    public function setErrorBag(MessageBag|array $bag): void
    {
        $this->screenErrors = $bag instanceof MessageBag ? $bag : new MessageBag($bag);
    }

    /** @param  string|list<string>|null  $field */
    public function resetErrorBag(string|array|null $field = null): void
    {
        if ($field === null || $field === []) {
            $this->screenErrors = new MessageBag;

            return;
        }
        $keep = array_diff_key($this->getErrorBag()->toArray(), array_flip((array) $field));
        $this->screenErrors = new MessageBag($keep);
    }

    /** @param  string|list<string>|null  $field */
    public function resetValidation(string|array|null $field = null): void
    {
        $this->resetErrorBag($field);
    }

    /**
     * Check the state against rules. What does not pass stops the action: the
     * messages go to the page under each property's name.
     *
     * @return array<string, mixed>
     */
    public function validate(array $rules, array $messages = [], array $attributes = []): array
    {
        $validator = Validator::make($this->all(), $rules, $messages, $attributes);
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }
        // As Livewire did: what passed leaves no error behind — a field no longer checked (emptied, or not
        // asked for any more) included.
        $this->resetErrorBag();

        return $validator->validated();
    }

    /** The state: every public property, by name. @return array<string, mixed> */
    public function all(): array
    {
        return ScreenRunner::stateOf($this);
    }

    /** Put properties back to what they are when the screen is new. */
    public function reset(string|array ...$properties): void
    {
        $names = [];
        foreach ($properties as $p) {
            $names = array_merge($names, (array) $p);
        }
        $defaults = (new \ReflectionClass($this))->getDefaultProperties();
        $public = array_keys(ScreenRunner::stateOf($this));
        foreach ($names === [] ? $public : $names as $name) {
            if (in_array($name, $public, true) && array_key_exists($name, $defaults)) {
                $this->{$name} = $defaults[$name];
            }
        }
    }

    /** Send the browser elsewhere once the action is over. */
    public function redirect(string $url, bool $navigate = false): void
    {
        $this->screenRedirect = $url;
    }

    public function redirectRoute(string $name, array $parameters = [], bool $absolute = true, bool $navigate = false): void
    {
        $this->screenRedirect = route($name, $parameters, $absolute);
    }

    /**
     * What mounts another screen inside this one's page — its name and the
     * values it is opened with, chosen here and signed: the page hands it
     * back, it cannot write its own.
     */
    protected function child(string $screen, array $params = [], ?string $key = null): string
    {
        return $this->screenChildren[$key ?? $screen] = ScreenRunner::mountToken($screen, $params);
    }

    /** A method marked #[Computed] is read as a property, once for a request. */
    public function __get(string $name): mixed
    {
        if (array_key_exists($name, $this->screenComputed)) {
            return $this->screenComputed[$name];
        }
        if (method_exists($this, $name)) {
            $method = new \ReflectionMethod($this, $name);
            if ($method->isPublic() && $method->getAttributes(Computed::class) !== []) {
                return $this->screenComputed[$name] = $this->{$name}();
            }
        }

        throw new \LogicException('Undefined property: '.static::class.'::$'.$name);
    }

    public function __isset(string $name): bool
    {
        return array_key_exists($name, $this->screenComputed)
            || (method_exists($this, $name) && (new \ReflectionMethod($this, $name))->getAttributes(Computed::class) !== []);
    }

    /** Forget a computed value: the next read works it out again. */
    public function __unset(string $name): void
    {
        unset($this->screenComputed[$name]);
    }

    // ── what the runner reads once an action is over ──

    /** @return list<array{name: string, params: array<string, mixed>}> */
    public function pullScreenEvents(): array
    {
        $events = $this->screenEvents;
        $this->screenEvents = [];

        return $events;
    }

    public function pullScreenRedirect(): ?string
    {
        $url = $this->screenRedirect;
        $this->screenRedirect = null;

        return $url;
    }

    /** @return array<string, string> */
    public function pullScreenChildren(): array
    {
        $children = $this->screenChildren;
        $this->screenChildren = [];

        return $children;
    }
}
