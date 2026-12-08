<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Alerte d'écart de caisse (US-28), sur une session de caisse. */
return new class extends Migration
{
    private const TYPES = "'gap', 'damage', 'low_yield', 'scrap_rate', 'recipe_gap', 'consumption_gap', 'expiry_j2', 'expiry_j1'";

    private const SUBJECTS = "'transfer', 'production_batch', 'workshop_day', 'stock_lot'";

    public function up(): void
    {
        $this->alerts(self::TYPES.", 'cash_gap'", self::SUBJECTS.", 'cash_session'");
    }

    public function down(): void
    {
        DB::table('alerts')->where('subject_type', 'cash_session')->delete();
        $this->alerts(self::TYPES, self::SUBJECTS);
    }

    private function alerts(string $types, string $subjects): void
    {
        DB::statement('ALTER TABLE alerts DROP CONSTRAINT chk_alerts_type');
        DB::statement("ALTER TABLE alerts ADD CONSTRAINT chk_alerts_type CHECK (type IN ({$types}))");
        DB::statement('ALTER TABLE alerts DROP CONSTRAINT chk_alerts_subject');
        DB::statement("ALTER TABLE alerts ADD CONSTRAINT chk_alerts_subject CHECK (subject_type IN ({$subjects}))");
    }
};
