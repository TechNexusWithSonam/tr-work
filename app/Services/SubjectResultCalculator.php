<?php

namespace App\Services;

use App\Models\Subject;

/**
 * Centralized, configurable subject-level result calculation engine.
 *
 * DISPLAY ORDER (canonical, per spec)
 * ------------------------------------
 * 1. External Marks  (TU for Theory, PU for Practical)
 * 2. Internal Marks  (TI for Theory, PI for Practical)
 * 3. Subject Total
 * 4. Grade
 * 5. Grade Point (GP)
 * 6. Grade Point Value (GPV = Credit × GP)
 *
 * GRADE TABLE (CBCS) — configurable via config/university.php
 * -----------------------------------------------------------
 *  90-100 → O  / 10   OUTSTANDING
 *  80-89  → A+ /  9   EXCELLENT
 *  70-79  → A  /  8   VERY GOOD
 *  60-69  → B+ /  7   GOOD
 *  55-59  → B  /  6   FAIR
 *  50-54  → C  /  5   AVERAGE
 *  40-49  → P  /  4   PASS
 *   0-39  → F  /  0   FAIL
 *  absent → AB /  0   ABSENT
 *
 * SUBJECT TOTAL FORMULA
 * ---------------------
 *  Theory   : Total = TU (External) + TI (Internal)
 *  Practical: Total = PU (Practical Ext.) + PI (Practical Int.)
 *  Both stored in tu_marks / ti_marks columns.
 *
 * PASS / FAIL RULES (in priority order)
 * --------------------------------------
 *  1. AB in any mandatory component → grade = AB, fail = true
 *  2. Any per-component minimum violated → grade = F, fail = true
 *  3. Total < min_marks AND deficit > grace_marks → grade = F, fail = true
 *  4. Total < min_marks AND deficit ≤ grace_marks → grace pass, grade = P* (or better)
 *  5. All checks pass → grade from percentage table
 *
 * ELECTIVE SUBJECTS
 * -----------------
 * Elective subjects (is_elective = true) do not count toward overall FAIL
 * determination. Their marks, grades, GPV are still calculated and included
 * in totals for SGPA purposes (configurable).
 *
 * PXM (Previous Exemption)
 * -------------------------
 * A subject flagged pxm_eligible = true and passed in a prior attempt carries
 * forward its GP/GPV. Displayed as PXM in the grade cell.
 *
 * GPV = Grade Point × Credit
 * Failed / absent subjects contribute GPV = 0.
 *
 * AB SENTINEL
 * -----------
 * CsvUploadController stores −1 in tu_marks / ti_marks for "AB" in the CSV.
 */
class SubjectResultCalculator
{
    private array $gradeTable;
    private int   $defaultGraceMarks;

    public function __construct()
    {
        $this->gradeTable        = config('university.grades', [
            [90, 100, 'O',  10],
            [80,  89, 'A+',  9],
            [70,  79, 'A',   8],
            [60,  69, 'B+',  7],
            [55,  59, 'B',   6],
            [50,  54, 'C',   5],
            [40,  49, 'P',   4],
            [ 0,  39, 'F',   0],
        ]);
        $this->defaultGraceMarks = (int) config('university.grace_marks_default', 0);
    }

    // =========================================================================
    // PUBLIC API
    // =========================================================================

