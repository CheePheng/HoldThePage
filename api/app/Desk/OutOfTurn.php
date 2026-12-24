<?php

namespace App\Desk;

use RuntimeException;

/** Someone tried to change a page that has moved on. The API answers with 409, and the dashboard shows the newer page. */
final class OutOfTurn extends RuntimeException {}
