<?php

declare(strict_types=1);

namespace WPConcierge\WPCloud\Exceptions;

use InvalidArgumentException;

/**
 * Thrown before any request is sent when a caller-supplied path segment is
 * exactly `.` or `..`. URL encoding leaves both unchanged, and the HTTP client
 * resolves them as dot segments, so the request would reach a different WP
 * Cloud endpoint from the one the method names.
 *
 * A caller error, not an upstream response, so it is deliberately not an
 * {@see ApiException}.
 */
class InvalidPathSegmentException extends InvalidArgumentException
{
}
