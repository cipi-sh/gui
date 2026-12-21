<?php

namespace CipiGui\Screens\Attributes;

use Attribute;

/** A property the browser reads and never writes: it is part of the signed state, and an update that names it is refused. */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class Locked {}
