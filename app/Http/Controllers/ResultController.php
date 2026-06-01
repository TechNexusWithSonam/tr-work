<?php

namespace App\Http\Controllers;

use App\Models\Mark;
use App\Models\Course;
use App\Models\Subject;
use Illuminate\Http\Request;

class ResultController extends Controller
{
    public function index(Request $request)
    {
        $courses = Course::orderBy('course_code')->get();
        $courseCode = $request->input('course_code');
        $results = collect();
        $subjects = collect();
        $course = null;

        if ($courseCode) {
            $course = Course::where('course_code', $courseCode)->first();
            $subjects = Subject::where('course_code', $courseCode)->orderBy('subject_code')->get();

            // Get all marks for this course, grouped by student
            $marks = Mark::where('course_code', $courseCode)
                ->orderBy('roll_no')
                ->get();

            // Pivot: roll_no => [subject_code => [ti, tu, total], ...]
            $studentData = [];
            foreach ($marks as $mark) {
                $rn = $mark->roll_no;
                if (!isset($studentData[$rn])) {
                    $studentData[$rn] = [
                        'roll_no'      => $mark->roll_no,
                        'student_name' => $mark->student_name,
                        'college_code' => $mark->college_code,
                        'exam_type'    => $mark->exam_type,
                        'subjects'     => [],
                    ];
                }
                $total = $mark->ti_marks + $mark->tu_marks + ($mark->moderation_marks ?? 0);
                $studentData[$rn]['subjects'][$mark->subject_code] = [
                    'ti'    => $mark->ti_marks,
                    'tu'    => $mark->tu_marks,
                    'mod'   => $mark->moderation_marks,
                    'total' => $total,
                ];
            }

            // Compute grand total per student
            foreach ($studentData as &$sd) {
                $grand = 0;
                foreach ($sd['subjects'] as $sub) {
                    $grand += $sub['total'];
                }
                $sd['grand_total'] = $grand;
            }

            $results = collect(array_values($studentData));
        }

        return view('results.index', compact('courses', 'courseCode', 'course', 'subjects', 'results'));
    }
}
