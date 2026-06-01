<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marks', function (Blueprint $table) {
            $table->id();
            $table->integer('centre_code');
            $table->integer('course_code');
            $table->integer('subject_code');
            $table->bigInteger('roll_no');
            $table->string('student_name');
            $table->string('college_code', 20);
            $table->integer('ti_marks')->default(0);
            $table->integer('tu_marks')->default(0);
            $table->integer('moderation_marks')->nullable();
            $table->string('exam_type', 5)->default('R');
            $table->string('data_type', 50)->default('Valuation');
            $table->timestamps();

            $table->index(['course_code', 'roll_no']);
            $table->index(['centre_code', 'course_code', 'subject_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marks');
    }
};
