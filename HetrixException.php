<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Cp6\VitoDeployHetrixToolsPlugin;

use RuntimeException;

final class HetrixException extends RuntimeException
{
    /** $retryAt is the Unix timestamp for the rate-limit reset, when supplied. */
    public function __construct(string $message, int $status = 0, public readonly ?int $retryAt = null)
    {
        parent::__construct($message, $status);
    }
}
