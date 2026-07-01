<?php

namespace App\Http\Controllers;

use App\Models\College;
use App\Models\Course;
use App\Models\Mark;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\ResultPolicies\DefaultResultPolicy;
use App\ResultPolicies\ResultPolicy;
use App\ResultPolicies\XmfResultPolicy;
use App\ResultPolicies\XmtXmsResultPolicy;
use App\Services\ElectiveResolver;
use App\Services\ResultValidator;
use App\Services\SubjectResultCalculator;
use Illuminate\Http\Request;

class TRGeneratorController extends Controller
{
    // ── Column geometry ──────────────────────────────────────────────────────
    private const SEP  = 157;   // dashes after leading space
    private const C1   = 15;    // first subject column width
    private const CN   = 13;    // other subject column width
    private const CX   = 10;    // trailing extra column width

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

    public function index()
    {
        $courses = Course::orderBy('course_code')->get();
        return view('trgen.index', compact('courses'));
    }

    public function generate(Request $request)
    {
        $request->validate([
            'course_code'  => 'required|integer',
            'result_date'  => 'required|string|max:20',
            'uni_name'     => 'required|string|max:120',
            'degree_title' => 'required|string|max:120',
            'semester'     => 'required|string|max:60',
            'season'       => 'required|string|max:30',
        ]);

        $courseCode  = (int) $request->input('course_code');
        $resultDate  = strtoupper(trim($request->input('result_date')));
        $uniName     = strtoupper(trim($request->input('uni_name')));
        $degreeTitle = strtoupper(trim($request->input('degree_title')));
        $semester    = strtoupper(trim($request->input('semester')));
        $season      = strtoupper(trim($request->input('season')));

        $course    = Course::where('course_code', $courseCode)->first();
        $policyKey = $request->input('result_policy', $course?->result_policy ?? 'default');
        $abPolicy  = $course?->ab_policy ?? 'fail';

        $policy = match($policyKey) {
            'xmf'    => new XmfResultPolicy(),
            'xmtxms' => new XmtXmsResultPolicy(),
            default  => new DefaultResultPolicy(),
        };

        // Only load subjects that have been placed in the syllabus (sub_no set).
        // CSV-imported subjects that have no sub_no are ignored — they are not
        // part of the configured syllabus for this course.
        $subjects = Subject::where('course_code', $courseCode)
            ->whereNotNull('sub_no')
            ->orderBy('sub_no')
            ->orderBy('subject_code')
            ->get();

        if ($subjects->isEmpty()) {
            return back()->withErrors(['course_code' => 'No subjects found. Configure subjects via Subject Config first.']);
        }

        // Collapse elective groups to one representative per group.
        // Used for header/footer column count and summary totals so they match
        // the per-student column count (each student shows exactly one elective).
        $headerSubjects = $this->collapseElectiveGroups($subjects);

        // Marks keyed by roll_no → subject_code → [tu, ti]
        $marksRaw = Mark::where('course_code', $courseCode)->get();
        $marksMap = [];
        $stuInfo  = [];
        foreach ($marksRaw as $m) {
            $rn = $m->roll_no;
            $marksMap[$rn][$m->subject_code] = ['tu' => $m->tu_marks, 'ti' => $m->ti_marks];
            if (!isset($stuInfo[$rn])) {
                $stuInfo[$rn] = [
                    'name'         => $m->student_name,
                    'college_code' => $m->college_code,
                    'centre_code'  => $m->centre_code,
                    'exam_type'    => trim($m->exam_type),
                ];
            }
        }

        // Enrollment keyed by roll_no
        $enrollMap    = [];
        $enrolledCodes = [];   // roll_no => [subject_code, ...]
        foreach (StudentEnrollment::where('course_code', $courseCode)->get() as $e) {
            $rn = $e->roll_no;
            if (!isset($enrollMap[$rn])) {
                $enrollMap[$rn] = [
                    'mother_name'   => $e->mother_name,
                    'enrollment_no' => $e->enrollment_no,
                    'abc_id'        => $e->abc_id,
                    'medium'        => $e->medium ? strtoupper($e->medium[0]) : '',
                    'gender'        => $e->gender  ? strtoupper($e->gender[0])  : '',
                    'category'      => $e->category,
                ];
            }
            $enrolledCodes[$rn][] = (int)$e->subject_code;
            if (!isset($stuInfo[$rn])) {
                $stuInfo[$rn] = [
                    'name'         => $e->student_name,
                    'college_code' => ltrim($e->study_institute_code, "'"),
                    'centre_code'  => $e->centre_code,
                    'exam_type'    => trim($e->exam_type_code),
                ];
            }
        }

        // Group by college
        $byCollege = [];
        foreach (array_keys($stuInfo) as $rn) {
            $cc = $stuInfo[$rn]['college_code'] ?? 'UNKNOWN';
            $byCollege[$cc][] = $rn;
        }
        ksort($byCollege);
        foreach ($byCollege as &$rns) sort($rns);

        // Totals are based on the collapsed list (one elective slot, not all variants)
        $totalCredits  = $headerSubjects->sum('credit');
        $maxTotalMarks = $headerSubjects->sum(fn($s) => $this->calc->subjectMax($s));
        $minTotalMarks = $headerSubjects->sum(fn($s) => $s->min_marks ?: 20);
        $numSubjects   = $headerSubjects->count();

        // ── Build output ──────────────────────────────────────────────────────
        $out = '';
        $out .= $this->buildSchemePage(
            $subjects, $uniName, $degreeTitle, $semester, $season,
            $numSubjects, $totalCredits, $maxTotalMarks, $minTotalMarks
        );

        $pageNo      = 1;
        $studPerPage = 4;

        foreach ($byCollege as $colCode => $rollNos) {
            $college     = College::where('college_code', $colCode)->first();
            $collegeName = $college?->college_name ?: "COLLEGE CODE {$colCode}";
            $lineNo      = 1;
            $chunks      = array_chunk($rollNos, $studPerPage);

            foreach ($chunks as $chunk) {
                $out .= $this->buildPageHeader(
                    $headerSubjects, $uniName, $degreeTitle, $semester, $season,
                    $resultDate, $pageNo, $colCode, $collegeName,
                    $totalCredits, $maxTotalMarks, $minTotalMarks
                );

                foreach ($chunk as $rn) {
                    $out .= $this->buildStudentBlock(
                        $rn, $lineNo, $subjects,
                        $marksMap[$rn] ?? [],
                        $enrollMap[$rn] ?? null,
                        $stuInfo[$rn]   ?? null,
                        $policy,
                        $abPolicy,
                        array_map('intval', $enrolledCodes[$rn] ?? []),
                        array_map('intval', array_keys($marksMap[$rn] ?? []))
                    );
                    $lineNo++;
                }

                $out .= $this->buildPageFooter($headerSubjects);
                $pageNo++;
            }
        }

        return response($out)
            ->header('Content-Type', 'text/plain; charset=utf-8')
            ->header('Content-Disposition', "attachment; filename=\"TR_Course_{$courseCode}.txt\"");
    }

