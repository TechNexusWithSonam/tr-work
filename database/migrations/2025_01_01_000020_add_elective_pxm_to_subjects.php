<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds elective and PXM eligibility flags to the subjects table.
 *
 * is_elective  — elective subjects do not count toward overall FAIL
 *                determination but their GPV is included in SGPA calculation.
 * pxm_eligible — subject is eligible for PXM (Previous Exemption) notation
 *                when the student carried forward a pass from a prior attempt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->boolean('is_elective')->default(false)->after('grace_marks');
            $table->boolean('pxm_eligible')->default(false)->after('is_elective');
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropColumn(['is_elective', 'pxm_eligible']);
        });
    }
};
