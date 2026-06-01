<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudentEnrollment extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_code', 'exam_type_code', 'exam_ym_code', 'stud_regd_number',
        'study_institute_code', 'subject_code', 'subject_name', 'subject_type',
        'sy_code', 'centre_code', 'town_code', 'roll_no', 'attendance',
        'malpractice', 'enrollment_no', 'student_name', 'mother_name',
        'abc_id', 'medium', 'gender', 'category',
    ];
}
