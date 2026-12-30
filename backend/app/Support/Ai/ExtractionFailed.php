<?php

namespace App\Support\Ai;

use RuntimeException;

/** Text could not be taken from a file. The message is a short reason shown to Managers (requirement 2.3). */
class ExtractionFailed extends RuntimeException {}
