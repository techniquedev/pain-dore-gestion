<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\StockLocation;
use Illuminate\Support\Facades\DB;

/** Ajoute une catégorie de produits, sans développement (US-05 critère 2). */
final class CreateCategory
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly CodeGenerator $codes,
    ) {}

    /** @param list<string>|null $locations emplacements proposés à la création d'un article ; null : d'après l'atelier */
    public function handle(string $actorId, string $name, string $kind = 'finished', string $line = 'pastry', ?array $locations = null): string
    {
        $this->authorizer->ensure($actorId, Permissions::CATEGORY_MANAGE);
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 100) {
            throw new BusinessRuleViolation('Le nom de la catégorie est obligatoire (100 caractères au plus).');
        }
        if (! in_array($kind, ['finished', 'raw'], true)) {
            throw new BusinessRuleViolation('Type de catégorie invalide.');
        }

        if (! in_array($line, ['bakery', 'pastry', 'dairy'], true)) {
            throw new BusinessRuleViolation('Atelier de production invalide.');
        }

        $locations ??= [$kind === 'finished' && $line === 'dairy' ? StockLocation::Dairy->value : StockLocation::BakeryPastry->value];
        if ($locations === [] || array_diff($locations, StockLocation::values()) !== []) {
            throw new BusinessRuleViolation('Choisir au moins un emplacement proposé parmi ceux des sites.');
        }
        $locations = json_encode(array_values(array_intersect(StockLocation::values(), $locations)), JSON_THROW_ON_ERROR);

        return Transaction::run(function () use ($actorId, $name, $kind, $line, $locations) {
            $exists = DB::table('product_categories')->whereNull('deleted_at')
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->lockForUpdate()->exists();
            if ($exists) {
                throw new BusinessRuleViolation("La catégorie « {$name} » existe déjà.");
            }
            $id = Id::generate();
            $values = ['code' => $this->codes->category(), 'name' => $name, 'kind' => $kind, 'production_line' => $line, 'default_locations' => $locations];
            $now = now('UTC');
            DB::table('product_categories')->insert([
                'id' => $id, 'version' => 1, 'created_at' => $now, 'updated_at' => $now, 'created_by' => $actorId,
            ] + $values);

            $this->audit->record($actorId, 'catalog.category.created', 'product_categories', $id, null, null, $values);
            $this->outbox->record('catalog.category.created', 'product_categories', $id, 1, $values, null);

            return $id;
        });
    }
}