    // =========================================================================
    // SCHEME OF MARKING
    // =========================================================================
    private function buildSchemePage($subjects, $uni, $degree, $semester, $season, $numSub, $totCr, $maxMark, $minMark): string
    {
        $sep = '   ' . str_repeat('-', 81);
        $t   = "\n";
        $t  .= $this->cen("$uni (FACULTY OF COMMERCE & MANAGEMENT)", 100) . "\n";
        $t  .= $this->cen("SCHEME OF MARKING FOR $semester OF $degree", 100) . "\n";
        $t  .= $this->cen("(CHOICE BASED CREDIT SYSTEM)  ( $season )", 100) . "\n";
        $t  .= "$sep\n";
        $t  .= "   TOTAL SUBJECT : {$numSub}      TOTAL CREDIT : {$totCr}        MAX MARKS : {$maxMark}      MIN MARKS : {$minMark}\n";
        $t  .= "$sep\n\n\n";
        $t  .= str_repeat(' ', 89) . "MAX MARKS       MIN MARK    TOTAL\n";
        $t  .= '   SUBJ   ABBR    ' . str_pad('SUBJECT-NAME', 60) . str_pad('CREDIT', 6)
             . ' TU   TI   PU   PI   TH   PR   TOT  MIN' . "\n";
        $t  .= "$sep\n\n";

        foreach ($subjects as $i => $sub) {
            // Use the configured sub_no so elective alternatives (all sub_no=6)
            // all display as "06" in the scheme, matching the university syllabus.
            $no   = str_pad($sub->sub_no ?? ($i + 1), 2, '0', STR_PAD_LEFT);
            $abbr = str_pad($sub->abbreviation ?: $this->autoAbbr($sub->subject_name), 7);
            $name = str_pad($sub->subject_name ?: '', 60);
            $cr   = str_pad($sub->credit ?: 2, 6);
            $max  = $this->calc->subjectMax($sub);
            $minM = $sub->min_marks ?: 20;
            $fTU  = $sub->max_tu ? str_pad($sub->max_tu, 3, '0', STR_PAD_LEFT) : ' - ';
            $fTI  = $sub->max_ti ? str_pad($sub->max_ti, 3, '0', STR_PAD_LEFT) : ' - ';
            $fPU  = $sub->max_pu ? str_pad($sub->max_pu, 3, '0', STR_PAD_LEFT) : ' - ';
            $fPI  = $sub->max_pi ? str_pad($sub->max_pi, 3, '0', STR_PAD_LEFT) : ' - ';
            $thM  = $sub->max_tu ? str_pad(intval(($sub->max_tu + $sub->max_ti) / 2), 3) : ' - ';
            $prM  = $sub->max_pu ? str_pad(intval(($sub->max_pu + $sub->max_pi) / 2), 3) : ' - ';
            $fTot = str_pad($max, 3, '0', STR_PAD_LEFT);
            $fMin = str_pad($minM, 3, '0', STR_PAD_LEFT);

            $t .= '    ' . $no . '    ' . $abbr . '  '
                . $name . '  ' . $cr . '  '
                . "$fTU  $fTI  $fPU  $fPI  $thM  $prM  $fTot  $fMin\n\n";
        }

        $t .= "$sep\n\n\n";
        $t .= $this->buildGradeTable();
        $t .= "\n\n\n\n\n\n\n\n\n\n";
        return $t;
    }

