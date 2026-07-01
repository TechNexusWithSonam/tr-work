<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds per-component minimum passing marks to subjects and a configurable
 * absent (AB) policy to courses.
 *
 * Per-component minimums allow a university to require students to pass each
 * component (Theory-University, Theory-Internal, Practical-University,
 * Practical-Internal) individually, not just the aggregate total.
 *
 * AB policy controls how an absent record affects the final result:
 *   'fail'     → AB in any mandatory component → subject FAIL → overall FAIL
 *   'withheld' → same fail logic, but the result line shows "W/H" (withheld)
 */
return new class extends Migration
{
    public function up(): void
    {
        // Per-component minimum marks (min_tu/ti/pu/pi) were already added to
        // subjects before this migration was created, so we only add ab_policy.
        Schema::table('courses', function (Blueprint $table) {
            $table->string('ab_policy', 20)->default('fail')->after('result_policy');
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn('ab_policy');
        });
    }
};
