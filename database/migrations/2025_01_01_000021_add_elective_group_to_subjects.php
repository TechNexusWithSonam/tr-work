<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds elective_group column to subjects table.
 *
 * Subjects sharing the same elective_group value belong to one "pick one"
 * elective slot (e.g. 'G1' = Group-I: MAR / HIN / S&E).
 * Subjects with elective_group = null are not part of any elective group.
 *
 * For per-student rendering: only the elective whose subject_code appears in
 * the student's enrollment record for that group is displayed; the others are
 * suppressed from the marksheet column list for that student.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->string('elective_group', 10)->nullable()->after('pxm_eligible');
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropColumn('elective_group');
        });
    }
};
