<?php

declare(strict_types=1);

namespace App\Modules\Shared\Infrastructure\Eloquent;

use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Infrastructure\Casts\BinaryUuid;

/**
 * Clé primaire UUIDv7 en BINARY(16), générée par l'application.
 * Les colonnes *_id déclarées dans $uuidColumns sont castées aussi.
 *
 * La classe qui utilise ce trait déclare protected array $uuidColumns (list<string>)
 * et protected static string $builder = UuidBuilder::class (conversion dans les where).
 *
 * @property string $id
 */
trait UsesBinaryUuid
{
    public function initializeUsesBinaryUuid(): void
    {
        $this->usesUniqueIds = true;
        $this->mergeCasts(array_fill_keys(
            array_merge([$this->getKeyName()], $this->uuidColumns),
            BinaryUuid::class,
        ));
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return [$this->getKeyName()];
    }

    public function newUniqueId(): string
    {
        return Id::generate();
    }

    public function getKeyType(): string
    {
        return 'string';
    }

    public function getIncrementing(): bool
    {
        return false;
    }

    /** Requête de sauvegarde : la clé doit partir en binaire. */
    protected function getKeyForSaveQuery(): mixed
    {
        return Id::toBytes((string) ($this->original[$this->getKeyName()] ?? $this->getAttributes()[$this->getKeyName()]));
    }
}
