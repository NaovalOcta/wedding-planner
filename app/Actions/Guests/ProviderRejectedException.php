<?php

namespace App\Actions\Guests;

use RuntimeException;

/**
 * The provider rejected the request (typically 4xx). The message is deliberately
 * generic: provider response bodies must never leak into application errors.
 */
class ProviderRejectedException extends RuntimeException {}
