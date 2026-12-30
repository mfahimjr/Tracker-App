<?php

namespace App\Support\Weather;

use RuntimeException;

/** A feed could not be read. The stored alerts are kept (requirement 3.4). The message is short and safe to store. */
class AlertFetchFailed extends RuntimeException {}