    /**
     * Calculate all result fields for one subject for one student.
     *
     * @param  Subject  $sub              Subject configuration row
     * @param  int|null $tuRaw            Raw tu_marks from DB (−1 = AB, null = no record)
     * @param  int|null $tiRaw            Raw ti_marks from DB (−1 = AB, null = no record)
     * @param  int      $subNo            1-based position of this subject in the course
     * @param  string   $abPolicy         'fail' | 'withheld'
     * @param  int      $moderationExtra  Added to total before grade / fail evaluation
     * @param  bool     $isPxm            True when this subject is a PXM carry-forward
     *
     * @return array {
     *   // Raw values
     *   tuRaw        int|null   raw DB value (−1 = AB)
     *   tiRaw        int|null   raw DB value (−1 = AB)
     *   // Display values (External / Internal)
     *   externalMarks  int|null  displayed external marks (TU or PU), null if absent
     *   internalMarks  int|null  displayed internal marks (TI or PI), null if absent
     *   // Calculated values
     *   total        int        effective total (after grace if applied)
     *   rawTotal     int        total before grace (ext+int+moderation)
     *   grade        string     'O'|'A+'|...|'F'|'AB'|'PXM'
     *   gp           int        grade point
     *   gpv          int        grade_point × credit
     *   // Status flags
     *   fail         bool       true → subject failed
     *   isElective   bool       true → elective subject (does not count toward overall fail)
     *   isPxm        bool       true → PXM carry-forward
     *   anyAbsent    bool
     *   externalAbsent bool
     *   internalAbsent bool
     *   graceApplied bool
     *   graceMarks   int
     *   isPR         bool       true = Practical subject
     *   credit       int
     *   maxMarks     int
     *   subNo        int
     *   // Failure metadata
     *   failReason      string|null  'absent'|'component'|'total'|null
     *   componentFails  string[]     e.g. ['TI'] or ['TU','TI']
     *   marksExceedMax  bool
     *   // Legacy aliases (backward compat)
     *   tu           int|null   alias for externalMarks
     *   ti           int|null   alias for internalMarks
     *   tuAbsent     bool       alias for externalAbsent
     *   tiAbsent     bool       alias for internalAbsent
     * }
     */
    public function calculate(
        Subject $sub,
        ?int $tuRaw,
        ?int $tiRaw,
        int $subNo,
        int $moderationExtra = 0,
        bool $isPxm = false
    ): array {
        $maxMarks  = $this->subjectMax($sub);
        $minTotal  = $sub->min_marks ?: 20;
        $credit    = $sub->credit    ?: 2;
        $isPR      = ($sub->subject_type === 'PR');
        $isElective = (bool) ($sub->is_elective ?? false);

        // Grace limit: subject column overrides global default
        $graceLimit = ($sub->grace_marks !== null)
                    ? (int) $sub->grace_marks
                    : $this->defaultGraceMarks;

        // ── PXM: carry-forward pass ──────────────────────────────────────────
        // When pxm_eligible is set and caller marks this attempt as PXM,
        // we resolve grade/GP from existing tu/ti as if passed previously.
        // For display purposes, the grade cell shows 'PXM'.
        if ($isPxm && ($sub->pxm_eligible ?? false)) {
            $tuVal    = max(0, (int)($tuRaw ?? 0));
            $tiVal    = max(0, (int)($tiRaw ?? 0));
            $rawTotal = $tuVal + $tiVal;
            $pct      = $maxMarks > 0 ? ($rawTotal / $maxMarks) * 100 : 0;
            [, $gp]   = $this->gradeFor($pct);
            $gpv      = $gp * $credit;

            return $this->build([
                'tuRaw' => $tuRaw, 'tiRaw' => $tiRaw,
                'externalMarks' => $tuVal, 'internalMarks' => $tiVal,
                'total' => $rawTotal, 'rawTotal' => $rawTotal,
                'grade' => 'PXM', 'gp' => $gp, 'gpv' => $gpv,
                'fail'            => false,
                'isPxm'           => true,
                'anyAbsent'       => false,
                'externalAbsent'  => false,
                'internalAbsent'  => false,
                'graceApplied'    => false,
                'graceMarks'      => 0,
                'failReason'      => null,
                'componentFails'  => [],
                'marksExceedMax'  => false,
            ], $isPR, $credit, $maxMarks, $subNo, $isElective);
        }

        // ── Absent detection (−1 sentinel) ───────────────────────────────────
        $tuAbsent  = ($tuRaw !== null && $tuRaw < 0);
        $tiAbsent  = ($tiRaw !== null && $tiRaw < 0);
        $anyAbsent = $tuAbsent || $tiAbsent;
        $noRecord  = ($tuRaw === null && $tiRaw === null);

        // ── No marks record → treat as fully absent ──────────────────────────
        if ($noRecord) {
            return $this->build([
                'tuRaw' => null, 'tiRaw' => null,
                'externalMarks' => null, 'internalMarks' => null,
                'total' => 0, 'rawTotal' => 0,
                'grade' => 'AB', 'gp' => 0, 'gpv' => 0,
                'fail'            => true,
                'isPxm'           => false,
                'anyAbsent'       => true,
                'externalAbsent'  => true,
                'internalAbsent'  => true,
                'graceApplied'    => false,
                'graceMarks'      => 0,
                'failReason'      => 'absent',
                'componentFails'  => [],
                'marksExceedMax'  => false,
            ], $isPR, $credit, $maxMarks, $subNo, $isElective);
        }

        // ── Convert to non-negative numeric ──────────────────────────────────
        $tuVal    = max(0, (int)($tuRaw ?? 0));
        $tiVal    = max(0, (int)($tiRaw ?? 0));
        $rawTotal = $tuVal + $tiVal + $moderationExtra;

        // ── Validate obtained marks ≤ configured maximum ─────────────────────
        $maxTU = $isPR ? ($sub->max_pu ?: 0) : ($sub->max_tu ?: 0);
        $maxTI = $isPR ? ($sub->max_pi ?: 0) : ($sub->max_ti ?: 0);
        $marksExceedMax = ($maxTU > 0 && !$tuAbsent && $tuVal > $maxTU)
                       || ($maxTI > 0 && !$tiAbsent && $tiVal > $maxTI);

        // ── Absent in any mandatory component → subject fails ────────────────
        if ($anyAbsent) {
            return $this->build([
                'tuRaw'  => $tuRaw, 'tiRaw' => $tiRaw,
                'externalMarks' => $tuAbsent ? null : $tuVal,
                'internalMarks' => $tiAbsent ? null : $tiVal,
                'total'  => $rawTotal, 'rawTotal' => $rawTotal,
                'grade'  => 'AB', 'gp' => 0, 'gpv' => 0,
                'fail'            => true,
                'isPxm'           => false,
                'anyAbsent'       => true,
                'externalAbsent'  => $tuAbsent,
                'internalAbsent'  => $tiAbsent,
                'graceApplied'    => false,
                'graceMarks'      => 0,
                'failReason'      => 'absent',
                'componentFails'  => [],
                'marksExceedMax'  => $marksExceedMax,
            ], $isPR, $credit, $maxMarks, $subNo, $isElective);
        }

        // ── Per-component minimum check ───────────────────────────────────────
        $componentFails = [];
        if ($isPR) {
            if (($sub->min_pu ?? 0) > 0 && $tuVal < (int)$sub->min_pu) $componentFails[] = 'PU';
            if (($sub->min_pi ?? 0) > 0 && $tiVal < (int)$sub->min_pi) $componentFails[] = 'PI';
        } else {
            if (($sub->min_tu ?? 0) > 0 && $tuVal < (int)$sub->min_tu) $componentFails[] = 'TU';
            if (($sub->min_ti ?? 0) > 0 && $tiVal < (int)$sub->min_ti) $componentFails[] = 'TI';
        }

        if (!empty($componentFails)) {
            return $this->build([
                'tuRaw' => $tuRaw, 'tiRaw' => $tiRaw,
                'externalMarks' => $tuVal, 'internalMarks' => $tiVal,
                'total' => $rawTotal, 'rawTotal' => $rawTotal,
                'grade' => 'F', 'gp' => 0, 'gpv' => 0,
                'fail'            => true,
                'isPxm'           => false,
                'anyAbsent'       => false,
                'externalAbsent'  => false,
                'internalAbsent'  => false,
                'graceApplied'    => false,
                'graceMarks'      => 0,
                'failReason'      => 'component',
                'componentFails'  => $componentFails,
                'marksExceedMax'  => $marksExceedMax,
            ], $isPR, $credit, $maxMarks, $subNo, $isElective);
        }

        // ── Total minimum check with grace ────────────────────────────────────
        $deficit   = $minTotal - $rawTotal;
        $failTotal = $deficit > 0;

        $graceApplied = false;
        $graceMarks   = 0;
        $total        = $rawTotal;

        if ($failTotal && $graceLimit > 0 && $deficit <= $graceLimit) {
            $graceApplied = true;
            $graceMarks   = $deficit;
            $total        = $minTotal;
            $failTotal    = false;
        }

        if ($failTotal) {
            return $this->build([
                'tuRaw' => $tuRaw, 'tiRaw' => $tiRaw,
                'externalMarks' => $tuVal, 'internalMarks' => $tiVal,
                'total' => $rawTotal, 'rawTotal' => $rawTotal,
                'grade' => 'F', 'gp' => 0, 'gpv' => 0,
                'fail'            => true,
                'isPxm'           => false,
                'anyAbsent'       => false,
                'externalAbsent'  => false,
                'internalAbsent'  => false,
                'graceApplied'    => false,
                'graceMarks'      => 0,
                'failReason'      => 'total',
                'componentFails'  => [],
                'marksExceedMax'  => $marksExceedMax,
            ], $isPR, $credit, $maxMarks, $subNo, $isElective);
        }

        // ── Passed (or graced): assign grade from percentage ─────────────────
        // Cap at 100 so marks-exceed-max (moderation/data) never returns grade F
        $pct  = $maxMarks > 0 ? min(100.0, ($total / $maxMarks) * 100) : 0;
        [$grade, $gp] = $this->gradeFor($pct);
        $gpv = $gp * $credit;

        return $this->build([
            'tuRaw' => $tuRaw, 'tiRaw' => $tiRaw,
            'externalMarks' => $tuVal, 'internalMarks' => $tiVal,
            'total' => $total, 'rawTotal' => $rawTotal,
            'grade' => $grade, 'gp' => $gp, 'gpv' => $gpv,
            'fail'            => false,
            'isPxm'           => false,
            'anyAbsent'       => false,
            'externalAbsent'  => false,
            'internalAbsent'  => false,
            'graceApplied'    => $graceApplied,
            'graceMarks'      => $graceMarks,
            'failReason'      => null,
            'componentFails'  => [],
            'marksExceedMax'  => $marksExceedMax,
        ], $isPR, $credit, $maxMarks, $subNo, $isElective);
    }

