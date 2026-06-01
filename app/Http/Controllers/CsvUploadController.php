<?php

namespace App\Http\Controllers;

use App\Models\College;
use App\Models\Course;
use App\Models\Mark;
use App\Models\Student;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CsvUploadController extends Controller
{
    public function index()
    {
        $courses = Course::orderBy('course_code')->get();
        return view('upload.index', compact('courses'));
    }

    public function upload(Request $request)
    {
        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt|max:10240',
            'course_code' => 'required|integer',
        ]);

        $file = $request->file('csv_file');
        $courseCode = (int) $request->input('course_code');
        $handle = fopen($file->getRealPath(), 'r');

        if (!$handle) {
            return back()->withErrors(['csv_file' => 'Could not read the file.']);
        }

        $headers = fgetcsv($handle);
        if (!$headers) {
            fclose($handle);
            return back()->withErrors(['csv_file' => 'CSV file is empty or unreadable.']);
        }

        // Normalize header names
        $headers = array_map('trim', $headers);
        $headerMap = array_flip($headers);

        $required = ['centrecode', 'CourseCode', 'SubjectCode', 'RollNo', 'StudentName',
                     'CollegeCode', 'TIMARKS', 'TUMARKS', 'ModerationMarks', 'examtype', 'DataType'];

        foreach ($required as $col) {
            if (!isset($headerMap[$col])) {
                fclose($handle);
                return back()->withErrors(['csv_file' => "Missing required column: {$col}"]);
            }
        }

        $inserted = 0;
        $skipped = 0;

        DB::beginTransaction();
        try {
            while (($row = fgetcsv($handle)) !== false) {
                if (count($row) < count($headers)) {
                    $skipped++;
                    continue;
                }

                $data = array_combine($headers, $row);

                $rowCourse = (int) trim($data['CourseCode']);
                if ($rowCourse !== $courseCode) {
                    $skipped++;
                    continue;
                }

                $centreCode  = (int) trim($data['centrecode']);
                $subjectCode = (int) trim($data['SubjectCode']);
                $rollNo      = (int) trim($data['RollNo']);
                $studentName = trim($data['StudentName']);
                $collegeCode = ltrim(trim($data['CollegeCode']), "'");
                $tiMarks     = is_numeric(trim($data['TIMARKS'])) ? (int) trim($data['TIMARKS']) : 0;
                $tuMarks     = is_numeric(trim($data['TUMARKS'])) ? (int) trim($data['TUMARKS']) : 0;
                $moderation  = trim($data['ModerationMarks']) === 'NULL' ? null : (int) trim($data['ModerationMarks']);
                $examType    = trim($data['examtype']);
                $dataType    = trim($data['DataType']);

                // Upsert college
                College::firstOrCreate(
                    ['centre_code' => $centreCode, 'college_code' => $collegeCode]
                );

                // Upsert course
                Course::firstOrCreate(['course_code' => $rowCourse]);

                // Upsert subject
                Subject::firstOrCreate(
                    ['subject_code' => $subjectCode],
                    ['course_code' => $rowCourse]
                );

                // Upsert student
                Student::updateOrCreate(
                    ['roll_no' => $rollNo],
                    ['student_name' => $studentName, 'college_code' => $collegeCode, 'course_code' => $rowCourse]
                );

                // Insert mark record
                Mark::create([
                    'centre_code'      => $centreCode,
                    'course_code'      => $rowCourse,
                    'subject_code'     => $subjectCode,
                    'roll_no'          => $rollNo,
                    'student_name'     => $studentName,
                    'college_code'     => $collegeCode,
                    'ti_marks'         => $tiMarks,
                    'tu_marks'         => $tuMarks,
                    'moderation_marks' => $moderation,
                    'exam_type'        => $examType,
                    'data_type'        => $dataType,
                ]);

                $inserted++;
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            fclose($handle);
            return back()->withErrors(['csv_file' => 'Import failed: ' . $e->getMessage()]);
        }

        fclose($handle);

        return redirect()->route('results.index', ['course_code' => $courseCode])
            ->with('success', "Import complete: {$inserted} records inserted, {$skipped} skipped.");
    }
}
