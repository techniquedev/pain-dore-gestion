<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/** Ajoute une catégorie de produits, sans développement (US-05 critère 2). */
final class CreateCategory
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(string $actorId, string $name, string $kind = 'finished'): string
    {
        $this->authorizer->ensure($actorId, Permissions::CATEGORY_MANAGE);
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 100) {
            throw new BusinessRuleViolation('Le nom de la catégorie est obligatoire (100 caractères au plus).');
        }
        if (! in_array($kind, ['finished', 'raw'], true)) {
            throw new BusinessRuleViolation('Type de catégorie invalide.');
        }

        return Transaction::run(function () use ($actorId, $name, $kind) {
            $exists = DB::table('product_categories')->whereNull('deleted_at')
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->lockForUpdate()->exists();
            if ($exists) {
                throw new BusinessRuleViolation("La catégorie « {$name} » existe déjà.");
            }
            $id = Id::generate();
            $now = now('UTC');
            DB::table('product_categories')->insert([
                'id' => Id::toBytes($id), 'name' => $name, 'kind' => $kind, 'version' => 1,
                'created_at' => $now, 'updated_at' => $now, 'created_by' => Id::toBytes($actorId),
            ]);

            $this->audit->record($actorId, 'catalog.category.created', 'product_categories', $id, null, null, ['name' => $name, 'kind' => $kind]);
            $this->outbox->record('catalog.category.created', 'product_categories', $id, 1, ['name' => $name, 'kind' => $kind], null);

            return $id;
        });
    }
}
