<?php

namespace Modules\Weather\Contracts;

use RuntimeException;

/** No forecast right now (the provider failed and nothing recent is kept). */
final class WeatherUnavailable extends RuntimeException {}
