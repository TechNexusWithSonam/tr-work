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

    @if($subjects->isNotEmpty())
        <p style="font-size:13px; color:#555; margin-bottom:12px;">
            Configure subject number, abbreviation, credit, type and max marks for each subject.
            These are used to generate the Tabulation Register (TR).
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
                            <th>Abbreviation</th>
                            <th>Credit</th>
                            <th>Type</th>
                            <th>Max TU</th>
                            <th>Max TI</th>
                            <th>Max PU</th>
                            <th>Max PI</th>
                            <th>Min Marks</th>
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
                                    style="width:50px; padding:4px; border:1px solid #cdd4db; border-radius:3px;">
                            </td>
                            <td>
                                <input type="text" name="subjects[{{ $sub->id }}][abbreviation]"
                                    value="{{ $sub->abbreviation }}" maxlength="10"
                                    style="width:80px; padding:4px; border:1px solid #cdd4db; border-radius:3px;" placeholder="e.g. ISW">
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
                            @foreach(['max_tu','max_ti','max_pu','max_pi'] as $field)
                            <td>
                                <input type="number" name="subjects[{{ $sub->id }}][{{ $field }}]"
                                    value="{{ $sub->{$field} }}" min="0" max="200"
                                    style="width:55px; padding:4px; border:1px solid #cdd4db; border-radius:3px;" placeholder="-">
                            </td>
                            @endforeach
                            <td>
                                <input type="number" name="subjects[{{ $sub->id }}][min_marks]"
                                    value="{{ $sub->min_marks ?? 20 }}" min="0" max="200"
                                    style="width:55px; padding:4px; border:1px solid #cdd4db; border-radius:3px;">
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
