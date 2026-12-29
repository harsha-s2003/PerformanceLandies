<?php

namespace App\Jobs;

use App\Enums\ImportStatus;
use App\Models\ProductImport;
use App\Services\ProductImport\InvalidProductFile;
use App\Services\ProductImport\ProductImporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Works on an import for a short while, then queues itself again until the
 * current step is done. Short jobs never hit the queue's time limit, and an
 * interrupted import carries on where it stopped.
 */
class RunProductImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Below the queue's retry_after (90), or a job could run twice at once. */
    public int $timeout = 80;

    private const WORK_SECONDS = 30;

    public function __construct(public int $importId) {}

    public function handle(ProductImporter $importer): void
    {
        $stopAt = microtime(true) + self::WORK_SECONDS;

        try {
            $more = $this->work($importer, $stopAt);
        } catch (InvalidProductFile $e) {
            // Trying again would not help.
            $this->fail($e);

            return;
        }

        if ($more) {
            self::dispatch($this->importId);
        }
    }

    private function work(ProductImporter $importer, float $stopAt): bool
    {
        do {
            // Read again each time: the admin may have cancelled it.
            $import = ProductImport::find($this->importId);

            $more = match ($import?->status) {
                ImportStatus::Reading => $importer->read($import),
                ImportStatus::Checking => $importer->check($import),
                ImportStatus::Importing => $importer->save($import),
                ImportStatus::Pictures => $importer->fetchPictures($import),
                default => false,
            };
        } while ($more && microtime(true) < $stopAt);

        return $more;
    }

    public function failed(?Throwable $e): void
    {
        ProductImport::find($this->importId)?->fail($e);
    }
}
