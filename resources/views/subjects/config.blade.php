@extends('layouts.app')

@section('title', 'Subject Configuration')

@section('content')
<div class="card">
    <div class="card-title">Subject Configuration</div>

    <form method="GET" action="{{ route('subjects.config') }}" style="display:flex; gap:12px; align-items:flex-end; margin-bottom:20px;">
        <div class="form-group" style="margin:0; min-width:200px;">
            <label>Course Code</label>
            <select name="course_code" class="form-control">
                <option value="">-- Select Course --</option>
                @foreach($courses as $c)
                    <option value="{{ $c->course_code }}" {{ $courseCode == $c->course_code ? 'selected' : '' }}>
                        {{ $c->course_code }}{{ $c->course_name ? ' - '.$c->course_name : '' }}
                    </option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Load Subjects</button>
    </form>

    @if($course)
    {{-- ── Course Policy Form ──────────────────────────────────────────────── --}}
    <form method="POST" action="{{ route('course.update-policy') }}"
          style="display:flex; align-items:flex-end; gap:16px; flex-wrap:wrap; margin-bottom:20px;
                 padding:14px 16px; background:#f8f9fa; border:1px solid #dde3ea; border-radius:6px;">
        @csrf
        <input type="hidden" name="course_code" value="{{ $courseCode }}">

        <div class="form-group" style="margin:0; min-width:280px;">
            <label style="font-size:12px; font-weight:600; color:#555; margin-bottom:4px; display:block;">
                Result Policy
            </label>
            <select name="result_policy" class="form-control">
                <option value="default" {{ ($course->result_policy ?? 'default') === 'default' ? 'selected' : '' }}>
                    Default — exemption lists failed subjects
                </option>
                <option value="xmf" {{ ($course->result_policy ?? 'default') === 'xmf' ? 'selected' : '' }}>
                    XMF — passed subjects get XMF when student fails overall
                </option>
            </select>
        </div>

        <div class="form-group" style="margin:0; min-width:280px;">
            <label style="font-size:12px; font-weight:600; color:#555; margin-bottom:4px; display:block;">
                Absent (AB) Policy
            </label>
            <select name="ab_policy" class="form-control">
                <option value="fail"     {{ ($course->ab_policy ?? 'fail') === 'fail'     ? 'selected' : '' }}>
                    Fail — AB in any component → subject FAIL → overall FAIL
                </option>
                <option value="withheld" {{ ($course->ab_policy ?? 'fail') === 'withheld' ? 'selected' : '' }}>
                    Withheld — result shown as W/H instead of FAIL
                </option>
            </select>
        </div>

        <div style="align-self:flex-end;">
            <button type="submit" class="btn btn-primary">Save Policy</button>
        </div>

        @if(session('success'))
            <span style="font-size:12px; color:#1a7d3a; align-self:center;">{{ session('success') }}</span>
        @endif
    </form>
    @endif

    @if($subjects->isNotEmpty())
        <p style="font-size:13px; color:#555; margin-bottom:6px;">
            Configure number, abbreviation, credit, type, maximum marks, and minimum passing marks for each subject.
        </p>
        <p style="font-size:12px; color:#777; margin-bottom:12px;">
            <strong>Min TU/TI/PU/PI</strong> — per-component minimums (leave blank to enforce total-only).
            A student who meets the total minimum but falls below a component minimum will still <strong>FAIL</strong>.
            &nbsp;|&nbsp;
            <strong>Grace</strong> — maximum marks awarded to lift a student from just-below-passing to <code>Min Total</code>.
            Only applies when all component minimums are satisfied. Marked with <strong>*</strong> in the result.
            Leave blank to use the global default from <code>config/university.php</code>.
        </p>

        <form method="POST" action="{{ route('subjects.bulk-update') }}">
            @csrf
            <div style="overflow-x:auto;">
                <table>
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th class="text-left">Subject Name</th>
                            <th>Sub No</th>
                            <th>Abbr</th>
                            <th>CR</th>
                            <th>Type</th>
                            <th title="Max Theory University marks">Max TU</th>
                            <th title="Max Theory Internal marks">Max TI</th>
                            <th title="Max Practical University marks">Max PU</th>
                            <th title="Max Practical Internal marks">Max PI</th>
                            <th title="Minimum total passing marks">Min Total</th>
                            <th title="Minimum Theory University (blank = not enforced)">Min TU</th>
                            <th title="Minimum Theory Internal (blank = not enforced)">Min TI</th>
                            <th title="Minimum Practical University (blank = not enforced)">Min PU</th>
                            <th title="Minimum Practical Internal (blank = not enforced)">Min PI</th>
                            <th title="Max grace marks per subject (blank = use global default from config; 0 = disabled)">Grace</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($subjects as $sub)
                        <tr>
                            <td>{{ $sub->subject_code }}</td>
                            <td class="text-left">{{ $sub->subject_name }}</td>
                            <td>
                                <input type="number" name="subjects[{{ $sub->id }}][sub_no]"
                                    value="{{ $sub->sub_no }}" min="1" max="30"
                                    style="width:48px; padding:4px; border:1px solid #cdd4db; border-radius:3px;">
                            </td>
                            <td>
                                <input type="text" name="subjects[{{ $sub->id }}][abbreviation]"
                                    value="{{ $sub->abbreviation }}" maxlength="10"
                                    style="width:72px; padding:4px; border:1px solid #cdd4db; border-radius:3px;" placeholder="e.g. ISW">
                            </td>
                            <td>
                                <select name="subjects[{{ $sub->id }}][credit]" style="padding:4px; border:1px solid #cdd4db; border-radius:3px;">
                                    @foreach([1,2,3,4,5,6] as $cr)
                                        <option value="{{ $cr }}" {{ ($sub->credit ?? 2) == $cr ? 'selected' : '' }}>{{ $cr }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td>
                                <select name="subjects[{{ $sub->id }}][subject_type]" style="padding:4px; border:1px solid #cdd4db; border-radius:3px;">
                                    <option value="TH" {{ ($sub->subject_type ?? 'TH') == 'TH' ? 'selected' : '' }}>TH</option>
                                    <option value="PR" {{ ($sub->subject_type ?? 'TH') == 'PR' ? 'selected' : '' }}>PR</option>
                                </select>
                            </td>
                            {{-- Max marks columns --}}
                            @foreach(['max_tu','max_ti','max_pu','max_pi'] as $field)
                            <td>
                                <input type="number" name="subjects[{{ $sub->id }}][{{ $field }}]"
                                    value="{{ $sub->{$field} }}" min="0" max="200"
                                    style="width:52px; padding:4px; border:1px solid #cdd4db; border-radius:3px;" placeholder="-">
                            </td>
                            @endforeach
                            {{-- Total minimum --}}
                            <td>
                                <input type="number" name="subjects[{{ $sub->id }}][min_marks]"
                                    value="{{ $sub->min_marks ?? 20 }}" min="0" max="200"
                                    style="width:52px; padding:4px; border:1px solid #cdd4db; border-radius:3px;">
                            </td>
                            {{-- Per-component minimums --}}
                            @foreach(['min_tu','min_ti','min_pu','min_pi'] as $field)
                            <td>
                                <input type="number" name="subjects[{{ $sub->id }}][{{ $field }}]"
                                    value="{{ $sub->{$field} }}" min="0" max="200"
                                    style="width:52px; padding:4px; border:1px solid #ccd3da; border-radius:3px;
                                           background:#fffde7;" placeholder="–"
                                    title="Leave blank to not enforce a separate {{ strtoupper(str_replace('min_', '', $field)) }} minimum">
                            </td>
                            @endforeach
                            {{-- Grace marks --}}
                            <td>
                                <input type="number" name="subjects[{{ $sub->id }}][grace_marks]"
                                    value="{{ $sub->grace_marks }}" min="0" max="20"
                                    style="width:52px; padding:4px; border:1px solid #b0d4c4; border-radius:3px;
                                           background:#e8f5e9;" placeholder="def"
                                    title="Max grace marks (blank = global default; 0 = disabled)">
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div style="margin-top:16px;">
                <button type="submit" class="btn btn-success">Save All Subject Config</button>
                <a href="{{ route('trgen.index') }}?course_code={{ $courseCode }}" class="btn btn-primary" style="margin-left:8px;">Generate TR →</a>
            </div>
        </form>
    @elseif($courseCode)
        <p style="color:#888; font-style:italic;">No subjects found for course {{ $courseCode }}. Upload enrollment CSV first.</p>
    @else
        <p style="color:#888; font-style:italic;">Select a course to configure subjects.</p>
    @endif
</div>
@endsection