    // =========================================================================
    // PAGE HEADER
    // =========================================================================
    private function buildPageHeader($subjects, $uni, $degree, $semester, $season, $resDate, $pageNo, $colCode, $colName, $totCr, $maxMark, $minMark): string
    {
        $sep = ' ' . str_repeat('-', self::SEP);
        $t   = "\n";
        $t  .= "           {$uni}, TABULATION REGISTER {$semester} OF {$degree} {$season}\n";
        $t  .= "    (CHOICE BASED CREDIT SYSTEM)    (FACULTY OF COMMERCE & MANAGEMENT)";
        $t  .= "           RESULT DATE # {$resDate}                  P# {$pageNo}\n";
        $t  .= "                   COLLEGE CODE & NAME :- {$colCode} {$colName}\n";
        $t  .= "$sep\n";
        $t  .= " ROLLNO     LN   PRN/ENRL. NO               NAME-OF-THE-CANDIDATE"
             . str_pad('', 20) . "MOTHER'S NAME        CEN  CAT  GENDER MED  INCENTIVE E/S  ABCID (W/H-TYPE)\n";
        $t  .= "$sep\n";

        $n = 1;
        $r1 = $r2 = $r3 = $r4 = $r5 = $r6 = '';

        foreach ($subjects as $i => $sub) {
            $cr   = $sub->credit ?: 2;
            $max  = $this->calc->subjectMax($sub);
            $min  = $sub->min_marks ?: 20;
            $isPR = ($sub->subject_type === 'PR');
            $maxU = $isPR ? ($sub->max_pu ?: 40) : ($sub->max_tu ?: 40);
            $maxI = $isPR ? ($sub->max_pi ?: 10) : ($sub->max_ti ?: 10);
            $extLabel = $isPR ? 'PU' : 'TU';
            $intLabel = $isPR ? 'PI' : 'TI';

            // Row 1: sub number + credit
            $r1 .= $this->col($i, "{$n}(CR:{$cr})");
            // Row 2: subject abbreviation
            $r2 .= $this->col($i, 'SUB');
            // Row 3: max marks per component (EXT|INT)
            $r3 .= $this->col($i, "{$maxU}|{$maxI}");
            // Row 4: minimum total
            $r4 .= $this->col($i, (string)$min);
            // Row 5: display order label — EXT | INT | TOTAL | GR|GP|GPV
            $r5 .= $this->col($i, "{$extLabel}|{$intLabel}|TOT");
            // Row 6: grade display label
            $r6 .= $this->col($i, 'GR|GP|GPV');
            $n++;
        }

        $r1 .= $this->xcol(0, 'TOTAL') . $this->xcol(1, '') . $this->xcol(2, '') . '|';
        $r2 .= $this->xcol(0, 'MARKS') . $this->xcol(1, 'TOTCR/') . $this->xcol(2, '') . '|';
        $r3 .= $this->xcol(0, (string)$maxMark) . $this->xcol(1, 'GP') . $this->xcol(2, 'RESULT') . '|';
        $r4 .= $this->xcol(0, (string)$minMark) . $this->xcol(1, 'SGPA(10)') . $this->xcol(2, '') . '|';
        $r5 .= $this->xcol(0, '') . $this->xcol(1, '') . $this->xcol(2, '') . '|';
        $r6 .= $this->xcol(0, '') . $this->xcol(1, '') . $this->xcol(2, '') . '|';

        $t .= " $r1\n $r2\n $r3\n $r4\n $r5\n $r6\n";
        $t .= "$sep\n";
        return $t;
    }

