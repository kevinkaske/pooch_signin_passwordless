<?php
declare(strict_types=1);

namespace PoochPasswordless\Tests;

use RuntimeException;

/** Where a real controller would have sent a response and exited. */
final class Stopped extends RuntimeException
{
}
