<?php

namespace App\Services\Advertising;

use RuntimeException;

class AdvertisingApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $requestId = null,
        public readonly bool $unknown = false,
        public readonly bool $external = false,
        public readonly array $diagnostic = [],
    ) {
        parent::__construct($message);
    }
}
