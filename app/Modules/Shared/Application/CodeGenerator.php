<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application;

use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Codes attribués par le système, jamais saisis : PF-0001, MP-0001, SITE-01,
 * SITE-01-E01, CAT-0001, REC-0001, BL-2026-0001, BS-2026-0001, LOT-2026-0001, AL-2026-0001,
 * CS-2026-0001, TK-2026-000001, RR-2026-0001, VR-2026-0001, DM-2026-0001, RP-2026-0001, CM-2026-0001, DL-2026-0001.
 *
 * Une séquence par préfixe (table code_sequences). La ligne de la séquence reste
 * verrouillée jusqu'à la fin de la transaction de l'Action : deux créations
 * simultanées n'ont jamais le même code. Le compteur ne recule jamais, donc un
 * code attribué n'est jamais réutilisé. Un code ne change pas après création.
 */
final class CodeGenerator
{
    public const FINISHED_PRODUCT = 'PF-';

    public const RAW_MATERIAL = 'MP-';

    public const CATEGORY = 'CAT-';

    public const RECIPE = 'REC-';

    public const SITE = 'SITE-';

    public const PACKAGING = 'COND-';

    public function __construct(private readonly CurrentSite $currentSite) {}

    public function product(string $type): string
    {
        return $this->next($type === 'finished' ? self::FINISHED_PRODUCT : self::RAW_MATERIAL, 4);
    }

    public function category(): string
    {
        return $this->next(self::CATEGORY, 4);
    }

    public function recipe(): string
    {
        return $this->next(self::RECIPE, 4);
    }

    public function packaging(): string
    {
        return $this->next(self::PACKAGING, 4);
    }

    public function site(): string
    {
        return $this->next(self::SITE, 2);
    }

    public function warehouse(string $siteCode): string
    {
        return $this->next("{$siteCode}-E", 2);
    }

    public function delivery(): string
    {
        return $this->next("BL-{$this->year()}-", 4);
    }

    /** Bon de sortie de matières vers un atelier. */
    public function issue(): string
    {
        return $this->next("BS-{$this->year()}-", 4);
    }

    /** Demande de matières pour un atelier. */
    public function materialRequest(): string
    {
        return $this->next("DM-{$this->year()}-", 4);
    }

    /** Répartition d'un lot vers un site destinataire. */
    public function dispatch(): string
    {
        return $this->next("RP-{$this->year()}-", 4);
    }

    /** Commande d'un client. */
    public function order(): string
    {
        return $this->next("CM-{$this->year()}-", 4);
    }

    /** Demande de produits laitiers d'un site. */
    public function dairyRequest(): string
    {
        return $this->next("DL-{$this->year()}-", 4);
    }

    /** Lot de production. */
    public function batch(): string
    {
        return $this->next("LOT-{$this->year()}-", 4);
    }

    public function alert(): string
    {
        return $this->next("AL-{$this->year()}-", 4);
    }

    /** Session de caisse. */
    public function cashSession(): string
    {
        return $this->next("CS-{$this->year()}-", 4);
    }

    /** Bordereau de remise des recettes. */
    public function handover(): string
    {
        return $this->next("RR-{$this->year()}-", 4);
    }

    /** Versement des recettes du gérant à la direction. */
    public function remittance(): string
    {
        return $this->next("VR-{$this->year()}-", 4);
    }

    /** Ticket de caisse. */
    public function ticket(): string
    {
        return $this->next("TK-{$this->year()}-", 6);
    }

    /** Les séquences vivent sur le central : un serveur de site attribuerait des numéros en double. */
    public function ensureAvailable(): void
    {
        if ($this->currentSite->isSite() && $this->currentSite->id() !== null) {
            throw new BusinessRuleViolation('Cette opération attribue un numéro : elle se fait uniquement en ligne, sur le central.');
        }
    }

    /** Avance une séquence jusqu'à $value au moins (seeders et reprise de données, codes déjà écrits). */
    public static function reserve(string $prefix, int $value): void
    {
        DB::statement(
            'INSERT INTO code_sequences (prefix, last_value) VALUES (?, ?)
             ON CONFLICT (prefix) DO UPDATE SET last_value = GREATEST(code_sequences.last_value, EXCLUDED.last_value)',
            [$prefix, $value],
        );
    }

    private function next(string $prefix, int $digits): string
    {
        $this->ensureAvailable();
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Un code s’attribue dans la transaction d’une Action.');
        }
        // Une seule instruction : crée ou verrouille la ligne, incrémente et rend la valeur.
        $row = DB::selectOne(
            'INSERT INTO code_sequences (prefix, last_value) VALUES (?, 1)
             ON CONFLICT (prefix) DO UPDATE SET last_value = code_sequences.last_value + 1
             RETURNING last_value',
            [$prefix],
        );

        return $prefix.str_pad((string) $row->last_value, $digits, '0', STR_PAD_LEFT);
    }

    private function year(): string
    {
        return now((string) config('pain_dore.timezone_display', 'Africa/Porto-Novo'))->format('Y');
    }
}
