<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->unsignedTinyInteger('sub_no')->nullable()->after('course_code');
            $table->string('abbreviation', 10)->nullable()->after('sub_no');
            $table->unsignedTinyInteger('credit')->default(2)->after('abbreviation');
            $table->string('subject_type', 5)->default('TH')->after('credit'); // TH or PR
            $table->unsignedTinyInteger('max_tu')->nullable()->after('subject_type');
            $table->unsignedTinyInteger('max_ti')->nullable()->after('max_tu');
            $table->unsignedTinyInteger('max_pu')->nullable()->after('max_ti');
            $table->unsignedTinyInteger('max_pi')->nullable()->after('max_pu');
            $table->unsignedTinyInteger('min_marks')->default(20)->after('max_pi');
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropColumn(['sub_no','abbreviation','credit','subject_type','max_tu','max_ti','max_pu','max_pi','min_marks']);
        });
    }
};
