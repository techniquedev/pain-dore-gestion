<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Alerte d'écart entre le fond laissé à la clôture d'une caisse et le fond trouvé à l'ouverture suivante. */
return new class extends Migration
{
    private const TYPES = "'gap', 'damage', 'low_yield', 'scrap_rate', 'recipe_gap', 'consumption_gap', 'expiry_j2', 'expiry_j1', 'cash_gap', 'handover_gap', 'unissued_consumption', 'remittance_gap'";

    public function up(): void
    {
        $this->types(self::TYPES.", 'opening_gap'");
    }

    public function down(): void
    {
        DB::table('alerts')->where('type', 'opening_gap')->delete();
        $this->types(self::TYPES);
    }

    private function types(string $types): void
    {
        DB::statement('ALTER TABLE alerts DROP CONSTRAINT chk_alerts_type');
        DB::statement("ALTER TABLE alerts ADD CONSTRAINT chk_alerts_type CHECK (type IN ({$types}))");
    }
};
