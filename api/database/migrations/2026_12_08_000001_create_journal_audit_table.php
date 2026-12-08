<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_audit', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('utilisateur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->string('acteur_libelle', 255)->nullable();
            $table->string('action', 60)->index();
            $table->string('sujet_type', 100)->nullable();
            $table->string('sujet_id', 64)->nullable();
            $table->string('sujet_libelle', 255)->nullable();
            $table->jsonb('avant')->nullable();
            $table->jsonb('apres')->nullable();
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['sujet_type', 'sujet_id']);
        });

        // Journal en ajout seul : toute modification ou suppression est refusée par la base.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION journal_audit_ajout_seul() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Le journal d''audit est en ajout seul (% interdit).', TG_OP;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER journal_audit_ajout_seul
                BEFORE UPDATE OR DELETE ON journal_audit
                FOR EACH ROW EXECUTE FUNCTION journal_audit_ajout_seul();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_audit');
        DB::unprepared('DROP FUNCTION IF EXISTS journal_audit_ajout_seul()');
    }
};
