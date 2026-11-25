<?php

namespace App\Jobs;

use App\Services\Advertising\AdvertisingOperations;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use DateTimeInterface;

class PublishAdvertisingOperation implements ShouldQueue
{
    use Queueable;

    public int $timeout = 180;

    public bool $failOnTimeout = true;

    public int $expiresAt;

    public function __construct(public string $id, public string $platform, public string $account)
    {
        $this->expiresAt = time() + 1800;
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->setTimestamp($this->expiresAt);
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->platform.':'.$this->account))->releaseAfter(8)->expireAfter(240)];
    }

    public function handle(AdvertisingOperations $operations): void
    {
        $operations->run($this->id);
    }

    public function failed(\Throwable $exception): void
    {
        app(AdvertisingOperations::class)->interrupted($this->id);
    }
}
