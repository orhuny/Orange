<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The audit log: who changed what in the panel, and who signed in. Append-only: each row
 * carries the hash of the row before it (App\Domain\Audit\Services\AuditTrail), and on
 * Postgres a trigger refuses any UPDATE, DELETE or TRUNCATE.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('actor_type', 16); // user | system
            $table->unsignedBigInteger('actor_id')->nullable();
            // As it was then: the user may be renamed or deleted later.
            $table->string('actor_name')->nullable();
            $table->uuid('operator_id')->nullable();
            $table->string('action', 32);
            $table->string('target_type', 64)->nullable();
            $table->string('target_id', 64)->nullable();
            $table->string('target_label')->nullable();
            // The exact JSON that was hashed: text, not json/jsonb, which would reorder it.
            $table->text('changes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestampTz('created_at', 6);
            $table->char('prev_hash', 64);
            $table->char('hash', 64);

            $table->index('created_at');
            $table->index(['target_type', 'target_id']);
            $table->index('actor_id');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION audit_logs_append_only() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'audit_logs is append-only';
                END;
                $$ LANGUAGE plpgsql;

                CREATE TRIGGER audit_logs_no_change BEFORE UPDATE OR DELETE ON audit_logs
                    FOR EACH ROW EXECUTE FUNCTION audit_logs_append_only();

                CREATE TRIGGER audit_logs_no_truncate BEFORE TRUNCATE ON audit_logs
                    FOR EACH STATEMENT EXECUTE FUNCTION audit_logs_append_only();
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS audit_logs_append_only()');
        }
    }
};