    // =========================================================================
    // STUDENT BLOCK
    // =========================================================================
    private function buildStudentBlock(
        $rn, $ln, $subjects, array $marks,
        ?array $enroll, ?array $info,
        ResultPolicy $policy, string $abPolicy,
        array $enrolledCodes = [],
        array $marksCodes    = []
    ): string {
        $name    = strtoupper($info['name']   ?? '');
        $centre  = $info['centre_code']        ?? '';
        $mother  = strtoupper($enroll['mother_name']   ?? '');
        $enrolNo = $enroll['enrollment_no'] ?? '';
        $abcid   = $enroll['abc_id']        ?? '';
        $gender  = $enroll['gender']        ?? '';
        $medium  = $enroll['medium']        ?? '';
        $cat     = $enroll['category']      ?? '';

        $line1 = sprintf(
            "  %-9s %-4s%-24s  %-41s %-18s %-4s %-3s  %-3s  %-4s %-9s %-4s %-16s",
            $rn, $ln, $enrolNo, $name, $mother, $centre, $cat, $gender, $medium, '', '', $abcid
        );

        // Resolve per-student subject list (elective group → single chosen subject)
        $studentSubjects = $this->electiveResolver->resolve($subjects, $enrolledCodes, $marksCodes);

        // ── Per-subject calculations (using resolved list only) ───────────────
        $subCalc          = [];
        $totalGPV         = 0;
        $earnedCredit     = 0;
        $anyStudentAbsent = false;
        $anyGrace         = false;
        $failSubjects     = [];
        $passSubjectNos   = [];

        $i = 1;
        foreach ($studentSubjects as $sub) {
            $sc    = $sub->subject_code;
            $tuRaw = isset($marks[$sc]) ? (int)$marks[$sc]['tu'] : null;
            $tiRaw = isset($marks[$sc]) ? (int)$marks[$sc]['ti'] : null;

            $c = $this->calc->calculate($sub, $tuRaw, $tiRaw, $i);
            $subCalc[$sc] = $c;

            if ($c['anyAbsent'])    $anyStudentAbsent = true;
            if ($c['graceApplied']) $anyGrace         = true;

            $isElective = $c['isElective'] ?? false;

            if ($c['fail']) {
                if (!$isElective) $failSubjects[] = $i;
            } else {
                $passSubjectNos[] = $i;
                $totalGPV += $c['gpv'];
                if (!$isElective) $earnedCredit += $c['credit'];
            }
            $i++;
        }

        $overallPass = empty($failSubjects);
        $totalCrAll  = (int) $studentSubjects->sum('credit');
        $sgpa        = ($overallPass && $totalCrAll > 0)
                     ? round($totalGPV / $totalCrAll, (int)config('university.sgpa_decimal_places', 2))
                     : null;
        $resultLabel = $this->calc->overallResultLabel($overallPass, $anyStudentAbsent, $abPolicy, $anyGrace);

        // ── DISPLAY ORDER: External | Internal | Total | Grade | GP | GPV ────
        // Row A: subject abbreviations
        $abbLine = '';
        foreach ($studentSubjects->values() as $idx => $sub) {
            $abbLine .= $this->col($idx, $sub->abbreviation ?: $this->autoAbbr($sub->subject_name));
        }
        $crDisplay = $overallPass
                   ? (string)$totalCrAll
                   : ($earnedCredit > 0 ? "{$earnedCredit}/{$totalCrAll}" : "0/{$totalCrAll}");
        $abbLine .= $this->xcol(0, '') . $this->xcol(1, $crDisplay) . $this->xcol(2, '') . '|';

        // Row B: External | Internal marks
        $extIntLine = '';
        foreach ($studentSubjects->values() as $idx => $sub) {
            $sc = $sub->subject_code;
            $c  = $subCalc[$sc];
            $extDisp = ($c['externalAbsent'] || $c['externalMarks'] === null) ? 'AB' : str_pad((string)$c['externalMarks'], 2);
            $intDisp = ($c['internalAbsent'] || $c['internalMarks'] === null) ? 'AB' : str_pad((string)$c['internalMarks'], 2);
            $extIntLine .= $this->col($idx, "{$extDisp} | {$intDisp}");
        }
        $extIntLine .= $this->xcol(0, '') . $this->xcol(1, $totalGPV > 0 ? (string)$totalGPV : '') . $this->xcol(2, '') . '|';

        // Row C: Subject Totals  (AB# / NN# / NN* / NN)
        $totLine = '';
        foreach ($studentSubjects->values() as $idx => $sub) {
            $sc = $sub->subject_code;
            $c  = $subCalc[$sc];
            if ($c['anyAbsent'] && $c['externalMarks'] === null && $c['internalMarks'] === null) {
                $val = 'AB#';
            } elseif ($c['fail']) {
                $val = $c['total'] . '#';
            } elseif ($c['graceApplied']) {
                $val = $c['total'] . '*';
            } else {
                $val = (string)$c['total'];
            }
            $totLine .= $this->col($idx, $val);
        }
        $grandTotal = array_sum(array_column($subCalc, 'total'));
        $totLine .= $this->xcol(0, $overallPass ? (string)$grandTotal : '')
                  . $this->xcol(1, $overallPass && $sgpa !== null ? number_format($sgpa, (int)config('university.sgpa_decimal_places', 2)) : '')
                  . $this->xcol(2, $resultLabel) . '|';

        // Row D: Grade | GP | GPV
        $gradeLine = '';
        foreach ($studentSubjects->values() as $idx => $sub) {
            $sc  = $sub->subject_code;
            $val = $policy->subjectGradeDisplay($subCalc[$sc], $overallPass);
            $gradeLine .= $this->col($idx, $val);
        }
        $gradeLine .= $this->xcol(0, '') . $this->xcol(1, '') . $this->xcol(2, '') . '|';

        // Row E: empty spacer
        $emptyLine = '';
        foreach ($studentSubjects->values() as $idx => $sub) {
            $emptyLine .= $this->col($idx, '');
        }
        $emptyLine .= $this->xcol(0, '') . $this->xcol(1, '') . $this->xcol(2, '') . '|';

        // Row F: Exemption
        $exemptText = $policy->exemptionText($failSubjects, $passSubjectNos);

        $sep = ' ' . str_repeat('-', self::SEP);

        return " $line1\n\n $abbLine\n $extIntLine\n $totLine\n $gradeLine\n $emptyLine\n"
             . str_repeat(' ', 106) . $exemptText . "\n"
             . "$sep\n";
    }

