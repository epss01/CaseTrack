<?php

use App\Support\ColumnEncryption;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // MariaDB DDL commits implicitly; on SQLite, running outside a transaction lets withoutForeignKeyConstraints()
    // disable PRAGMA foreign_keys so parent table rebuilds do not cascade-delete child party/timeline rows.
    public $withinTransaction = false;

    public function up(): void
    {
        // Widen columns before encrypting so ciphertext fits every previously VARCHAR/TINYINT column.
        Schema::withoutForeignKeyConstraints(function (): void {
            Schema::table('cases', function (Blueprint $table) {
                $table->text('case_title')->change();
                $table->mediumText('incident_details')->change();
                $table->text('source_info')->nullable()->change();
            });

            Schema::table('victims', function (Blueprint $table) {
                $table->text('name')->change();
                $table->text('age')->nullable()->change();
                $table->text('status')->change();
                $table->text('sector')->change();
            });

            Schema::table('respondents', function (Blueprint $table) {
                $table->text('name')->change();
                $table->text('age')->nullable()->change();
                $table->text('status')->nullable()->change();
                $table->text('sector')->nullable()->change();
            });

            Schema::table('complainants', function (Blueprint $table) {
                $table->text('name')->change();
            });

            Schema::table('case_timelines', function (Blueprint $table) {
                $table->text('date_submitted_to')->nullable()->change();
            });

            Schema::table('audit_logs', function (Blueprint $table) {
                $table->mediumText('notes')->nullable()->change();
            });
        });

        ColumnEncryption::encryptPlaintextColumns();
    }

    public function down(): void
    {
        ColumnEncryption::decryptColumnsForRollback();

        Schema::withoutForeignKeyConstraints(function (): void {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->text('notes')->nullable()->change();
            });

            Schema::table('case_timelines', function (Blueprint $table) {
                $table->string('date_submitted_to')->nullable()->change();
            });

            Schema::table('complainants', function (Blueprint $table) {
                $table->string('name')->change();
            });

            Schema::table('respondents', function (Blueprint $table) {
                $table->string('name')->change();
                $table->unsignedTinyInteger('age')->nullable()->change();
                $table->string('status')->nullable()->change();
                $table->string('sector')->nullable()->change();
            });

            Schema::table('victims', function (Blueprint $table) {
                $table->string('name')->change();
                $table->unsignedTinyInteger('age')->nullable()->change();
                $table->string('status')->change();
                $table->string('sector')->change();
            });

            Schema::table('cases', function (Blueprint $table) {
                $table->string('case_title')->change();
                $table->text('incident_details')->change();
                $table->string('source_info')->nullable()->change();
            });
        });
    }
};
