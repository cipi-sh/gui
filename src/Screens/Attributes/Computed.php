<?php

namespace CipiGui\Screens\Attributes;

use Attribute;

/** A method read as a property ($this->name), worked out once for a request. */
#[Attribute(Attribute::TARGET_METHOD)]
final class Computed {}
