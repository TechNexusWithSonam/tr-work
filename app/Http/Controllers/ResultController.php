<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Mark;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use Illuminate\Http\Request;

class ResultController extends Controller
{
    public function index(Request $request)
    {
        $courses    = Course::orderBy('course_code')->get();
        $courseCode = $request->input('course_code');
        $results    = collect();
        $subjects   = collect();
        $course     = null;
        $hasMarks       = false;
        $hasEnrollments = false;

        if ($courseCode) {
            $course = Course::where('course_code', $courseCode)->first();

            // All subjects for this course (from both marks and enrollments)
            $subjects = Subject::where('course_code', $courseCode)->orderBy('subject_code')->get();

            // --- Marks data ---
            $marks = Mark::where('course_code', $courseCode)->orderBy('roll_no')->get();
            $hasMarks = $marks->isNotEmpty();

            // Keyed: roll_no => [subject_code => [ti, tu, mod, total]]
            // -1 is the sentinel for AB (absent); use max(0,...) for total calculation
            $marksData = [];
            foreach ($marks as $m) {
                $tiVal = max(0, (int) $m->ti_marks);
                $tuVal = max(0, (int) $m->tu_marks);
                $total = $tiVal + $tuVal + ((int) ($m->moderation_marks ?? 0));
                $marksData[$m->roll_no][$m->subject_code] = [
                    'ti'    => (int) $m->ti_marks,   // raw (may be -1 for AB)
                    'tu'    => (int) $m->tu_marks,   // raw (may be -1 for AB)
                    'mod'   => $m->moderation_marks,
                    'total' => $total,
                ];
            }

            // --- Enrollment data ---
            $enrollments = StudentEnrollment::where('course_code', $courseCode)->orderBy('roll_no')->get();
            $hasEnrollments = $enrollments->isNotEmpty();

            // Keyed: roll_no => { profile info, subjects => [subject_code => attendance] }
            $enrollData = [];
            foreach ($enrollments as $e) {
                $rn = $e->roll_no;
                if (!isset($enrollData[$rn])) {
                    $enrollData[$rn] = [
                        'roll_no'          => $e->roll_no,
                        'student_name'     => $e->student_name,
                        'college_code'     => $e->study_institute_code,
                        'centre_code'      => $e->centre_code,
                        'exam_type'        => trim($e->exam_type_code),
                        'category'         => $e->category,
                        'medium'           => $e->medium,
                        'gender'           => $e->gender,
                        'mother_name'      => $e->mother_name,
                        'enrollment_no'    => $e->enrollment_no,
                        'stud_regd_number' => $e->stud_regd_number,
                        'abc_id'           => $e->abc_id,
                        'attendances'      => [],
                    ];
                }
                $enrollData[$rn]['attendances'][$e->subject_code] = $e->attendance;
            }

            // --- Merge: build one row per student ---
            $allRollNos = array_unique(array_merge(
                array_keys($marksData),
                array_keys($enrollData)
            ));
            sort($allRollNos);

            $studentRows = [];
            foreach ($allRollNos as $rn) {
                $enroll = $enrollData[$rn] ?? null;
                $mks    = $marksData[$rn] ?? [];

                // Base info: prefer enrollment profile, fallback to marks
                $baseRow = $enroll ?? [
                    'roll_no'          => $rn,
                    'student_name'     => $marks->firstWhere('roll_no', $rn)?->student_name ?? '',
                    'college_code'     => $marks->firstWhere('roll_no', $rn)?->college_code ?? '',
                    'exam_type'        => $marks->firstWhere('roll_no', $rn)?->exam_type ?? '',
                    'medium'           => null,
                    'gender'           => null,
                    'mother_name'      => null,
                    'enrollment_no'    => null,
                    'stud_regd_number' => null,
                    'attendances'      => [],
                ];

                $grandTotal = 0;
                $subjectDetails = [];
                foreach ($subjects as $sub) {
                    $sc   = $sub->subject_code;
                    $mark = $mks[$sc] ?? null;
                    $att  = $baseRow['attendances'][$sc] ?? null;
                    $subjectDetails[$sc] = [
                        'ti'         => $mark ? $mark['ti']    : null,
                        'tu'         => $mark ? $mark['tu']    : null,
                        'mod'        => $mark ? $mark['mod']   : null,
                        'total'      => $mark ? $mark['total'] : null,
                        'attendance' => $att,
                    ];
                    $grandTotal += $mark ? $mark['total'] : 0;
                }

                $studentRows[] = array_merge($baseRow, [
                    'subjects'    => $subjectDetails,
                    'grand_total' => $grandTotal,
                ]);
            }

            $results = collect($studentRows);
        }

        return view('results.index', compact(
            'courses', 'courseCode', 'course', 'subjects',
            'results', 'hasMarks', 'hasEnrollments'
        ));
    }
}
