<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Alerte d'écart entre le versement du gérant et ce que la direction reçoit, sur un versement. */
return new class extends Migration
{
    private const TYPES = "'gap', 'damage', 'low_yield', 'scrap_rate', 'recipe_gap', 'consumption_gap', 'expiry_j2', 'expiry_j1', 'cash_gap', 'handover_gap', 'unissued_consumption'";

    private const SUBJECTS = "'transfer', 'production_batch', 'workshop_day', 'stock_lot', 'cash_session'";

    public function up(): void
    {
        $this->alerts(self::TYPES.", 'remittance_gap'", self::SUBJECTS.", 'cash_remittance'");
    }

    public function down(): void
    {
        DB::table('alerts')->where('type', 'remittance_gap')->orWhere('subject_type', 'cash_remittance')->delete();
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
