<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Application\CashBook;
use App\Modules\Sales\Domain\BlockReason;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Caisse bloquée : explication obligatoire de la personne qui a compté, une seule fois. */
final class ExplainCashBlock
{
    public function __construct(private readonly Authorizer $authorizer, private readonly CashBook $book) {}

    public function handle(string $actorId, string $sessionId, BlockReason $kind, string $explanation): void
    {
        $explanation = trim($explanation);
        if ($explanation === '') {
            throw new BusinessRuleViolation('L’explication est obligatoire.');
        }

        Transaction::run(function () use ($actorId, $sessionId, $kind, $explanation) {
            [$session, $block] = $this->book->lockBlocked($sessionId);
            $siteId = (string) $session->site_id;
            if ((string) $block->counted_by !== $actorId || ! ($this->authorizer->allows($actorId, Permissions::SALE_CREATE, $siteId) || $this->authorizer->allows($actorId, Permissions::SESSION_CLOSE, $siteId))) {
                throw new AuthorizationException('L’explication est donnée par la personne qui a compté la caisse.');
            }
            if ($block->explanation_kind !== null) {
                throw new BusinessRuleViolation('L’explication est déjà enregistrée : elle ne change plus.');
            }
            $version = (int) $block->version + 1;
            $values = ['explanation_kind' => $kind->value, 'explanation' => $explanation, 'explained_at' => now('UTC')->format('Y-m-d H:i:s.u')];
            DB::table('cash_blocks')->where('id', $block->id)->update($values + ['version' => $version, 'updated_at' => now('UTC')]);
            $this->book->trace($actorId, 'sales.block.explained', 'cash_blocks', (string) $block->id, $version, $siteId, null, $values);
        });
    }
}
