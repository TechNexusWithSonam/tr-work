<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Mark;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\ResultPolicies\DefaultResultPolicy;
use App\ResultPolicies\XmfResultPolicy;
use App\ResultPolicies\XmtXmsResultPolicy;
use App\Services\ElectiveResolver;
use App\Services\ResultValidator;
use App\Services\SubjectResultCalculator;
use Illuminate\Http\Request;

class ResultController extends Controller
{
    private SubjectResultCalculator $calc;
    private ResultValidator         $validator;
    private ElectiveResolver        $electiveResolver;

    public function __construct(
        SubjectResultCalculator $calc,
        ResultValidator $validator,
        ElectiveResolver $electiveResolver
    ) {
        $this->calc             = $calc;
        $this->validator        = $validator;
        $this->electiveResolver = $electiveResolver;
    }

    public function index(Request $request)
    {
        $courses    = Course::orderBy('course_code')->get();
        $courseCode = $request->input('course_code');
        $results        = collect();
        $subjects       = collect();   // full syllabus (all elective variants)
        $headerSubjects = collect();   // one subject per elective group (for table header)
        $course         = null;
        $hasMarks       = false;
        $hasEnrollments = false;

        if ($courseCode) {
            $course   = Course::where('course_code', $courseCode)->first();
            $abPolicy = $course?->ab_policy ?? 'fail';

            $policyKey = $course?->result_policy ?? 'default';
            $policy = match($policyKey) {
                'xmf'    => new XmfResultPolicy(),
                'xmtxms' => new XmtXmsResultPolicy(),
                default  => new DefaultResultPolicy(),
            };

            // Only configured syllabus subjects (sub_no set).
            // All elective variants are loaded so ElectiveResolver can pick the
            // correct one per student; subjects with no sub_no (CSV orphans) are excluded.
            $subjects = Subject::where('course_code', $courseCode)
                ->whereNotNull('sub_no')
                ->orderBy('sub_no')
                ->orderBy('subject_code')
                ->get();

            // Collapsed list — one representative per elective group.
            // Used for the table header so column count matches per-student columns.
            $seen = [];
            $headerSubjects = $subjects->filter(function ($sub) use (&$seen) {
                $group = $sub->elective_group ?? null;
                if (!($sub->is_elective ?? false) || $group === null) {
                    return true;
                }
                if (isset($seen[$group])) return false;
                $seen[$group] = true;
                return true;
            })->values();

            // ── Marks data ────────────────────────────────────────────────────
            $marks    = Mark::where('course_code', $courseCode)->orderBy('roll_no')->get();
            $hasMarks = $marks->isNotEmpty();

            $marksData = [];
            foreach ($marks as $m) {
                $rn = $m->roll_no;
                $marksData[$rn][$m->subject_code] = [
                    'ti'  => (int)$m->ti_marks,
                    'tu'  => (int)$m->tu_marks,
                    'mod' => $m->moderation_marks,
                ];
            }

            // ── Enrollment data ───────────────────────────────────────────────
            $enrollments    = StudentEnrollment::where('course_code', $courseCode)->orderBy('roll_no')->get();
            $hasEnrollments = $enrollments->isNotEmpty();

            $enrollData    = [];
            $enrolledCodes = [];   // roll_no => [subject_code, ...]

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
                $enrolledCodes[$rn][] = (int)$e->subject_code;
            }

            // ── One row per student ───────────────────────────────────────────
            $allRollNos = array_unique(array_merge(
                array_keys($marksData),
                array_keys($enrollData)
            ));
            sort($allRollNos);

            $studentRows = [];

            foreach ($allRollNos as $rn) {
                $enroll  = $enrollData[$rn] ?? null;
                $mks     = $marksData[$rn] ?? [];
                $encodes = array_map('intval', $enrolledCodes[$rn] ?? []);
                $mkcodes = array_map('intval', array_keys($mks));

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

                // Resolve per-student subject list (elective group → one subject)
                $studentSubjects = $this->electiveResolver->resolve($subjects, $encodes, $mkcodes);

                $grandTotal       = 0;
                $sumGPV           = 0;
                $earnedCredits    = 0;
                $anyMandatoryFail = false;
                $anyAbsent        = false;
                $anyGrace         = false;
                $failSubjectNos   = [];
                $passSubjectNos   = [];
                $subjectDetails   = [];

                $sno = 1;
                foreach ($studentSubjects as $sub) {
                    $sc   = $sub->subject_code;
                    $mark = $mks[$sc] ?? null;
                    $att  = $baseRow['attendances'][$sc] ?? null;

                    $tuRaw = $mark ? $mark['tu'] : null;
                    $tiRaw = $mark ? $mark['ti'] : null;
                    $mod   = $mark ? (int)($mark['mod'] ?? 0) : 0;

                    $c = $this->calc->calculate($sub, $tuRaw, $tiRaw, $sno, $mod);

                    if ($c['anyAbsent'])    $anyAbsent = true;
                    if ($c['graceApplied']) $anyGrace  = true;

                    $isElective = $c['isElective'] ?? false;

                    if ($c['fail']) {
                        if (!$isElective) {
                            $anyMandatoryFail = true;
                            $failSubjectNos[] = $sno;
                        }
                    } else {
                        $passSubjectNos[] = $sno;
                        $sumGPV += $c['gpv'];
                        if (!$isElective) {
                            $earnedCredits += $c['credit'];
                        }
                    }

                    $grandTotal += $c['total'];

                    $subjectDetails[$sc] = [
                        'ti'         => $tiRaw,
                        'tu'         => $tuRaw,
                        'mod'        => $mark ? $mark['mod'] : null,
                        'total'      => $c['total'],
                        'attendance' => $att,
                        'calc'       => $c,
                        'gradeDisplay' => '',   // filled after overallPass known
                    ];

                    $sno++;
                }

                $overallPass = !$anyMandatoryFail;

                // Final grade displays (needs overallPass to be definitive)
                foreach ($studentSubjects as $sub) {
                    $sc = $sub->subject_code;
                    $subjectDetails[$sc]['gradeDisplay'] =
                        $policy->subjectGradeDisplay($subjectDetails[$sc]['calc'], $overallPass);
                }

                $totalCrAll = (int)$studentSubjects->sum('credit');
                $sgpa = (!$anyMandatoryFail && $totalCrAll > 0)
                    ? round($sumGPV / $totalCrAll, (int)config('university.sgpa_decimal_places', 2))
                    : 0;

                $resultLabel = $this->calc->overallResultLabel(
                    $overallPass, $anyAbsent, $abPolicy, $anyGrace
                );

                $exemptionNos  = $policy->exemptionNos($failSubjectNos, $passSubjectNos);
                $exemptionText = $policy->exemptionText($failSubjectNos, $passSubjectNos);

                $subCalcOnly = array_map(fn($s) => $s['calc'], $subjectDetails);
                $validationErrors = $this->validator->validate(
                    $subCalcOnly, $totalCrAll, $sgpa, $sumGPV,
                    $earnedCredits, $grandTotal, $overallPass,
                    $exemptionNos, $passSubjectNos, $failSubjectNos,
                    (string)$rn
                );

                $studentRows[] = array_merge($baseRow, [
                    'subjects'          => $subjectDetails,
                    'student_subjects'  => $studentSubjects,  // resolved list for this student
                    'grand_total'       => $grandTotal,
                    'sum_gpv'           => $sumGPV,
                    'earned_credits'    => $earnedCredits,
                    'total_credits'     => $totalCrAll,
                    'sgpa'              => $sgpa,
                    'result_label'      => $resultLabel,
                    'any_fail'          => $anyMandatoryFail,
                    'any_absent'        => $anyAbsent,
                    'any_grace'         => $anyGrace,
                    'fail_subject_nos'  => $failSubjectNos,
                    'pass_subject_nos'  => $passSubjectNos,
                    'exemption_nos'     => $exemptionNos,
                    'exemption_text'    => $exemptionText,
                    'validation_errors' => $validationErrors,
                ]);
            }

            $results = collect($studentRows);
        }

        return view('results.index', compact(
            'courses', 'courseCode', 'course', 'subjects', 'headerSubjects',
            'results', 'hasMarks', 'hasEnrollments'
        ));
    }
}
