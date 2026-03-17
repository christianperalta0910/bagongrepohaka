<?php

namespace App\Http\Controllers;

use App\Services\CsvParserService;
use Illuminate\Http\Request;
use App\Models\AuditLog;
use App\Models\Teacher;
use App\Models\Subject;
use App\Models\Assignment;

class FileUploadController extends Controller
{
    private array $allowedExtensions = ['csv', 'txt'];

    private array $rejectedTypes = [
        'xlsx' => 'Excel (.xlsx)', 'xls' => 'Excel (.xls)',
        'pdf'  => 'PDF',           'doc' => 'Word (.doc)',
        'docx' => 'Word (.docx)',  'json' => 'JSON',
    ];

    public function __construct(private CsvParserService $parser) {}

    public function index(Request $request)
    {
        if ($request->has('sample')) {
            $type = $request->sample;
            $path = storage_path("app/samples/{$type}_sample.csv");
            if (in_array($type, ['teachers', 'subjects']) && file_exists($path)) {
                return response()->download($path, "{$type}_sample.csv", ['Content-Type' => 'text/csv']);
            }
        }

        return view('upload', [
            'uploadedFiles' => AuditLog::where('module', 'upload')->orderBy('created_at', 'desc')->paginate(10),
            'teacherCount'  => Teacher::count(),
            'subjectCount'  => Subject::count(),
        ]);
    }

    public function uploadTeachers(Request $request)
    {
        if (!$request->hasFile('file') || !$request->file('file')->isValid()) {
            return back()->with(['status' => 'error', 'message' => 'No valid file received.']);
        }

        $file = $request->file('file');
        $ext  = strtolower($file->getClientOriginalExtension());

        if (!in_array($ext, $this->allowedExtensions)) {
            $friendly = $this->rejectedTypes[$ext] ?? strtoupper($ext);
            return back()->with([
                'status'  => 'error',
                'message' => "❌ {$friendly} files are not supported. Please save your file as CSV first (File → Save As → CSV).",
            ]);
        }

        $result  = $this->parser->parseTeachers($file);
        $skipped = $result['skipped'] ?? [];

        // ── REMOVED: no longer wipe assignments on upload ──
        // Existing assignments and schedules are preserved.
        // Only newly imported professors will be processed by SmartLoad.

        if ($result['imported'] === 0 && !empty($skipped)) {
            $names   = collect($skipped)->map(function($s) {
                preg_match('/^Line \d+: (.+?) \(/', $s, $m);
                return $m[1] ?? $s;
            })->join(', ');
            $status  = 'warning';
            $message = "⚠ No new professors imported — the following are already in the system: {$names}.";
        } elseif ($result['imported'] === 0) {
            $status  = 'error';
            $message = "❌ No professors were imported. Please check your CSV file format.";
        } else {
            $status  = empty($result['errors']) ? 'success' : 'warning';
            $message = "✅ {$result['imported']} new professor(s) added. Existing assignments are untouched.";
            if (!empty($skipped))            $message .= " ⏭ " . count($skipped) . " already existed and were skipped.";
            if (!empty($result['errors']))   $message .= " ❌ " . count($result['errors']) . " row(s) had errors.";
            if (!empty($result['warnings'])) $message .= " ⚠ " . count($result['warnings']) . " warning(s).";
            $message .= " Run AI SmartLoad to assign the new professors.";
        }

        AuditLog::record('Teachers Uploaded', 'upload',
            "{$result['imported']} professor(s) imported.", 'success');

        return back()->with([
            'status'   => $status,
            'message'  => $message,
            'errors'   => $result['errors'],
            'warnings' => $result['warnings'] ?? [],
            'skipped'  => $skipped,
        ]);
    }

    public function uploadSubjects(Request $request)
    {
        if (!$request->hasFile('file') || !$request->file('file')->isValid()) {
            return back()->with(['status' => 'error', 'message' => 'No valid file received.']);
        }

        $file = $request->file('file');
        $ext  = strtolower($file->getClientOriginalExtension());

        if (!in_array($ext, $this->allowedExtensions)) {
            $friendly = $this->rejectedTypes[$ext] ?? strtoupper($ext);
            return back()->with([
                'status'  => 'error',
                'message' => "❌ {$friendly} files are not supported. Please save your file as CSV first (File → Save As → CSV).",
            ]);
        }

        $result  = $this->parser->parseSubjects($file);
        $skipped = $result['skipped'] ?? [];

        // ── REMOVED: no longer wipe assignments on upload ──
        // Existing assignments and schedules are preserved.
        // Only newly imported subjects will be picked up by SmartLoad.

        if ($result['imported'] === 0 && !empty($skipped)) {
            $names   = collect($skipped)->map(function($s) {
                preg_match('/^Line \d+: (.+?) \(/', $s, $m);
                return $m[1] ?? $s;
            })->join(', ');
            $status  = 'warning';
            $message = "⚠ No new subjects imported — the following are already in the system: {$names}.";
        } elseif ($result['imported'] === 0) {
            $status  = 'error';
            $message = "❌ No subjects were imported. Please check your CSV file format.";
        } else {
            $status  = empty($result['errors']) ? 'success' : 'warning';
            $message = "✅ {$result['imported']} new subject(s) added. Existing assignments are untouched.";
            if (!empty($skipped))            $message .= " ⏭ " . count($skipped) . " already existed and were skipped.";
            if (!empty($result['errors']))   $message .= " ❌ " . count($result['errors']) . " row(s) had errors.";
            if (!empty($result['warnings'])) $message .= " ⚠ " . count($result['warnings']) . " warning(s).";
            $message .= " Run AI SmartLoad to assign the new subjects.";
        }

        AuditLog::record('Subjects Uploaded', 'upload',
            "{$result['imported']} subject(s) imported.", 'success');

        return back()->with([
            'status'   => $status,
            'message'  => $message,
            'errors'   => $result['errors'],
            'warnings' => $result['warnings'] ?? [],
            'skipped'  => $skipped,
        ]);
    }

    public function clearTeachers()
    {
        Teacher::truncate();
        Assignment::truncate();
        Subject::query()->update(['status' => 'unassigned']);
        AuditLog::record('Teachers Cleared', 'upload', 'All teacher records cleared', 'warning');
        return back()->with(['status' => 'success', 'message' => 'All teacher records cleared.']);
    }

    public function clearSubjects()
    {
        Subject::truncate();
        Assignment::truncate();
        AuditLog::record('Subjects Cleared', 'upload', 'All subject records cleared', 'warning');
        return back()->with(['status' => 'success', 'message' => 'All subject records cleared.']);
    }

    public function destroyTeacher(\App\Models\Teacher $teacher)
    {
        $name = $teacher->name;
        Assignment::where('teacher_id', $teacher->id)->each(function($a) {
            $a->subject?->update(['status' => 'unassigned']);
            $a->delete();
        });
        $teacher->delete();
        AuditLog::record('Professor Removed', 'upload', "Professor {$name} removed", 'warning');
        return redirect()->route('dashboard')->with([
            'status'  => 'success',
            'message' => "{$name} has been removed from the system.",
        ]);
    }
}