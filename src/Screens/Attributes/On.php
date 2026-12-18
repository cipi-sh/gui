<?php

namespace CipiGui\Screens\Attributes;

use Attribute;

/** A method the page calls when another screen says this happened. */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class On
{
    public function __construct(public string $event) {}
}
