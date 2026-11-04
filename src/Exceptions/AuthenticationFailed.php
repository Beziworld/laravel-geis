<?php

declare(strict_types=1);

namespace Beziworld\Geis\Exceptions;

/**
 * Raised when GService answers HTTP 401: the customer code or password is wrong, or belongs to the other environment.
 */
final class AuthenticationFailed extends ApiException {}
