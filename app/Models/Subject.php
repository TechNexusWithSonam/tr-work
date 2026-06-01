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
        'max_tu', 'max_ti', 'max_pu', 'max_pi', 'min_marks',
    ];
}
