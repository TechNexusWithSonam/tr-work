<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_enrollments', function (Blueprint $table) {
            $table->id();
            $table->integer('course_code');
            $table->string('exam_type_code', 10)->nullable();
            $table->string('exam_ym_code', 20)->nullable();
            $table->string('stud_regd_number', 50)->nullable();
            $table->string('study_institute_code', 20)->nullable();
            $table->integer('subject_code');
            $table->string('subject_name')->nullable();
            $table->string('subject_type', 5)->nullable();
            $table->integer('sy_code')->nullable();
            $table->integer('centre_code')->nullable();
            $table->string('town_code', 20)->nullable();
            $table->bigInteger('roll_no');
            $table->string('attendance', 5)->nullable();
            $table->string('malpractice', 10)->nullable();
            $table->string('enrollment_no', 30)->nullable();
            $table->string('student_name');
            $table->string('mother_name')->nullable();
            $table->string('abc_id', 30)->nullable();
            $table->string('medium', 20)->nullable();
            $table->string('gender', 10)->nullable();
            $table->string('category', 10)->nullable();
            $table->timestamps();

            $table->index(['course_code', 'roll_no']);
            $table->index(['course_code', 'subject_code', 'roll_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_enrollments');
    }
};
