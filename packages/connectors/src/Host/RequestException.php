<?php

namespace Cipi\Connectors\Host;

/** A request the host cannot answer: an unknown connector, section or action, a missing field. */
final class RequestException extends \RuntimeException {}
