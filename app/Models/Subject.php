<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Subject extends Model
{
    use HasFactory;

    protected $fillable = [
        'subject_code', 'subject_name', 'course_code',
        'sub_no', 'abbreviation', 'credit', 'subject_type',
        'max_tu', 'max_ti', 'max_pu', 'max_pi',
        'min_marks', 'min_tu', 'min_ti', 'min_pu', 'min_pi',
        'grace_marks', 'is_elective', 'pxm_eligible', 'elective_group',
    ];

    protected $casts = [
        'is_elective'  => 'boolean',
        'pxm_eligible' => 'boolean',
    ];
}
