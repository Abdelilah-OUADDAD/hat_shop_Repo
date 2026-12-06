<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The schema lives in plain SQL (database/sql/10_notifications_contact.*.sql) because it relies on PostgreSQL features
// (partial/expression unique indexes, CHECK constraints, generated columns, triggers).
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/10_notifications_contact.up.sql')));
    }

    public function down(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/10_notifications_contact.down.sql')));
    }
};
