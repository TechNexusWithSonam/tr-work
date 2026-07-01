@extends('layouts.app')

@section('title', 'Student Results')

@section('content')
<div class="card">
    <div class="card-title">Student Results – Tabulation Register</div>

    <form method="GET" action="{{ route('results.index') }}" style="display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap; margin-bottom:16px;">
        <div class="form-group" style="margin:0; min-width:200px;">
            <label>Course Code</label>
            <select name="course_code" class="form-control">
                <option value="">-- Select Course --</option>
                @foreach($courses as $c)
                    <option value="{{ $c->course_code }}" {{ $courseCode == $c->course_code ? 'selected' : '' }}>
                        {{ $c->course_code }}{{ $c->course_name ? ' - ' . $c->course_name : '' }}
                    </option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-primary">View Results</button>
        @if($courseCode)
            <a href="{{ route('upload.index') }}" class="btn btn-success">Upload More Data</a>
        @endif
    </form>

    @if($courseCode && $results->isEmpty())
        <p style="color:#888; font-style:italic;">No results found for course {{ $courseCode }}. Please upload a CSV first.</p>
    @elseif($results->isNotEmpty())

        @php
            // Header totals use the collapsed list (one elective slot, not all variants)
            // so the displayed max/min/credit matches what each student actually sees.
            $totalMaxMarks = 0;
            $totalMinMarks = 0;
            $totalCredits  = 0;
            foreach ($headerSubjects as $sub) {
                $totalMaxMarks += ($sub->max_tu ?? 0) + ($sub->max_ti ?? 0)
                                + ($sub->max_pu ?? 0) + ($sub->max_pi ?? 0);
                $totalMinMarks += ($sub->min_marks ?? 0);
                $totalCredits  += ($sub->credit ?? 0);
            }
        @endphp

        <p style="font-size:13px; color:#555; margin-bottom:12px;">
            Course: <strong>{{ $courseCode }}</strong> &nbsp;|&nbsp;
            Students: <strong>{{ $results->count() }}</strong> &nbsp;|&nbsp;
            Subjects: <strong>{{ $headerSubjects->count() }}</strong>
            @if($hasMarks) &nbsp;<span style="background:#d4edda;color:#155724;padding:2px 8px;border-radius:3px;font-size:12px;">Marks loaded</span> @endif
            @if($hasEnrollments) &nbsp;<span style="background:#cce5ff;color:#004085;padding:2px 8px;border-radius:3px;font-size:12px;">Enrollment loaded</span> @endif
        </p>

        @php
            $unconfiguredSubs = $subjects->filter(fn($s) =>
                !$s->max_tu && !$s->max_ti && !$s->max_pu && !$s->max_pi
            );
        @endphp
        @if($unconfiguredSubs->isNotEmpty())
            <div style="background:#fff3cd;border:1px solid #ffc107;border-radius:4px;padding:8px 14px;margin-bottom:10px;font-size:12px;color:#856404;">
                ⚠ Max marks not configured for {{ $unconfiguredSubs->count() }} subject(s):
                <strong>{{ $unconfiguredSubs->pluck('subject_code')->implode(', ') }}</strong>
                — grades will show as <code>-|0|0</code>.
                <a href="{{ route('subjects.config') }}?course_code={{ $courseCode }}" style="color:#856404;font-weight:bold;">Configure now →</a>
            </div>
        @endif

        {{-- ── Validation warnings: marks exceeding configured maximum ─────── --}}
        @php
            $exceedWarnings = [];
            foreach ($results as $student) {
                foreach ($student['student_subjects'] as $sub) {
                    $sc = $sub->subject_code;
                    $c  = $student['subjects'][$sc]['calc'] ?? null;
                    if ($c && $c['marksExceedMax']) {
                        $exceedWarnings[] = "Roll {$student['roll_no']}, Subject {$sc}: obtained marks exceed configured maximum.";
                    }
                }
            }
        @endphp
        @if(!empty($exceedWarnings))
            <div style="background:#f8d7da;border:1px solid #f5c6cb;border-radius:4px;padding:8px 14px;margin-bottom:10px;font-size:12px;color:#721c24;">
                <strong>⚠ Data Validation Warnings</strong>
                <ul style="margin:4px 0 0 16px;">
                    @foreach($exceedWarnings as $w)
                        <li>{{ $w }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div style="overflow-x:auto;">
        <table class="tr-tbl">
            <thead>
                <!-- Header row 1: sub numbers with credits + summary labels -->
                <tr>
                    <th rowspan="5" class="th-sm">ROLL<br>NO</th>
                    <th rowspan="5" class="th-sm">LN</th>
                    @if($hasEnrollments)
                        <th rowspan="5" class="th-prn">PRN / ENRL NO</th>
                    @endif
                    <th rowspan="5" class="th-name">NAME OF THE CANDIDATE</th>
                    @if($hasEnrollments)
                        <th rowspan="5" class="th-name">MOTHER'S NAME</th>
                        <th rowspan="5" class="th-sm">CEN</th>
                        <th rowspan="5" class="th-sm">CAT</th>
                        <th rowspan="5" class="th-sm">GEN</th>
                        <th rowspan="5" class="th-sm">MED</th>
                    @else
                        <th rowspan="5" class="th-sm">COL</th>
                        <th rowspan="5" class="th-sm">TYPE</th>
                    @endif
                    {{-- headerSubjects has one entry per elective group, matching per-student column count --}}
                    @foreach($headerSubjects as $sub)
                        <th colspan="2" class="th-sub-cr" title="{{ $sub->subject_name ?? '' }}">
                            {{ $sub->sub_no ?? $loop->iteration }}(CR:{{ $sub->credit ?? 2 }})
                        </th>
                    @endforeach
                    <th class="th-sm">TOTAL<br>MARKS</th>
                    <th class="th-sm">TOTCR/<br>GP</th>
                    <th class="th-sm">RESULT</th>
                </tr>
                <!-- Header row 2: abbreviations + total max marks -->
                <tr>
                    @foreach($headerSubjects as $sub)
                        <th colspan="2" class="th-sub-lbl" title="{{ $sub->subject_name ?? $sub->subject_code }}">
                            {{ $sub->abbreviation ?? ($sub->subject_name ? \Illuminate\Support\Str::limit($sub->subject_name, 10, '') : $sub->subject_code) }}
                        </th>
                    @endforeach
                    <th class="th-sub-lbl">{{ $totalMaxMarks ?: '-' }}</th>
                    <th class="th-sub-lbl">GP</th>
                    <th class="th-sub-lbl"></th>
                </tr>
                <!-- Header row 3: max component marks per subject -->
                <tr>
                    @foreach($headerSubjects as $sub)
                        <th class="th-mk">{{ $sub->max_tu ?? ($sub->max_pu ?? '-') }}</th>
                        <th class="th-mk">{{ $sub->max_ti ?? ($sub->max_pi ?? '-') }}</th>
                    @endforeach
                    <th class="th-mk">MAX</th>
                    <th class="th-mk">GP</th>
                    <th class="th-mk">RESULT</th>
                </tr>
                <!-- Header row 4: min marks per subject (total) -->
                <tr>
                    @foreach($headerSubjects as $sub)
                        @php
                            // Show per-component mins if configured, else show total min
                            $isPR   = ($sub->subject_type ?? 'TH') === 'PR';
                            $hasCompMin = $isPR
                                ? ($sub->min_pu || $sub->min_pi)
                                : ($sub->min_tu || $sub->min_ti);
                            $minLabel = $sub->min_marks ?? '-';
                            if ($hasCompMin) {
                                $a = $isPR ? ($sub->min_pu ?? '-') : ($sub->min_tu ?? '-');
                                $b = $isPR ? ($sub->min_pi ?? '-') : ($sub->min_ti ?? '-');
                                $minLabel = "{$a}/{$b}";
                            }
                        @endphp
                        <th colspan="2" class="th-min" title="Min passing: total={{ $sub->min_marks ?? '-' }}{{ $hasCompMin ? ', component='.$minLabel : '' }}">
                            {{ $minLabel }}
                        </th>
                    @endforeach
                    <th class="th-min">{{ $totalMinMarks ?: '-' }}</th>
                    <th class="th-min">SGPA(10)</th>
                    <th class="th-min"></th>
                </tr>
                <!-- Header row 5: GR|GP|GPV labels -->
                <tr>
                    @foreach($headerSubjects as $sub)
                        <th colspan="2" class="th-gr">GR|GP|GPV</th>
                    @endforeach
                    <th class="th-gr"></th>
                    <th class="th-gr"></th>
                    <th class="th-gr"></th>
                </tr>
            </thead>

            <tbody>
            @foreach($results as $i => $student)
            @php
                // All grade/pass/fail calculations are pre-computed by ResultController.
                $anyFail      = $student['any_fail'];
                $anyAbsent    = $student['any_absent'];
                $sumGPV       = $student['sum_gpv'];
                $earnedCr     = $student['earned_credits'];
                $totalCr      = $student['total_credits'];
                $sgpa         = $student['sgpa'];
                $resultLabel  = $student['result_label'];
                $valErrors    = $student['validation_errors'] ?? [];
            @endphp

            @if(!empty($valErrors))
            <tr>
                <td colspan="100" style="background:#fff3cd;color:#856404;font-size:11px;padding:4px 8px;border:1px solid #ffc107;">
                    <strong>⚠ Validation (Roll {{ $student['roll_no'] }}):</strong>
                    {{ implode(' | ', $valErrors) }}
                </td>
            </tr>
            @endif

            <!-- Student row 1: abbreviations (student's resolved elective shown) -->
            <tr class="tr-s1">
                <td rowspan="4" class="td-inf td-rn">{{ $student['roll_no'] }}</td>
                <td rowspan="4" class="td-inf">{{ $i + 1 }}</td>
                @if($hasEnrollments)
                    <td rowspan="4" class="td-inf td-prn">{{ $student['enrollment_no'] ?? '-' }}</td>
                @endif
                <td rowspan="4" class="td-inf td-nm text-left">{{ $student['student_name'] }}</td>
                @if($hasEnrollments)
                    <td rowspan="4" class="td-inf td-nm text-left">{{ $student['mother_name'] ?? '-' }}</td>
                    <td rowspan="4" class="td-inf">{{ $student['college_code'] ?? '-' }}</td>
                    <td rowspan="4" class="td-inf">{{ $student['category'] ?? '-' }}</td>
                    <td rowspan="4" class="td-inf">{{ $student['gender'] ?? '-' }}</td>
                    <td rowspan="4" class="td-inf">{{ $student['medium'] ?? '-' }}</td>
                @else
                    <td rowspan="4" class="td-inf">{{ $student['college_code'] }}</td>
                    <td rowspan="4" class="td-inf">{{ $student['exam_type'] }}</td>
                @endif

                {{-- Iterate per-student resolved subjects so only the chosen elective appears --}}
                @foreach($student['student_subjects'] as $sub)
                    <td colspan="2" class="td-abbr" title="{{ $sub->subject_name ?? $sub->subject_code }}">
                        {{ $sub->abbreviation ?? ($sub->subject_name ? \Illuminate\Support\Str::limit($sub->subject_name, 10, '') : $sub->subject_code) }}
                    </td>
                @endforeach
                <td class="td-sum"></td>
                <td class="td-sum cr-val">{{ $earnedCr > 0 ? $earnedCr : '' }}</td>
                <td class="td-sum"></td>
            </tr>

            <!-- Student row 2: TU | TI marks (AB shown for absent components) -->
            <tr class="tr-s2">
                @foreach($student['student_subjects'] as $sub)
                    @php
                        $s    = $student['subjects'][$sub->subject_code] ?? null;
                        $c    = $s['calc'] ?? null;
                        // Raw values: −1 means AB, null means no record
                        $tuRaw = $s['tu'] ?? null;
                        $tiRaw = $s['ti'] ?? null;
                        $tuDisp = ($tuRaw === null || ($c && $c['tuAbsent'])) ? 'AB' : ($tuRaw < 0 ? 'AB' : $tuRaw);
                        $tiDisp = ($tiRaw === null || ($c && $c['tiAbsent'])) ? 'AB' : ($tiRaw < 0 ? 'AB' : $tiRaw);
                        // If no record at all, both show AB
                        if ($tuRaw === null && $tiRaw === null) { $tuDisp = 'AB'; $tiDisp = 'AB'; }
                        // If record exists but raw value is not negative, it's a real mark
                        if ($tuRaw !== null && $tuRaw >= 0) $tuDisp = $tuRaw;
                        if ($tiRaw !== null && $tiRaw >= 0) $tiDisp = $tiRaw;
                        $tuIsAb = ($tuDisp === 'AB');
                        $tiIsAb = ($tiDisp === 'AB');
                    @endphp
                    <td class="td-tu {{ $tuIsAb ? 'td-ab' : '' }}">{{ $tuDisp }}</td>
                    <td class="td-ti {{ $tiIsAb ? 'td-ab' : '' }}">{{ $tiDisp }}</td>
                @endforeach
                <td class="td-sum"></td>
                <td class="td-sum cr-val">{{ $sumGPV > 0 ? $sumGPV : '' }}</td>
                <td class="td-sum"></td>
            </tr>

            <!-- Student row 3: per-subject totals (# = fail) + grand total, result -->
            <tr class="tr-s3">
                @foreach($student['student_subjects'] as $sub)
                    @php
                        $s  = $student['subjects'][$sub->subject_code] ?? null;
                        $c  = $s['calc'] ?? null;
                        $fl = $c && $c['fail'];
                        $ab = $c && $c['anyAbsent'] && $c['tu'] === null && $c['ti'] === null;
                        if ($ab) {
                            $totDisp = 'AB';
                        } elseif ($fl) {
                            $totDisp = ($s['total'] ?? '0') . '#';
                        } else {
                            $totDisp = $s['total'] ?? '-';
                        }
                    @endphp
                    <td colspan="2" class="td-stot {{ $fl ? 'td-fail' : '' }}">
                        <strong>{{ $totDisp }}</strong>
                    </td>
                @endforeach
                <td class="td-grand"><strong>{{ $student['grand_total'] ?: '-' }}</strong></td>
                <td class="td-gpv"><strong>{{ $sumGPV > 0 ? $sumGPV : '' }}</strong></td>
                <td class="td-result {{ $resultLabel === 'PASS' ? 'td-pass' : ($resultLabel === 'FAIL' ? 'td-fail-r' : 'td-wh') }}">
                    <strong>{{ $resultLabel }}</strong>
                </td>
            </tr>

            <!-- Student row 4: GR|GP|GPV per subject + SGPA -->
            <tr class="tr-s4">
                @foreach($student['student_subjects'] as $sub)
                    @php
                        $s  = $student['subjects'][$sub->subject_code] ?? null;
                        $c  = $s['calc'] ?? null;
                        if (!$c) {
                            $grDisp = '-';
                        } elseif ($c['anyAbsent']) {
                            // Absent: show AB|0|0
                            $grDisp = "AB|0|0";
                        } elseif ($anyFail && !$c['fail']) {
                            // Student failed overall but this subject passed → XMF display
                            $grDisp = "XMF|{$c['gp']}|{$c['gpv']}";
                        } else {
                            $grDisp = "{$c['grade']}|{$c['gp']}|{$c['gpv']}";
                        }
                        $isAbCell  = $c && $c['anyAbsent'];
                        $isFailCell = $c && $c['fail'] && !$c['anyAbsent'];
                        $isXmfCell  = $anyFail && $c && !$c['fail'];
                    @endphp
                    <td colspan="2" class="td-gr
                        {{ $isAbCell   ? 'td-ab'   : '' }}
                        {{ $isFailCell ? 'td-fail'  : '' }}
                        {{ $isXmfCell  ? 'td-xmf'  : '' }}">
                        {{ $grDisp }}
                    </td>
                @endforeach
                <td class="td-sum"></td>
                <td class="td-sgpa"><strong>{{ $sgpa > 0 ? $sgpa : '' }}</strong></td>
                <td class="td-sum"></td>
            </tr>
            @endforeach
            </tbody>
        </table>
        </div>

        {{-- ── GRAND STATISTICS OF RESULT ───────────────────────────────────── --}}
        @php
            $isRegular = fn($s) => strtoupper(substr(trim($s['exam_type'] ?? 'R'), 0, 1)) === 'R';
            $isMale    = fn($s) => strtoupper(substr(trim($s['gender'] ?? 'M'), 0, 1)) === 'M';

            // Category helpers
            $appeared = fn($grp) => $grp->count();
            $absent   = fn($grp) => $grp->filter(fn($s) => $s['any_absent'])->count();
            $present  = fn($grp) => $grp->filter(fn($s) => !$s['any_absent'])->count();
            $pass     = fn($grp) => $grp->filter(fn($s) => !$s['any_absent'] && str_contains($s['result_label'], 'PASS'))->count();
            $fail     = fn($grp) => $grp->filter(fn($s) => !$s['any_absent'] && $s['result_label'] === 'FAIL')->count();

            $reg  = $results->filter($isRegular);
            $ext  = $results->reject($isRegular);

            $regM  = $reg->filter($isMale);
            $regF  = $reg->reject($isMale);
            $extM  = $ext->filter($isMale);
            $extF  = $ext->reject($isMale);

            $statRows = [
                'APPEARED' => [
                    'regM' => $appeared($regM), 'regF' => $appeared($regF), 'regT' => $appeared($reg),
                    'extM' => $appeared($extM), 'extF' => $appeared($extF), 'extT' => $appeared($ext),
                ],
                'ABSENT' => [
                    'regM' => $absent($regM), 'regF' => $absent($regF), 'regT' => $absent($reg),
                    'extM' => $absent($extM), 'extF' => $absent($extF), 'extT' => $absent($ext),
                ],
                'PRESENT' => [
                    'regM' => $present($regM), 'regF' => $present($regF), 'regT' => $present($reg),
                    'extM' => $present($extM), 'extF' => $present($extF), 'extT' => $present($ext),
                ],
                'PASS' => [
                    'regM' => $pass($regM), 'regF' => $pass($regF), 'regT' => $pass($reg),
                    'extM' => $pass($extM), 'extF' => $pass($extF), 'extT' => $pass($ext),
                ],
                'FAIL' => [
                    'regM' => $fail($regM), 'regF' => $fail($regF), 'regT' => $fail($reg),
                    'extM' => $fail($extM), 'extF' => $fail($extF), 'extT' => $fail($ext),
                ],
            ];

            $totalPresent = $present($results);
            $totalPass    = $pass($results);
            $passPct      = $totalPresent > 0 ? round($totalPass / $totalPresent * 100, 2) : 0;

            $withheldAtTab  = $results->filter(fn($s) => $s['result_label'] === 'W/H')->count();
            $withExemption  = $results->filter(fn($s) => !empty($s['exemption_text']))->count();
            $totalWithheld  = $withheldAtTab;
        @endphp

        <div class="grand-stats-wrap">
            <div class="gs-title">GRAND STATISTICS OF RESULT</div>
            <div class="gs-body">
                {{-- Left: stat grid --}}
                <div class="gs-left">
                    <table class="gs-tbl">
                        <thead>
                            <tr>
                                <th rowspan="2" class="gs-cat-h"></th>
                                <th colspan="3" class="gs-group-h">REGULAR</th>
                                <th colspan="3" class="gs-group-h">EXTERNAL-STUDENT</th>
                            </tr>
                            <tr>
                                <th class="gs-col-h">MALE</th>
                                <th class="gs-col-h">FEMALE</th>
                                <th class="gs-col-h">TOTAL</th>
                                <th class="gs-col-h">MALE</th>
                                <th class="gs-col-h">FEMALE</th>
                                <th class="gs-col-h">TOTAL</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($statRows as $label => $v)
                            <tr>
                                <td class="gs-cat">{{ $label }}</td>
                                <td class="gs-val {{ $label==='FAIL'?'gs-fail':($label==='PASS'?'gs-pass':'') }}">{{ $v['regM'] }}</td>
                                <td class="gs-val {{ $label==='FAIL'?'gs-fail':($label==='PASS'?'gs-pass':'') }}">{{ $v['regF'] }}</td>
                                <td class="gs-val gs-tot {{ $label==='FAIL'?'gs-fail':($label==='PASS'?'gs-pass':'') }}">{{ $v['regT'] }}</td>
                                <td class="gs-val">{{ $v['extM'] }}</td>
                                <td class="gs-val">{{ $v['extF'] }}</td>
                                <td class="gs-val gs-tot">{{ $v['extT'] }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div class="gs-pct">PASSING PERCENTAGE &ndash; <strong>{{ $passPct }}</strong></div>
                </div>

                {{-- Right: withheld / exemption counts --}}
                <div class="gs-right">
                    <table class="gs-info-tbl">
                        <tr>
                            <td class="gs-info-lbl">BY OFFICE, WO</td>
                            <td class="gs-info-eq">=</td>
                            <td class="gs-info-val"></td>
                            <td class="gs-info-extra" rowspan="6">
                                @if($withExemption > 0)
                                    WITH EXEMPTION = <strong>{{ $withExemption }}</strong>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td class="gs-info-lbl">AT TABULATION</td>
                            <td class="gs-info-eq">=</td>
                            <td class="gs-info-val">{{ $withheldAtTab ?: '' }}</td>
                        </tr>
                        <tr>
                            <td class="gs-info-lbl">OTHER WITHHELD</td>
                            <td class="gs-info-eq">=</td>
                            <td class="gs-info-val"></td>
                        </tr>
                        <tr>
                            <td class="gs-info-lbl">UNFAIR-MEANS</td>
                            <td class="gs-info-eq">=</td>
                            <td class="gs-info-val"></td>
                        </tr>
                        <tr>
                            <td class="gs-info-lbl">WITHHELD DIV.</td>
                            <td class="gs-info-eq">=</td>
                            <td class="gs-info-val"></td>
                        </tr>
                        <tr>
                            <td colspan="3" class="gs-info-div"></td>
                        </tr>
                        <tr>
                            <td class="gs-info-lbl gs-info-total">TOTAL OF ABOVE</td>
                            <td class="gs-info-eq gs-info-total">=</td>
                            <td class="gs-info-val gs-info-total"><strong>{{ $totalWithheld ?: '' }}</strong></td>
                            <td></td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>

    @else
        <p style="color:#888; font-style:italic;">Select a course above to view results.</p>
    @endif
</div>

<style>
.tr-tbl {
    border-collapse: collapse;
    font-size: 11px;
    font-family: 'Courier New', Courier, monospace;
    width: 100%;
}
.tr-tbl th, .tr-tbl td {
    border: 1px solid #999;
    padding: 3px 5px;
    text-align: center;
    vertical-align: middle;
    white-space: nowrap;
}

/* ---- Header rows ---- */
.tr-tbl thead tr:nth-child(1) th,
.tr-tbl thead tr:nth-child(2) th {
    background: #1a3c5e; color: #fff;
}
.tr-tbl thead tr:nth-child(3) th,
.tr-tbl thead tr:nth-child(4) th {
    background: #2d6ba4; color: #fff; font-size: 10px;
}
.tr-tbl thead tr:nth-child(5) th {
    background: #3d7bbf; color: #dde; font-size: 9px; font-style: italic;
}
.th-sm   { min-width: 36px; }
.th-prn  { min-width: 110px; font-size: 10px; }
.th-name { min-width: 150px; text-align: left; padding-left: 6px; }
.th-sub-cr  { min-width: 80px; }
.th-sub-lbl { font-size: 10px; }
.th-mk  { font-size: 10px; min-width: 30px; }
.th-min { font-size: 10px; }
.th-gr  { font-size: 9px; }

/* ---- Student block borders ---- */
.tr-s1 td { border-top: 2px solid #333; border-bottom: none; }
.tr-s2 td { border-top: none;           border-bottom: none; }
.tr-s3 td { border-top: none;           border-bottom: none; }
.tr-s4 td { border-top: none;           border-bottom: 2px solid #333; }

/* ---- Info/fixed cells (rowspan=4) ---- */
.td-inf { background: #f7f9fc; vertical-align: middle; }
.td-rn  { font-weight: 700; font-size: 12px; }
.td-prn { font-size: 9px; min-width: 110px; }
.td-nm  { text-align: left; padding-left: 6px; min-width: 140px; max-width: 200px; white-space: normal; }

/* ---- Subject data cells ---- */
.td-abbr { font-weight: 700; background: #dde8f5; letter-spacing: 0.5px; }
.td-tu, .td-ti { font-size: 11px; min-width: 28px; }
.td-stot { font-size: 12px; background: #eef2fa; }
.td-gr   { font-size: 10px; color: #222; background: #f8f8f8; }

/* ---- Summary (rightmost) cells ---- */
.td-sum   { background: #f0f0f0; }
.cr-val   { font-weight: 600; color: #1a3c5e; }
.td-grand { background: #e0eee0; font-size: 13px; }
.td-gpv   { background: #e8f4e8; font-size: 12px; color: #1a3c5e; }
.td-sgpa  { background: #e0e8f8; font-size: 12px; color: #1a3c5e; }
.td-result { font-size: 12px; min-width: 52px; }

/* ---- Status colouring ---- */
.td-ab     { color: #7b5000 !important; background: #fff8e1 !important; font-style: italic; }
.td-fail   { color: #c0392b !important; background: #fff0f0 !important; }
.td-pass   { color: #155724; background: #d4edda !important; }
.td-fail-r { color: #721c24; background: #f8d7da !important; }
.td-wh     { color: #2d4a7a; background: #dce8ff !important; }
.td-xmf    { color: #0b4f8a !important; background: #dce8ff !important; font-weight: 600; }

/* ── Grand Statistics ── */
.grand-stats-wrap {
    margin-top: 24px;
    border: 2px solid #1a3c5e;
    border-radius: 4px;
    padding: 14px 18px 18px;
    font-family: 'Courier New', Courier, monospace;
    font-size: 12px;
    background: #f9fbff;
    page-break-before: always;
}
.gs-title {
    font-size: 13px;
    font-weight: 700;
    text-decoration: underline;
    letter-spacing: 1px;
    margin-bottom: 14px;
    color: #1a3c5e;
    text-transform: uppercase;
}
.gs-body {
    display: flex;
    gap: 32px;
    align-items: flex-start;
    flex-wrap: wrap;
}
.gs-left { flex: 0 0 auto; }
.gs-right { flex: 0 0 auto; margin-top: 4px; }

/* stat grid */
.gs-tbl { border-collapse: collapse; font-size: 12px; }
.gs-tbl th, .gs-tbl td { border: 1px solid #999; padding: 4px 10px; text-align: center; }
.gs-group-h { background: #1a3c5e; color: #fff; font-size: 11px; letter-spacing: 0.5px; }
.gs-col-h   { background: #2d6ba4; color: #fff; font-size: 11px; min-width: 52px; }
.gs-cat-h   { background: #1a3c5e; min-width: 80px; }
.gs-cat     { text-align: left; font-weight: 600; padding-left: 8px; background: #edf2fb; min-width: 90px; }
.gs-val     { min-width: 44px; }
.gs-tot     { font-weight: 700; background: #dde8f5; }
.gs-fail    { color: #c0392b; background: #fff0f0 !important; }
.gs-pass    { color: #155724; background: #d4edda !important; }
.gs-pct     { margin-top: 8px; font-size: 12px; font-weight: 600; letter-spacing: 0.3px; }

/* right-side info */
.gs-info-tbl { border-collapse: collapse; font-size: 12px; }
.gs-info-tbl td { padding: 3px 6px; vertical-align: top; border: none; }
.gs-info-lbl  { white-space: nowrap; min-width: 130px; }
.gs-info-eq   { padding: 3px 4px; }
.gs-info-val  { min-width: 40px; font-weight: 600; color: #1a3c5e; }
.gs-info-div  { border-top: 1px solid #999 !important; padding-top: 4px !important; }
.gs-info-total { font-weight: 700; border-top: 1px solid #333; padding-top: 4px; }
.gs-info-extra { padding-left: 20px; white-space: nowrap; vertical-align: top; font-weight: 600; color: #1a3c5e; }
</style>
@endsection
