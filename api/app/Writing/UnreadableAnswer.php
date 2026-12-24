<?php

namespace App\Writing;

use RuntimeException;

/** The AI answered, but not with a page. */
final class UnreadableAnswer extends RuntimeException {}
