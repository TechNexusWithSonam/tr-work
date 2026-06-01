<?php

namespace App\Http\Controllers;

use App\Models\College;
use App\Models\Course;
use App\Models\Mark;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use Illuminate\Http\Request;

class TRGeneratorController extends Controller
{
    // ── Grade table ──────────────────────────────────────────────────────────
    private static array $GRADES = [
        [90, 100, 'O',  10],
        [80,  89, 'A+',  9],
        [70,  79, 'A',   8],
        [60,  69, 'B+',  7],
        [55,  59, 'B',   6],
        [50,  54, 'C',   5],
        [40,  49, 'P',   4],
        [ 0,  39, 'F',   0],
    ];

    // ── Column geometry ──────────────────────────────────────────────────────
    private const SEP  = 157;    // dashes after leading space
    private const C1   = 15;     // first subject column width
    private const CN   = 13;     // other subject column width
    private const CX   = 10;     // trailing extra column width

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

        // Subjects ordered by sub_no then subject_code
        $subjects = Subject::where('course_code', $courseCode)
            ->orderByRaw('COALESCE(sub_no, 999), subject_code')
            ->get();

        if ($subjects->isEmpty()) {
            return back()->withErrors(['course_code' => 'No subjects found. Upload enrollment CSV first.']);
        }

        // Marks keyed by roll_no → subject_code → [tu, ti]
        $marksRaw = Mark::where('course_code', $courseCode)->get();
        $marksMap = [];
        $stuInfo  = []; // roll_no → {name, college_code, centre_code, exam_type}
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

