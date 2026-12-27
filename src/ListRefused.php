<?php

declare(strict_types=1);

namespace Sanctions;

use RuntimeException;

/** No new list was taken, and the one before stays. */
final class ListRefused extends RuntimeException {}
