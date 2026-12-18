<?php

namespace CipiGui\Screens;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** What the browser sent is not something a screen takes: a state that was not signed here, a method that is not an action. */
class ScreenException extends HttpException
{
    public static function badState(): self
    {
        return new self(419, 'This page is out of date. Reload it.');
    }

    public static function notAnAction(string $method): self
    {
        return new self(404, "There is no action '{$method}' on this screen.");
    }

    public static function unknown(string $screen): self
    {
        return new self(404, "There is no screen '{$screen}'.");
    }
}