        // Enrollment keyed by roll_no (first record wins for profile)
        $enrollMap = [];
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
            if (!isset($stuInfo[$rn])) {
                $stuInfo[$rn] = [
                    'name'         => $e->student_name,
                    'college_code' => ltrim($e->study_institute_code, "'"),
                    'centre_code'  => $e->centre_code,
                    'exam_type'    => trim($e->exam_type_code),
                ];
            }
        }

        // Group by college (sorted by college code, then roll_no)
        $byCollege = [];
        foreach (array_keys($stuInfo) as $rn) {
            $cc = $stuInfo[$rn]['college_code'] ?? 'UNKNOWN';
            $byCollege[$cc][] = $rn;
        }
        ksort($byCollege);
        foreach ($byCollege as &$rns) sort($rns);

        // Subject totals for scheme page
        $totalCredits  = $subjects->sum('credit');
        $maxTotalMarks = $subjects->sum(fn($s) => $this->subjectMax($s));
        $minTotalMarks = $subjects->sum(fn($s) => $s->min_marks ?: 20);
        $numSubjects   = $subjects->count();

        // ── Build output ──────────────────────────────────────────────────────
        $out = '';

        // Scheme of marking (first page)
        $out .= $this->buildSchemePage(
            $subjects, $uniName, $degreeTitle, $semester, $season,
            $numSubjects, $totalCredits, $maxTotalMarks, $minTotalMarks
        );

        $pageNo  = 1;
        $studPerPage = 4;

        foreach ($byCollege as $colCode => $rollNos) {
            $college     = College::where('college_code', $colCode)->first();
            $collegeName = $college?->college_name ?: "COLLEGE CODE {$colCode}";
            $lineNo      = 1;
            $chunks      = array_chunk($rollNos, $studPerPage);

            foreach ($chunks as $chunk) {
                $out .= $this->buildPageHeader(
                    $subjects, $uniName, $degreeTitle, $semester, $season,
                    $resultDate, $pageNo, $colCode, $collegeName,
                    $totalCredits, $maxTotalMarks, $minTotalMarks
                );

                foreach ($chunk as $rn) {
                    $out .= $this->buildStudentBlock(
                        $rn, $lineNo, $subjects,
                        $marksMap[$rn] ?? [],
                        $enrollMap[$rn] ?? null,
                        $stuInfo[$rn] ?? null
                    );
                    $lineNo++;
                }

                $out .= $this->buildPageFooter($subjects);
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

        $no = 1;
        foreach ($subjects as $sub) {
            $abbr    = str_pad($sub->abbreviation ?: $this->autoAbbr($sub->subject_name), 7);
            $name    = str_pad($sub->subject_name ?: '', 60);
            $cr      = str_pad($sub->credit ?: 2, 6);
            $max     = $this->subjectMax($sub);
            $minM    = $sub->min_marks ?: 20;
            $fTU = $sub->max_tu ? str_pad($sub->max_tu, 3, '0', STR_PAD_LEFT) : ' - ';
            $fTI = $sub->max_ti ? str_pad($sub->max_ti, 3, '0', STR_PAD_LEFT) : ' - ';
            $fPU = $sub->max_pu ? str_pad($sub->max_pu, 3, '0', STR_PAD_LEFT) : ' - ';
            $fPI = $sub->max_pi ? str_pad($sub->max_pi, 3, '0', STR_PAD_LEFT) : ' - ';
            $thM = $sub->max_tu ? str_pad(intval(($sub->max_tu + $sub->max_ti) / 2), 3) : ' - ';
            $prM = $sub->max_pu ? str_pad(intval(($sub->max_pu + $sub->max_pi) / 2), 3) : ' - ';
            $fTot = str_pad($max, 3, '0', STR_PAD_LEFT);
            $fMin = str_pad($minM, 3, '0', STR_PAD_LEFT);

            $t .= '    ' . str_pad($no, 2, '0', STR_PAD_LEFT) . '    ' . $abbr . '  '
                . $name . '  ' . $cr . '  '
                . "$fTU  $fTI  $fPU  $fPI  $thM  $prM  $fTot  $fMin\n\n";
            $no++;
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

        // Column header rows
        $n = 1;
        $r1 = $r2 = $r3 = $r4 = $r5 = '';
        foreach ($subjects as $i => $sub) {
            $cr   = $sub->credit ?: 2;
            $max  = $this->subjectMax($sub);
            $min  = $sub->min_marks ?: 20;
            $isPR = ($sub->subject_type === 'PR');
            $maxU = $isPR ? ($sub->max_pu ?: 40) : ($sub->max_tu ?: 40);
            $maxI = $isPR ? ($sub->max_pi ?: 10) : ($sub->max_ti ?: 10);

            $r1 .= $this->col($i, "{$n}(CR:{$cr})");
            $r2 .= $this->col($i, 'SUB');
            $r3 .= $this->col($i, "{$maxU}|{$maxI}");
            $r4 .= $this->col($i, (string)$min);
            $r5 .= $this->col($i, 'GR|GP|GPV');
            $n++;
        }
        // Extra cols
        $r1 .= $this->xcol(0, 'TOTAL') . $this->xcol(1, '') . $this->xcol(2, '') . '|';
        $r2 .= $this->xcol(0, 'MARKS') . $this->xcol(1, 'TOTCR/') . $this->xcol(2, '') . '|';
        $r3 .= $this->xcol(0, (string)$maxMark) . $this->xcol(1, 'GP') . $this->xcol(2, 'RESULT') . '|';
        $r4 .= $this->xcol(0, (string)$minMark) . $this->xcol(1, 'SGPA(10)') . $this->xcol(2, '') . '|';
        $r5 .= $this->xcol(0, '') . $this->xcol(1, '') . $this->xcol(2, '') . '|';

        $t .= " $r1\n $r2\n $r3\n $r4\n $r5\n";
        $t .= "$sep\n";
        return $t;
    }

    // =========================================================================
    // STUDENT BLOCK
    // =========================================================================
    private function buildStudentBlock($rn, $ln, $subjects, array $marks, ?array $enroll, ?array $info): string
    {
        $name    = strtoupper($info['name']   ?? '');
        $college = $info['college_code']       ?? '';
        $centre  = $info['centre_code']        ?? '';
        $mother  = strtoupper($enroll['mother_name']   ?? '');
        $enrolNo = $enroll['enrollment_no'] ?? '';
        $abcid   = $enroll['abc_id']        ?? '';
        $gender  = $enroll['gender']        ?? '';
        $medium  = $enroll['medium']        ?? '';
        $cat     = $enroll['category']      ?? '';

        // Line 1: student header
        $line1 = sprintf(
            "  %-9s %-4s%-24s  %-41s %-18s %-4s %-3s  %-3s  %-4s %-9s %-4s %-16s",
            $rn, $ln, $enrolNo, $name, $mother, $centre, $cat, $gender, $medium, '', '', $abcid
        );

        // Compute per-subject calculations
        $subCalc = [];
        $totalMarks = 0;
        $totalGPV   = 0;
        $totalCredit = 0;
        $failSubjects = [];
        $xmfSubjects  = [];

        $i = 1;
        foreach ($subjects as $sub) {
            $sc       = $sub->subject_code;
            $tuRaw    = $marks[$sc]['tu'] ?? null;
            $tiRaw    = $marks[$sc]['ti'] ?? null;
            $isPR     = ($sub->subject_type === 'PR');
            $maxMarks = $this->subjectMax($sub);
            $minMarks = $sub->min_marks ?: 20;
            $credit   = $sub->credit ?: 2;

            // -1 is the AB (absent) sentinel stored by CsvUploadController
            $tuAbsent = ($tuRaw !== null && (int)$tuRaw < 0);
            $tiAbsent = ($tiRaw !== null && (int)$tiRaw < 0);
            $anyAbsent = $tuAbsent || $tiAbsent;

            if ($tuRaw === null && $tiRaw === null) {
                // No marks row in DB at all
                $subCalc[$sc] = [
                    'tuRaw' => null, 'tiRaw' => null,
                    'tu' => null, 'ti' => null, 'total' => 0,
                    'grade' => 'F', 'gp' => 0, 'gpv' => 0, 'fail' => true,
                    'tuAbsent' => false, 'tiAbsent' => false, 'anyAbsent' => true,
                    'isPR' => $isPR, 'credit' => $credit,
                    'maxMarks' => $maxMarks, 'subNo' => $i,
                ];
                $failSubjects[] = $i;
            } else {
                $tuVal = max(0, (int)($tuRaw ?? 0));
                $tiVal = max(0, (int)($tiRaw ?? 0));
                $total = $tuVal + $tiVal;
                $pct   = $maxMarks > 0 ? ($total / $maxMarks) * 100 : 0;
                [$grade, $gp] = $this->gradeFor($pct);
                $gpv  = $gp * $credit;
                $fail = ($total < $minMarks);
                if ($fail) $failSubjects[] = $i;

                $subCalc[$sc] = [
                    'tuRaw' => $tuRaw, 'tiRaw' => $tiRaw,
                    'tu' => $tuVal, 'ti' => $tiVal, 'total' => $total,
                    'grade' => $grade, 'gp' => $gp, 'gpv' => $gpv, 'fail' => $fail,
                    'tuAbsent' => $tuAbsent, 'tiAbsent' => $tiAbsent, 'anyAbsent' => $anyAbsent,
                    'isPR' => $isPR, 'credit' => $credit, 'maxMarks' => $maxMarks,
                    'subNo' => $i,
                ];
                if (!$fail) {
                    $totalMarks  += $total;
                    $totalGPV    += $gpv;
                    $totalCredit += $credit;
                }
            }
            $i++;
        }

        $pass        = empty($failSubjects);
        $totalCrAll  = (int) $subjects->sum('credit');
        $sgpa        = ($pass && $totalCrAll > 0) ? round($totalGPV / $totalCrAll, 2) : null;

        // Row 2: blank
        $line2 = '';

        // Row 3: abbreviation row — summary col 1 shows total credits when pass
        $abbLine = '';
        foreach ($subjects as $i => $sub) {
            $abbLine .= $this->col($i, $sub->abbreviation ?: $this->autoAbbr($sub->subject_name));
        }
        $abbLine .= $this->xcol(0, '') . $this->xcol(1, $pass ? (string)$totalCrAll : '') . $this->xcol(2, '') . '|';

        // Row 4: TU | TI marks (use AB when raw value < 0)
        $marksLine = '';
        foreach ($subjects as $i => $sub) {
            $sc   = $sub->subject_code;
            $calc = $subCalc[$sc];
            if ($calc['tu'] === null && $calc['ti'] === null) {
                $val = 'AB | AB';
            } else {
                $tuStr = $calc['tuAbsent'] ? 'AB' : str_pad((string)($calc['tu'] ?? 0), 2, ' ', STR_PAD_LEFT);
                $tiStr = $calc['tiAbsent'] ? 'AB' : str_pad((string)($calc['ti'] ?? 0), 2, ' ', STR_PAD_LEFT);
                $val   = "$tuStr | $tiStr";
            }
            $marksLine .= $this->col($i, $val);
        }
        $marksLine .= $this->xcol(0, '') . $this->xcol(1, $pass ? (string)$totalGPV : '') . $this->xcol(2, '') . '|';

        // Row 5: totals per subject (# suffix = fail)
        $totLine = '';
        foreach ($subjects as $i => $sub) {
            $sc   = $sub->subject_code;
            $calc = $subCalc[$sc];
            if ($calc['tu'] === null && $calc['ti'] === null) {
                $val = '0#';
            } elseif ($calc['fail']) {
                $val = $calc['total'] . '#';
            } else {
                $val = (string)$calc['total'];
            }
            $totLine .= $this->col($i, $val);
        }
        $grandTotal = array_sum(array_column($subCalc, 'total'));
        $totLine .= $this->xcol(0, $pass ? (string)$grandTotal : '')
                  . $this->xcol(1, $pass && $sgpa !== null ? number_format($sgpa, 2) : '')
                  . $this->xcol(2, $pass ? 'PASS' : 'FAIL') . '|';

        // Row 6: grades — summary cols all blank (SGPA is in totLine)
        $gradeLine = '';
        foreach ($subjects as $i => $sub) {
            $sc   = $sub->subject_code;
            $calc = $subCalc[$sc];
            $val  = "{$calc['grade']}|{$calc['gp']}|{$calc['gpv']}";
            $gradeLine .= $this->col($i, $val);
        }
        $gradeLine .= $this->xcol(0, '') . $this->xcol(1, '') . $this->xcol(2, '') . '|';

        // Row 7: empty with pipes
        $emptyLine = '';
        foreach ($subjects as $i => $sub) {
            $emptyLine .= $this->col($i, '');
        }
        $emptyLine .= $this->xcol(0, '') . $this->xcol(1, '') . $this->xcol(2, '') . '|';

        // Row 8: exemption
        $exemptText = empty($failSubjects)
            ? 'EXEMPTION : NIL. EXEMPTION'
            : 'EXEMPTION : ' . implode(', ', $failSubjects);

        $sep = ' ' . str_repeat('-', self::SEP);

        return " $line1\n\n $abbLine\n $marksLine\n $totLine\n $gradeLine\n $emptyLine\n"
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
        // Wrap legend into lines of ~120 chars
        $t   = "\n\n\n";
        $line = '   ';
        foreach ($leg as $entry) {
            if (strlen($line) + strlen($entry) + 3 > 120) {
                $t   .= rtrim($line) . "\n";
                $line = '   ';
            }
            $line .= $entry . ' , ';
        }
        $t .= rtrim($line, ' , ') . "\n\n";
        $t .= "   XMF-FULL EXEMPTION, XMT-EXEMPTED IN UNIV. ASSESSMENT, XMS-EXEMPTED IN COLLEGE ASSESMENT, PXM-PREVIOUS EXEMPTION, AB=ABSENT, #=FAIL, GR-GRADE\n";
        $t .= "  CR-CREDIT, GP-GRADE POINT, GPV-GRADE POINT VALUE (CREDIT X GRADE POINT), SCR-SUM OF CREDITS, SGPV-SUM OF CREDITS X GRADE POINTS, SGPA-SEM GRADE POINT\n";
        $t .= '  ' . str_repeat('-', self::SEP - 1) . "\n\n";
        return $t;
    }

    // =========================================================================
    // GRADE TABLE
    // =========================================================================
    private function buildGradeTable(): string
    {
        $t  = "   CRITERIA FOR AWARD OF GRADES :\n";
        $t .= "   |-------|-------------------|----------------------|------------------|\n";
        $t .= "   | GRADE |  GRADE POINT      |     MARKS RANGE      | PERFORMANCE      |\n";
        $t .= "   |-------|-------------------|----------------------|------------------|\n";
        $t .= "   |   O   |       10          |       100 - 90       | OUTSTANDING      |\n";
        $t .= "   |  A+   |       09          |       89 - 80        | EXCELLENT        |\n";
        $t .= "   |   A   |       08          |       79 - 70        | VERY GOOD        |\n";
        $t .= "   |  B+   |       07          |       69 - 60        | GOOD             |\n";
        $t .= "   |   B   |       06          |       59 - 55        | FAIR             |\n";
        $t .= "   |   C   |       05          |       54 - 50        | AVERAGE          |\n";
        $t .= "   |   P   |       04          |       49 - 40        | PASS             |\n";
        $t .= "   |   F   |       00          |       BELOW 40       | FAIL             |\n";
        $t .= "   |  AB   |       00          |        ABSENT        | ABSENT           |\n";
        $t .= "   |------|--------------------|----------------------|------------------|\n";
        return $t;
    }

    // =========================================================================
    // COLUMN HELPERS
    // =========================================================================

    // Format a subject column (first=C1 wide, rest=CN wide), centered
    private function col(int $idx, string $text): string
    {
        $w = ($idx === 0) ? self::C1 : self::CN;
        return $this->center($text, $w) . '|';
    }

    // Format one of the 3 trailing extra columns (CX wide), centered
    private function xcol(int $idx, string $text): string
    {
        return $this->center($text, self::CX) . (($idx < 2) ? '|' : '');
    }

    // Center text in given width; extra space goes to right (STR_PAD_BOTH default)
    private function center(string $text, int $width): string
    {
        return str_pad($text, $width, ' ', STR_PAD_BOTH);
    }

    // Center text in total line width (for page header text)
    private function cen(string $text, int $totalWidth): string
    {
        $pad = max(0, ($totalWidth - strlen($text)) / 2);
        return str_repeat(' ', (int)$pad) . $text;
    }

    // =========================================================================
    // CALCULATION HELPERS
    // =========================================================================

    private function subjectMax(Subject $sub): int
    {
        $th = ($sub->max_tu ?? 0) + ($sub->max_ti ?? 0);
        $pr = ($sub->max_pu ?? 0) + ($sub->max_pi ?? 0);
        $m  = $th + $pr;
        return $m > 0 ? $m : 50; // default 50 if not configured
    }

    private function gradeFor(float $pct): array
    {
        foreach (self::$GRADES as [$min, $max, $grade, $gp]) {
            if ($pct >= $min && $pct <= $max) return [$grade, $gp];
        }
        return ['F', 0];
    }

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
