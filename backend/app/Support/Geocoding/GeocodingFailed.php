<?php

namespace App\Support\Geocoding;

use RuntimeException;

/** The provider failed, timed out or answered with something unreadable. The message is short and safe to store. */
class GeocodingFailed extends RuntimeException {}
