<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Mark extends Model
{
    use HasFactory;

    protected $fillable = [
        'centre_code', 'course_code', 'subject_code', 'roll_no',
        'student_name', 'college_code', 'ti_marks', 'tu_marks',
        'moderation_marks', 'exam_type', 'data_type',
    ];
}
