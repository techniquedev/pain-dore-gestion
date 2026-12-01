<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Data\SiteData;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Domain\SiteType;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Création et modification d'un site (nom, type, adresse ; le code est figé
 * après création). Uniquement sur le central : les sites sont un référentiel.
 */
final class SaveSite
{
    public const CODE_PATTERN = '/^[A-Z0-9_-]{2,20}$/';

    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly CurrentSite $currentSite,
    ) {}

    public function create(string $actorId, SiteData $data): string
    {
        $this->guard($actorId);
        $code = mb_strtoupper(trim($data->code));
        if (preg_match(self::CODE_PATTERN, $code) !== 1) {
            throw new BusinessRuleViolation('Code de site invalide : 2 à 20 caractères parmi A-Z, 0-9, « - » et « _ ».');
        }
        $values = $this->validated($data);

        return Transaction::run(function () use ($actorId, $code, $values) {
            if (DB::table('sites')->where('code', $code)->exists()) {
                throw new BusinessRuleViolation("Le code {$code} est déjà utilisé.");
            }
            $id = Id::generate();
            $now = now('UTC');
            try {
                DB::table('sites')->insert($values + [
                    'id' => Id::toBytes($id), 'code' => $code, 'is_active' => true, 'version' => 1,
                    'created_at' => $now, 'updated_at' => $now, 'created_by' => Id::toBytes($actorId),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new BusinessRuleViolation("Le code {$code} est déjà utilisé.");
            }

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
            $site = DB::table('sites')->where('id', Id::toBytes($siteId))->whereNull('deleted_at')
                ->lockForUpdate()->first(['name', 'type', 'address', 'version']);
            if ($site === null) {
                throw new BusinessRuleViolation('Site inconnu.');
            }
            $version = (int) $site->version + 1;
            DB::table('sites')->where('id', Id::toBytes($siteId))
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