    // =========================================================================
    // PAGE FOOTER
    // =========================================================================
    private function buildPageFooter($subjects): string
    {
        $n   = 1;
        $leg = [];
        foreach ($subjects as $sub) {
            $abbr  = $sub->abbreviation ?: $this->autoAbbr($sub->subject_name);
            $name  = $sub->subject_name ?: '';
            $leg[] = "$n ($abbr) $name";
            $n++;
        }
        $t    = "\n\n\n";
        $line = '   ';
        foreach ($leg as $entry) {
            if (strlen($line) + strlen($entry) + 3 > 120) {
                $t   .= rtrim($line) . "\n";
                $line = '   ';
            }
            $line .= $entry . ' , ';
        }
        $t .= rtrim($line, ' , ') . "\n\n";

        // Symbols legend — from config so it stays in sync
        $symbols = config('university.symbols', []);
        $legendParts = [];
        foreach ($symbols as $sym => $meaning) {
            $legendParts[] = "{$sym}={$meaning}";
        }
        $t .= '   ' . implode(', ', $legendParts) . "\n";
        $t .= "   CR-CREDIT, GP-GRADE POINT, GPV-GRADE POINT VALUE (CREDIT X GRADE POINT), SGPA-SEM GRADE POINT AVERAGE\n";
        $t .= '  ' . str_repeat('-', self::SEP - 1) . "\n\n";
        return $t;
    }

