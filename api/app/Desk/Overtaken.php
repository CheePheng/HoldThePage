<?php

namespace App\Desk;

use RuntimeException;

/** The page has gone to another worker in the meantime, so this work was thrown away. */
final class Overtaken extends RuntimeException {}
