<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Subject;
use Illuminate\Http\Request;

class SubjectConfigController extends Controller
{
    public function index(Request $request)
    {
        $courses    = Course::orderBy('course_code')->get();
        $courseCode = $request->input('course_code');
        $subjects   = collect();

        if ($courseCode) {
            $subjects = Subject::where('course_code', $courseCode)
                ->orderByRaw('COALESCE(sub_no, 999), subject_code')
                ->get();
        }

        return view('subjects.config', compact('courses', 'courseCode', 'subjects'));
    }

    public function update(Request $request, int $id)
    {
        $subject = Subject::findOrFail($id);
        $subject->update([
            'sub_no'       => $request->input('sub_no') ?: null,
            'abbreviation' => $request->input('abbreviation') ?: null,
            'credit'       => $request->input('credit', 2),
            'subject_type' => $request->input('subject_type', 'TH'),
            'max_tu'       => $request->input('max_tu') ?: null,
            'max_ti'       => $request->input('max_ti') ?: null,
            'max_pu'       => $request->input('max_pu') ?: null,
            'max_pi'       => $request->input('max_pi') ?: null,
            'min_marks'    => $request->input('min_marks', 20),
        ]);

        return back()->with('success', "Subject {$subject->subject_code} updated.");
    }

    public function bulkUpdate(Request $request)
    {
        $rows = $request->input('subjects', []);
        foreach ($rows as $id => $data) {
            $sub = Subject::find($id);
            if (!$sub) continue;
            $sub->update([
                'sub_no'       => $data['sub_no']       ?: null,
                'abbreviation' => $data['abbreviation'] ?: null,
                'credit'       => $data['credit']       ?? 2,
                'subject_type' => $data['subject_type'] ?? 'TH',
                'max_tu'       => $data['max_tu']       ?: null,
                'max_ti'       => $data['max_ti']       ?: null,
                'max_pu'       => $data['max_pu']       ?: null,
                'max_pi'       => $data['max_pi']       ?: null,
                'min_marks'    => $data['min_marks']    ?? 20,
            ]);
        }
        return back()->with('success', count($rows) . ' subjects updated.');
    }
}