    // =========================================================================
    // GRADE TABLE
    // =========================================================================
    private function buildGradeTable(): string
    {
        $t  = "   CRITERIA FOR AWARD OF GRADES :\n";
        $t .= "   |-------|-------------------|----------------------|------------------|" . "\n";
        $t .= "   | GRADE |  GRADE POINT      |     MARKS RANGE      | PERFORMANCE      |" . "\n";
        $t .= "   |-------|-------------------|----------------------|------------------|" . "\n";

        $gradeTable = config('university.grades', []);
        $performance = [
            'O' => 'OUTSTANDING', 'A+' => 'EXCELLENT', 'A' => 'VERY GOOD',
            'B+' => 'GOOD', 'B' => 'FAIR', 'C' => 'AVERAGE', 'P' => 'PASS', 'F' => 'FAIL',
        ];

        foreach ($gradeTable as [$min, $max, $grade, $gp]) {
            $range = ($grade === 'F') ? '  BELOW ' . ($min + 1) . str_repeat(' ', 7) : str_pad("{$max} - {$min}", 20);
            $perf  = str_pad($performance[$grade] ?? '', 16);
            $grStr = str_pad($grade, 5);
            $gpStr = str_pad((string)$gp, 17);
            $t .= "   | {$grStr} | {$gpStr} | {$range} | {$perf} |\n";
        }

        $t .= "   |  AB   |       00          |        ABSENT        | ABSENT           |\n";
        $t .= "   |------|--------------------|----------------------|------------------|\n";
        return $t;
    }

    // =========================================================================
    // COLUMN HELPERS
    // =========================================================================

    private function col(int $idx, string $text): string
    {
        $w = ($idx === 0) ? self::C1 : self::CN;
        return $this->center($text, $w) . '|';
    }

    private function xcol(int $idx, string $text): string
    {
        return $this->center($text, self::CX) . (($idx < 2) ? '|' : '');
    }

    private function center(string $text, int $width): string
    {
        return str_pad($text, $width, ' ', STR_PAD_BOTH);
    }

    private function cen(string $text, int $totalWidth): string
    {
        $pad = max(0, ($totalWidth - strlen($text)) / 2);
        return str_repeat(' ', (int)$pad) . $text;
    }

    // =========================================================================
    // ELECTIVE COLLAPSE
    // =========================================================================

    /**
     * Return a copy of the subject list with elective groups collapsed to one
     * representative subject per group (the first one encountered).
     *
     * The full list is used for the Scheme of Marking body (all alternatives shown).
     * The collapsed list is used for page headers, footers, and summary totals so
     * the column count matches the per-student resolved column count.
     */
    private function collapseElectiveGroups(\Illuminate\Support\Collection $subjects): \Illuminate\Support\Collection
    {
        $seen = [];
        return $subjects->filter(function ($sub) use (&$seen) {
            $group = $sub->elective_group ?? null;
            if (!($sub->is_elective ?? false) || $group === null) {
                return true;
            }
            if (isset($seen[$group])) {
                return false;
            }
            $seen[$group] = true;
            return true;
        })->values();
    }

    // =========================================================================
    // AUTO-ABBREVIATION
    // =========================================================================
    private function autoAbbr(?string $name): string
    {
        if (!$name) return 'SUB';
        $words = preg_split('/\s+/', trim($name));
        $abbr  = '';
        foreach ($words as $w) {
            if (strlen($abbr) >= 5) break;
            $abbr .= strtoupper($w[0]);
        }
        return $abbr ?: 'SUB';
    }
}