    /**
     * Total maximum marks for a subject across all configured components.
     * Returns 50 as a safe fallback when nothing is configured.
     */
    public function subjectMax(Subject $sub): int
    {
        $th = ($sub->max_tu ?? 0) + ($sub->max_ti ?? 0);
        $pr = ($sub->max_pu ?? 0) + ($sub->max_pi ?? 0);
        $m  = $th + $pr;
        return $m > 0 ? $m : 50;
    }

    /**
     * Determine the overall result label for a student.
     *
     * @return string 'PASS' | 'FAIL' | 'W/H' | 'PASS BY GRACE'
     */
    public function overallResultLabel(
        bool $pass,
        bool $anyAbsent,
        string $abPolicy,
        bool $anyGraceApplied = false
    ): string {
        if (!$pass) {
            if ($anyAbsent && $abPolicy === 'withheld') return 'W/H';
            return 'FAIL';
        }
        // Passed — check for "PASS BY GRACE" label if configured
        $graceLabel = config('university.pass_by_grace_label');
        if ($anyGraceApplied && $graceLabel) {
            return $graceLabel;
        }
        return 'PASS';
    }

    /**
     * Build the canonical grade display string for a subject.
     * Format: GRADE|GP|GPV  (e.g. "P*|4|8", "XMF|8|16", "AB|0|0", "F|0|0")
     * This is the single source of truth for grade cell rendering.
     */
    public function gradeDisplayString(array $calc, string $overrideGrade = ''): string
    {
        $grade  = $overrideGrade ?: $calc['grade'];
        $suffix = ($calc['graceApplied'] ?? false) ? '*' : '';

        // Special grades don't get suffix
        $noSuffix = ['AB', 'XMF', 'XMT', 'XMS', 'PXM', 'F'];
        if (in_array($grade, $noSuffix, true)) {
            $suffix = '';
        }

        return "{$grade}{$suffix}|{$calc['gp']}|{$calc['gpv']}";
    }

