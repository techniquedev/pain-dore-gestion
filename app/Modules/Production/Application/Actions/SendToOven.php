<?php

declare(strict_types=1);

namespace App\Modules\Production\Application\Actions;

use App\Modules\Production\Application\ProductionBook;
use App\Modules\Production\Domain\BatchStatus;
use App\Modules\Shared\Application\Transaction;

/** « Mettre au four » : Créé -> Au four. */
final class SendToOven
{
    public function __construct(private readonly ProductionBook $book) {}

    public function handle(string $actorId, string $batchId): void
    {
        Transaction::run(function () use ($actorId, $batchId) {
            $this->book->lockBakery($actorId, $batchId, BatchStatus::Created);
            $this->book->advance($actorId, $batchId, BatchStatus::InOven, ['oven_at' => now('UTC')->format('Y-m-d H:i:s.u')]);
        });
    }
}
