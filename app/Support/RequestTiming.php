<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class RequestTiming
{
    private int $started;
    private array $context;

    public function __construct(string $operation, int $sellerId, private readonly string $channel = 'design_timing')
    {
        $this->started = hrtime(true);
        $this->context = ['request' => (string) Str::uuid(), 'seller_id' => $sellerId, 'operation' => $operation];
    }

    public function addContext(array $context): void
    {
        $this->context = array_merge($this->context, $context);
    }

    public function measure(string $step, callable $work): mixed
    {
        $start = hrtime(true);
        $status = 'failed';
        try {
            $result = $work();
            $status = 'ok';

            return $result;
        } finally {
            $this->write($step, $start, $status);
        }
    }

    public function mark(string $step): void
    {
        $this->write($step, $this->started, 'running');
    }

    public function finish(bool $success): void
    {
        $this->write('total', $this->started, $success ? 'ok' : 'failed');
    }

    private function write(string $step, int $start, string $status): void
    {
        $elapsed = round((hrtime(true) - $start) / 1_000_000, 2);
        try {
            Log::channel($this->channel)->info($step, $this->context + ['ms' => $elapsed, 'status' => $status]);
        } catch (Throwable) {
            // Diagnostics must never interrupt a save or mask its original error.
        }
    }
}
