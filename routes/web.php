<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FileUploadController;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingsController;
use App\Models\Teacher;
use App\Models\Subject;
use App\Models\Assignment;
use App\Models\AuditLog;

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

/*
|--------------------------------------------------------------------------
| Upload
|--------------------------------------------------------------------------
*/
Route::get('/upload', [FileUploadController::class, 'index'])->name('upload');
Route::get('/upload/sample', [FileUploadController::class, 'index'])->name('upload.sample');
Route::post('/upload/teachers', [FileUploadController::class, 'uploadTeachers'])->name('upload.teachers');
Route::post('/upload/subjects', [FileUploadController::class, 'uploadSubjects'])->name('upload.subjects');
Route::delete('/upload/teachers/clear', [FileUploadController::class, 'clearTeachers'])->name('upload.teachers.clear');
Route::delete('/upload/subjects/clear', [FileUploadController::class, 'clearSubjects'])->name('upload.subjects.clear');

/*
|--------------------------------------------------------------------------
| Validation
|--------------------------------------------------------------------------
*/
Route::get('/validation', [AssignmentController::class, 'validation'])->name('validation');

/*
|--------------------------------------------------------------------------
| Assignment
|--------------------------------------------------------------------------
*/
Route::get('/assignment', [AssignmentController::class, 'index'])->name('assignment');
Route::post('/assignment/generate', [AssignmentController::class, 'generateAI'])->name('assignment.generate');
Route::post('/assignment/override', [AssignmentController::class, 'manualOverride'])->name('assignment.override');
Route::delete('/assignment/clear', [AssignmentController::class, 'clearAll'])->name('assignment.clear');
Route::patch('/assignment/{assignment}/status', [AssignmentController::class, 'updateStatus'])->name('assignment.status');
Route::post('/assignment/{assignment}/approve', [AssignmentController::class, 'approve'])->name('assignment.approve');
Route::post('/assignment/{assignment}/reject', [AssignmentController::class, 'reject'])->name('assignment.reject');
Route::delete('/assignment/{assignment}', [AssignmentController::class, 'destroy'])->name('assignment.destroy');

/*
|--------------------------------------------------------------------------
| Teachers
|--------------------------------------------------------------------------
*/
Route::delete('/teachers/{teacher}', function (Teacher $teacher) {
    $name = $teacher->name;

    // Reset all their subjects back to unassigned before deleting
    Assignment::where('teacher_id', $teacher->id)
        ->whereIn('status', ['approved', 'flagged', 'pending'])
        ->each(function ($a) {
            Subject::find($a->subject_id)?->update(['status' => 'unassigned']);
        });

    // Delete all assignments then the teacher
    Assignment::where('teacher_id', $teacher->id)->delete();
    $teacher->delete();

    AuditLog::record(
        'Professor Removed', 'teacher',
        "Removed professor: {$name} and reset all their subjects to unassigned.",
        'warning'
    );

    return back()->with([
        'status'  => 'success',
        'message' => "✅ {$name} has been removed and their subjects returned to unassigned.",
    ]);
})->name('teacher.destroy');

/*
|--------------------------------------------------------------------------
| Reports
|--------------------------------------------------------------------------
*/
Route::get('/reports', [ReportController::class, 'index'])->name('reports');
Route::get('/reports/view', [ReportController::class, 'viewReport'])->name('reports.view');
Route::get('/reports/export/csv', [ReportController::class, 'exportCsv'])->name('reports.export.csv');
Route::get('/reports/export/html', [ReportController::class, 'exportHtml'])->name('reports.export.html');
Route::get('/reports/export/single/{teacher}/csv', [ReportController::class, 'exportSingleCsv'])->name('reports.export.single.csv');
Route::get('/reports/export/single/{teacher}/html', [ReportController::class, 'exportSingleHtml'])->name('reports.export.single.html');

/*
|--------------------------------------------------------------------------
| Settings
|--------------------------------------------------------------------------
*/
Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');

/*
|--------------------------------------------------------------------------
| API — slot conflict checking
|--------------------------------------------------------------------------
*/
Route::get('/api/teacher-used-slots/{teacher}', function (Teacher $teacher) {
    $used = Assignment::where('teacher_id', $teacher->id)
        ->whereNotNull('assigned_day')
        ->whereNotNull('assigned_time')
        ->whereIn('status', ['approved', 'flagged', 'pending'])
        ->with('subject')
        ->get()
        ->mapWithKeys(fn($a) => [
            strtolower($a->assigned_day) . '_' . $a->assigned_time => $a->subject->name ?? 'Unknown'
        ]);
    return response()->json($used);
});