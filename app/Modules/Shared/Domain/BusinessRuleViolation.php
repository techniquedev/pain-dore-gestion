<?php

declare(strict_types=1);

namespace App\Modules\Shared\Domain;

use DomainException;

/** Une règle métier (invariant) est violée. Rendu en 422 côté HTTP. */
final class BusinessRuleViolation extends DomainException
{
}
