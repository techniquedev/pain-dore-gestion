<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Data\SiteData;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Domain\SiteType;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Support\Facades\DB;

/**
 * Création et modification d'un site (nom, type, adresse). Le code (SITE-01)
 * est attribué par le système et ne change pas. Uniquement sur le central : les sites sont un référentiel.
 */
final class SaveSite
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly CurrentSite $currentSite,
        private readonly CodeGenerator $codes,
    ) {}

    public function create(string $actorId, SiteData $data): string
    {
        $this->guard($actorId);
        $values = $this->validated($data);

        return Transaction::run(function () use ($actorId, $values) {
            $code = $this->codes->site();
            $id = Id::generate();
            $now = now('UTC');
            DB::table('sites')->insert($values + [
                'id' => $id, 'code' => $code, 'is_active' => true, 'version' => 1,
                'created_at' => $now, 'updated_at' => $now, 'created_by' => $actorId,
            ]);

            $after = ['code' => $code] + $values + ['is_active' => true];
            $this->audit->record($actorId, 'identity.site.created', 'sites', $id, $id, null, $after);
            $this->outbox->record('identity.site.created', 'sites', $id, 1, $after, $id);

            return $id;
        });
    }

    public function update(string $actorId, string $siteId, SiteData $data): void
    {
        $this->guard($actorId);
        $values = $this->validated($data);

        Transaction::run(function () use ($actorId, $siteId, $values) {
            $site = DB::table('sites')->where('id', $siteId)->whereNull('deleted_at')
                ->lockForUpdate()->first(['name', 'type', 'address', 'version']);
            if ($site === null) {
                throw new BusinessRuleViolation('Site inconnu.');
            }
            $version = (int) $site->version + 1;
            DB::table('sites')->where('id', $siteId)
                ->update($values + ['version' => $version, 'updated_at' => now('UTC')]);

            $before = ['name' => $site->name, 'type' => $site->type, 'address' => $site->address];
            $this->audit->record($actorId, 'identity.site.updated', 'sites', $siteId, $siteId, $before, $values);
            $this->outbox->record('identity.site.updated', 'sites', $siteId, $version, $values, $siteId);
        });
    }

    /** @return array{name: string, type: string, address: string|null} */
    private function validated(SiteData $data): array
    {
        $name = trim($data->name);
        if ($name === '' || mb_strlen($name) > 255) {
            throw new BusinessRuleViolation('Le nom du site est obligatoire (255 caractères au plus).');
        }
        $type = SiteType::tryFrom($data->type);
        if ($type === null) {
            throw new BusinessRuleViolation("Type de site inconnu : {$data->type}");
        }
        $address = $data->address === null || trim($data->address) === '' ? null : trim($data->address);

        return ['name' => $name, 'type' => $type->value, 'address' => $address];
    }

    private function guard(string $actorId): void
    {
        if (! $this->currentSite->isCentral()) {
            throw new BusinessRuleViolation('La gestion des sites se fait uniquement en ligne, sur le central.');
        }
        $this->authorizer->ensure($actorId, Permissions::SITE_MANAGE);
    }
}
