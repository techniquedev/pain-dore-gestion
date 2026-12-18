<?php

declare(strict_types=1);

namespace App\Modules\Production\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Application\ProductionBook;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/** Objectifs d'un site pour un jour, par produit. Un produit laissé à 0 n'a plus d'objectif ; un jour passé ne change plus. */
final class SaveTargets
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly ProductionBook $book,
        private readonly AuditTrail $audit,
        private readonly Outbox $outbox,
    ) {}

    /** @param array<string, int> $quantities produit => pièces */
    public function handle(string $actorId, string $siteId, string $day, array $quantities): void
    {
        $this->authorizer->ensure($actorId, Permissions::TARGET_MANAGE, $siteId);
        if ($day < $this->book->today()) {
            throw new BusinessRuleViolation('Les objectifs d’un jour passé ne se modifient plus.');
        }
        $infos = $this->book->producible($siteId, $quantities);
        foreach ($quantities as $productId => $quantity) {
            if ($quantity < 0) {
                throw new BusinessRuleViolation("{$infos[$productId]->title()} : objectif invalide.");
            }
        }

        Transaction::run(function () use ($actorId, $siteId, $day, $quantities) {
            $rows = DB::table('production_targets')->where('site_id', $siteId)->where('target_on', $day)->lockForUpdate()->get()->keyBy('product_id');
            foreach ($quantities as $productId => $quantity) {
                $row = $rows->get($productId);
                if ((int) ($row->quantity ?? 0) === $quantity) {
                    continue;
                }
                $id = $row === null ? Id::generate() : (string) $row->id;
                $version = (int) ($row->version ?? 0) + 1;
                $after = ['target_on' => $day, 'product_id' => $productId, 'quantity' => $quantity];
                if ($row === null) {
                    DB::table('production_targets')->insert(['id' => $id, 'site_id' => $siteId] + $after + $this->book->common($actorId));
                } else {
                    DB::table('production_targets')->where('id', $id)->update(['quantity' => $quantity, 'version' => $version, 'updated_at' => now('UTC')]);
                }
                $this->audit->record($actorId, 'production.target.saved', 'production_targets', $id, $siteId, $row === null ? null : ['quantity' => (int) $row->quantity], $after);
                $this->outbox->record('production.target.saved', 'production_targets', $id, $version, $after, $siteId);
            }
        });
    }
}
