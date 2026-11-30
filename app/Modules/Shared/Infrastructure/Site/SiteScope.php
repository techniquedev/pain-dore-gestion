<?php

declare(strict_types=1);

namespace App\Modules\Shared\Infrastructure\Site;

use App\Modules\Shared\Domain\Id;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Règle 6 : le site courant est implicite. Sur un serveur de site, toute
 * requête sur une table multisite est filtrée sur site_id. Les lignes
 * communes à l'enseigne (site_id NULL) restent visibles si la table le permet.
 *
 * Contournement : ->withoutGlobalScope(SiteScope::class), réservé au module
 * Sync et aux rapports centraux (contrôlé par le test d'architecture).
 */
final class SiteScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $site = app(CurrentSite::class);
        if ($site->isCentral() || $site->id() === null) {
            return;
        }

        $column = $model->qualifyColumn('site_id');
        $bytes = Id::toBytes($site->id());

        if (property_exists($model, 'includesSharedRows') && $model->includesSharedRows) {
            $builder->getQuery()->where(fn ($q) => $q->where($column, $bytes)->orWhereNull($column));

            return;
        }

        $builder->getQuery()->where($column, $bytes);
    }
}
