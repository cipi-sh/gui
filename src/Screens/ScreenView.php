<?php

namespace CipiGui\Screens;

/** What a screen's render() returns: which page shows it, with which data. */
final class ScreenView
{
    public ?string $title = null;

    /** @param  array<string, mixed>  $data */
    public function __construct(public string $name, public array $data = []) {}

    public function title(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    /** @param  array<string, mixed>|string  $key */
    public function with(array|string $key, mixed $value = null): static
    {
        $this->data = array_merge($this->data, is_array($key) ? $key : [$key => $value]);

        return $this;
    }
}
