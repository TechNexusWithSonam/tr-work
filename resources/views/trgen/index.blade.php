@extends('layouts.app')

@section('title', 'Generate TR')

@section('content')
<div class="card" style="max-width:700px; margin-top:16px;">
    <div class="card-title">Generate Tabulation Register (TR)</div>

    <form method="POST" action="{{ route('trgen.generate') }}">
        @csrf

        <div class="form-group">
            <label>Course Code *</label>
            <select name="course_code" class="form-control" required>
                <option value="">-- Select Course --</option>
                @foreach($courses as $c)
                    <option value="{{ $c->course_code }}"
                        {{ (old('course_code') ?? request('course_code')) == $c->course_code ? 'selected' : '' }}>
                        {{ $c->course_code }}{{ $c->course_name ? ' - '.$c->course_name : '' }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="form-group">
            <label>University Name *</label>
            <input type="text" name="uni_name" class="form-control"
                value="{{ old('uni_name', 'RASHTRASANT TUKADOJI MAHARAJ NAGPUR UNIVERSITY') }}" required>
        </div>

        <div class="form-group">
            <label>Degree Title (e.g. BACHELOR OF SOCIAL WORK (BSW) (NEP)) *</label>
            <input type="text" name="degree_title" class="form-control"
                value="{{ old('degree_title', 'BACHELOR OF SOCIAL WORK (BSW) (NEP)') }}" required>
        </div>

        <div class="form-group">
            <label>Semester (e.g. FIRST SEMESTER) *</label>
            <input type="text" name="semester" class="form-control"
                value="{{ old('semester', 'FIRST SEMESTER') }}" required>
        </div>

        <div class="form-group">
            <label>Season (e.g. WINTER - 2025) *</label>
            <input type="text" name="season" class="form-control"
                value="{{ old('season', 'WINTER - 2025') }}" required>
        </div>

        <div class="form-group">
            <label>Result Date (e.g. 25/04/2026) *</label>
            <input type="text" name="result_date" class="form-control"
                value="{{ old('result_date', date('d/m/Y')) }}" required>
        </div>

        <div class="form-group">
            <label>Result Policy</label>
            <select name="result_policy" class="form-control">
                <option value="default" {{ old('result_policy') === 'default' ? 'selected' : '' }}>
                    Default — show grade (failed subjects show F|0|0)
                </option>
                <option value="xmf" {{ old('result_policy', 'xmf') === 'xmf' ? 'selected' : '' }}>
                    XMF — passed subjects marked XMF when student overall FAIL; exemption lists passed subjects
                </option>
            </select>
        </div>

        <div style="display:flex; gap:12px; margin-top:8px;">
            <button type="submit" class="btn btn-success">Download TR (.txt)</button>
            <a href="{{ route('subjects.config', ['course_code' => request('course_code')]) }}"
               class="btn btn-primary">Configure Subjects First</a>
        </div>
    </form>
</div>

<div class="card" style="max-width:700px;">
    <div class="card-title">How to Generate TR</div>
    <ol style="font-size:13px; line-height:1.9; color:#555; padding-left:20px;">
        <li>Upload <strong>Enrollment CSV</strong> for the course (populates student profiles &amp; subjects)</li>
        <li>Upload <strong>Marks CSV</strong> for the course (populates TI/TU marks)</li>
        <li>Go to <strong>Configure Subjects</strong> → set abbreviation, credit, max marks, subject type for each subject</li>
        <li>Come back here, fill the form, and click <strong>Download TR</strong></li>
    </ol>
</div>
@endsection
