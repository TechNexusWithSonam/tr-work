<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds a per-subject grace_marks column.
 *
 * When a student misses the total minimum by at most `grace_marks` marks
 * (and every per-component minimum is satisfied), the calculator awards the
 * deficit as grace and marks the subject passed with a "*" symbol.
 *
 * null → use the global default from config/university.php (grace_marks_default).
 * 0   → grace marks explicitly disabled for this subject.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->unsignedTinyInteger('grace_marks')->nullable()->after('min_pi');
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropColumn('grace_marks');
        });
    }
};
