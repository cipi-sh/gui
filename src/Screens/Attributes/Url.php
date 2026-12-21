<?php

namespace CipiGui\Screens\Attributes;

use Attribute;

/**
 * A property kept in the address: read from the query when the screen is
 * opened, written back by the page when it changes. `as` is its name there;
 * a value equal to `except` is left out of the address.
 *
 * `server`: the property holds the number of a server, and the address its
 * UUID (5.2.0) — read back to the number, which the screen keeps; a number
 * in an address from before is read as it was.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class Url
{
    public function __construct(public ?string $as = null, public mixed $except = null, public bool $server = false) {}
}
