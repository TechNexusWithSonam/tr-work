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
        $course     = null;
        $subjects   = collect();

        if ($courseCode) {
            $course   = Course::where('course_code', $courseCode)->first();
            $subjects = Subject::where('course_code', $courseCode)
                ->orderByRaw('COALESCE(sub_no, 999), subject_code')
                ->get();
        }

        return view('subjects.config', compact('courses', 'courseCode', 'course', 'subjects'));
    }

    public function updateCoursePolicy(Request $request)
    {
        $validated = $request->validate([
            'course_code'   => 'required|integer',
            'result_policy' => 'required|in:default,xmf',
            'ab_policy'     => 'required|in:fail,withheld',
        ]);

        Course::where('course_code', $validated['course_code'])
            ->update([
                'result_policy' => $validated['result_policy'],
                'ab_policy'     => $validated['ab_policy'],
            ]);

        return redirect()
            ->route('subjects.config', ['course_code' => $validated['course_code']])
            ->with('success', 'Course policy updated.');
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
                // Per-component minimum passing marks (null = not enforced separately)
                'min_tu'       => ($data['min_tu'] ?? '') !== '' ? (int)$data['min_tu'] : null,
                'min_ti'       => ($data['min_ti'] ?? '') !== '' ? (int)$data['min_ti'] : null,
                'min_pu'       => ($data['min_pu'] ?? '') !== '' ? (int)$data['min_pu'] : null,
                'min_pi'       => ($data['min_pi'] ?? '') !== '' ? (int)$data['min_pi'] : null,
                // null → use global default from config/university.php; 0 → disabled
                'grace_marks'  => ($data['grace_marks'] ?? '') !== '' ? (int)$data['grace_marks'] : null,
            ]);
        }
        return back()->with('success', count($rows) . ' subjects updated.');
    }
}
