<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when the shared ZKTeco device I/O lock (`zkteco_device_io`) cannot be acquired
 * because another biometric sync or diagnostic operation is already in flight.
 */
class ZktecoBusyException extends RuntimeException
{
}