    /**
     * Expose the loaded grade table (for display / legend purposes).
     */
    public function gradeTable(): array
    {
        return $this->gradeTable;
    }

    // =========================================================================
    // PRIVATE HELPERS
    // =========================================================================

    /**
     * Merge computed fields with structural fields into the canonical result array.
     * Also sets backward-compatible aliases: tu, ti, tuAbsent, tiAbsent.
     */
    private function build(array $fields, bool $isPR, int $credit, int $maxMarks, int $subNo, bool $isElective): array
    {
        return array_merge($fields, [
            'isPR'       => $isPR,
            'isElective' => $isElective,
            'credit'     => $credit,
            'maxMarks'   => $maxMarks,
            'subNo'      => $subNo,
            // Backward-compatible aliases
            'tu'       => $fields['externalMarks'] ?? null,
            'ti'       => $fields['internalMarks'] ?? null,
            'tuAbsent' => $fields['externalAbsent'] ?? false,
            'tiAbsent' => $fields['internalAbsent'] ?? false,
        ]);
    }

    /**
     * Map a percentage (0-100) to [grade_letter, grade_point].
     */
    private function gradeFor(float $pct): array
    {
        foreach ($this->gradeTable as [$min, $max, $grade, $gp]) {
            if ($pct >= $min && $pct <= $max) return [$grade, $gp];
        }
        return ['F', 0];
    }
}
