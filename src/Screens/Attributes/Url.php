<?php

namespace CipiGui\Screens\Attributes;

use Attribute;

/**
 * A property kept in the address: read from the query when the screen is
 * opened, written back by the page when it changes. `as` is its name there;
 * a value equal to `except` is left out of the address.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class Url
{
    public function __construct(public ?string $as = null, public mixed $except = null) {}
}
