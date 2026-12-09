<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * MySQL and MariaDB servers running with explicit_defaults_for_timestamp=OFF (XAMPP's MariaDB
 * 10.4 does) give the first NOT NULL TIMESTAMP column of a table a hidden
 * DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP. Any later update of the row then
 * overwrites the value with "now" in the server's local time. This removes the ON UPDATE from
 * the two affected columns and repairs clock-ins already overwritten by a clock-out.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (['attendance_records' => 'clock_in_at', 'reminders' => 'remind_at'] as $table => $column) {
            if (DB::getSchemaBuilder()->hasTable($table)) {
                DB::statement("ALTER TABLE `{$table}` MODIFY `{$column}` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
            }
        }

        // A clock-in later than its clock-out was overwritten. The row's created_at is written in the
        // same insert as the original clock-in, so it holds the true value.
        DB::table('attendance_records')
            ->whereNotNull('clock_out_at')
            ->whereColumn('clock_in_at', '>', 'clock_out_at')
            ->whereNotNull('created_at')
            ->update(['clock_in_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        // Nothing to undo: the ON UPDATE behaviour was never intended.
    }
};
