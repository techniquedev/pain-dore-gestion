<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Data;

final class RecipeData
{
    /**
     * @param  list<array{ingredient_id: string, quantity: string, unit_id: string}>  $lines  quantités par unité de production
     */
    public function __construct(
        public readonly ?string $code,                   // fiche à réviser ; null : nouvelle fiche, code automatique
        public readonly string $name,
        public readonly string $kind,                    // standard | eps
        public readonly string $batchLabel,              // unité de production : « 1 sac de farine (50 kg) »
        public readonly array $lines,
        public readonly ?string $expectedPieces = null,  // standard : pièces attendues par unité de production
        public readonly ?string $doughWeightGrams = null, // eps : poids de pâte façonnée par unité de production
        public readonly ?string $instructions = null,
    ) {}

    /** @param array<string, mixed> $input données validées par la FormRequest */
    public static function fromArray(array $input): self
    {
        $optional = fn (string $key) => isset($input[$key]) && $input[$key] !== '' ? (string) $input[$key] : null;
        $lines = [];
        foreach ((array) ($input['lines'] ?? []) as $line) {
            $line = (array) $line;
            $lines[] = [
                'ingredient_id' => (string) ($line['ingredient_id'] ?? ''),
                'quantity' => (string) ($line['quantity'] ?? ''),
                'unit_id' => (string) ($line['unit_id'] ?? ''),
            ];
        }

        return new self(
            code: $optional('code'),
            name: (string) $input['name'],
            kind: (string) $input['kind'],
            batchLabel: (string) $input['batch_label'],
            lines: $lines,
            expectedPieces: $optional('expected_pieces'),
            doughWeightGrams: $optional('dough_weight_grams'),
            instructions: $optional('instructions'),
        );
    }
}
