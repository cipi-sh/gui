<?php

namespace CipiGui\Screens\Attributes;

use Attribute;

/** The page's title, when render() names none. */
#[Attribute(Attribute::TARGET_CLASS)]
final class Title
{
    public function __construct(public string $title) {}
}
