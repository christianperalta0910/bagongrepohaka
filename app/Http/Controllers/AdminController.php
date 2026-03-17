<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Teacher;
use App\Models\Subject;
use App\Models\AuditLog;
use App\Services\AIAssignmentService;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    public function __construct(private AIAssignmentService $aiService) {}

    public function index(Request $request)
    {
        $teacherQuery = Teacher::where('status', 'active')
            ->whereHas('activeAssignments');

        if ($request->filled('search')) {
            $search = $request->search;
            $teacherQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('employee_id', 'like', "%{$search}%")
                  ->orWhereHas('activeAssignments', fn ($a) =>
                      $a->whereHas('subject', fn ($s) =>
                          $s->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%")
                      )
                  );
            });
        }

        if ($request->filled('status') && $request->status !== 'all') {
            if ($request->status === 'overload') {
                $teacherQuery->whereHas('activeAssignments', fn ($a) => $a->where('is_overload', true));
            } else {
                $teacherQuery->whereHas('activeAssignments', fn ($a) => $a->where('status', $request->status));
            }
        }

        if ($request->filled('match_type') && $request->match_type !== 'all') {
            $teacherQuery->whereHas('activeAssignments', fn ($a) => $a->where('match_type', $request->match_type));
        }

        // Sort by employment priority: Full Time → Part Time Load → Part Time
        $pagedTeachers = $teacherQuery
            ->orderByRaw("CASE employment_type
                WHEN 'full_time'      THEN 1
                WHEN 'part_time_load' THEN 2
                WHEN 'part_time'      THEN 3
                ELSE 2 END")
            ->orderBy('name')
            ->paginate(4)
            ->withQueryString();

        $pagedTeachers->each(fn ($t) => $t->load([
            'activeAssignments' => fn ($q) => $q->with('subject')->orderBy('created_at'),
        ]));

        $stats = [
            'total'    => Assignment::count(),
            'approved' => Assignment::where('status', 'approved')->count(),
            'flagged'  => Assignment::where('status', 'flagged')->count(),
            'pending'  => Assignment::where('status', 'pending')->count(),
        ];

        $teachers = Teacher::where('status', 'active')
            ->orderByRaw("CASE employment_type
                WHEN 'full_time'      THEN 1
                WHEN 'part_time_load' THEN 2
                WHEN 'part_time'      THEN 3
                ELSE 2 END")
            ->orderBy('name')
            ->get();

        $subjects = Subject::where('status', 'unassigned')->orderBy('name')->get();

        return view('assignment', compact('pagedTeachers', 'stats', 'teachers', 'subjects'));
    }

    /**
     * Run AI SmartLoad — uses AIAssignmentService with employment priority
     */
    public function generateAI()
    {
        $result = $this->aiService->generateAssignments();

        return back()->with([
            'status'  => $result['success'] ? 'success' : 'error',
            'message' => $result['message'],
        ]);
    }

    /**
     * Update assignment status (approved / flagged / pending)
     */
    public function updateStatus(Request $request, Assignment $assignment)
    {
        $request->validate(['status' => 'required|in:approved,flagged,pending']);

        $assignment->update(['status' => $request->status]);

        AuditLog::record(
            'Assignment Status Updated', 'assignment',
            "Status set to {$request->status}: {$assignment->teacher?->name} → {$assignment->subject?->name}",
            'success'
        );

        return back()->with(['status' => 'success', 'message' => 'Assignment status updated.']);
    }

    /**
     * Approve an assignment
     */
    public function approve(Assignment $assignment)
    {
        $assignment->update(['status' => 'approved']);

        AuditLog::record(
            'Assignment Approved', 'assignment',
            "Approved: {$assignment->teacher?->name} → {$assignment->subject?->name}",
            'success'
        );

        return back()->with(['status' => 'success', 'message' => 'Assignment approved.']);
    }

    /**
     * Reject an assignment
     */
    public function reject(Assignment $assignment)
    {
        $assignment->update(['status' => 'rejected']);
        $assignment->subject?->update(['status' => 'unassigned']);

        AuditLog::record(
            'Assignment Rejected', 'assignment',
            "Rejected: {$assignment->teacher?->name} → {$assignment->subject?->name}",
            'warning'
        );

        return back()->with(['status' => 'warning', 'message' => 'Assignment rejected.']);
    }

    /**
     * Manual override — ADDS a subject to a professor's load
     * Saves assigned day/time and checks for slot conflicts
     */
    public function manualOverride(Request $request)
    {
        $request->validate([
            'teacher_id'      => 'required|exists:teachers,id',
            'subject_id'      => 'required|exists:subjects,id',
            'override_reason' => 'required|string|max:500',
            'assigned_day'    => 'nullable|string|max:10',
            'assigned_time'   => 'nullable|string|max:30',
        ]);

        $teacher = Teacher::findOrFail($request->teacher_id);
        $subject = Subject::findOrFail($request->subject_id);

        // Server-side slot conflict check
        if ($request->assigned_day && $request->assigned_time) {
            $conflict = Assignment::where('teacher_id', $teacher->id)
                ->where('assigned_day', $request->assigned_day)
                ->where('assigned_time', $request->assigned_time)
                ->whereIn('status', ['approved', 'flagged', 'pending'])
                ->where('subject_id', '!=', $subject->id)
                ->with('subject')
                ->first();

            if ($conflict) {
                return back()->with([
                    'status'  => 'error',
                    'message' => "❌ Slot conflict: {$request->assigned_day} at {$request->assigned_time} is already used by '{$conflict->subject?->name}' for {$teacher->name}. Choose a different slot.",
                ])->withInput();
            }
        }

        // Check for overload
        $newTotal   = $teacher->total_assigned_units + $subject->units;
        $isOverload = $newTotal > $teacher->max_units;

        $dayTime   = $request->assigned_day && $request->assigned_time
            ? " Scheduled: {$request->assigned_day} at {$request->assigned_time}."
            : '';

        $rationale = "Manual override by Program Chair. Reason: {$request->override_reason}.{$dayTime} "
                   . "Teacher expertise: [" . implode(', ', $teacher->expertise ?? []) . "].";

        // Add or update assignment (keeps all other assignments intact)
        Assignment::updateOrCreate(
            ['subject_id' => $subject->id],
            [
                'teacher_id'      => $teacher->id,
                'units'           => $subject->units,
                'match_score'     => 100,
                'match_type'      => 'manual_override',
                'assigned_day'    => $request->assigned_day,
                'assigned_time'   => $request->assigned_time,
                'status'          => $isOverload ? 'flagged' : 'approved',
                'is_overload'     => $isOverload,
                'rationale'       => $rationale,
                'override_reason' => $request->override_reason,
                'overridden_by'   => 'Program Chair',
            ]
        );

        $subject->update(['status' => 'assigned']);

        // Append new slot to teacher availability if not already there
        if ($request->assigned_day && $request->assigned_time) {
            $slotKey  = strtolower($request->assigned_day) . ':' . $request->assigned_time;
            $existing = $teacher->availability ?? [];
            if (!in_array($slotKey, $existing)) {
                $existing[] = $slotKey;
                $teacher->update(['availability' => $existing]);
            }
        }

        AuditLog::record(
            'Manual Override Applied', 'assignment',
            "Override: {$teacher->name} → {$subject->name}.{$dayTime} Reason: {$request->override_reason}",
            $isOverload ? 'warning' : 'success'
        );

        $msg = "✅ {$subject->name} added to {$teacher->name}'s load.";
        if ($request->assigned_day && $request->assigned_time) {
            $msg .= " Scheduled: {$request->assigned_day} at {$request->assigned_time}.";
        }
        if ($isOverload) $msg .= ' ⚠ Overload warning — assignment flagged.';

        return back()->with([
            'status'  => $isOverload ? 'warning' : 'success',
            'message' => $msg,
        ]);
    }

    /**
     * Remove a single assignment from a professor's load
     */
    public function destroy(Assignment $assignment)
    {
        $teacherName = $assignment->teacher?->name ?? 'Unknown';
        $subjectName = $assignment->subject?->name ?? 'Unknown';
        $subjectId   = $assignment->subject_id;

        $assignment->delete();

        // Return subject to unassigned only if no other active assignments remain
        $remaining = Assignment::where('subject_id', $subjectId)
            ->whereIn('status', ['approved', 'flagged', 'pending'])
            ->count();
        if ($remaining === 0) {
            Subject::find($subjectId)?->update(['status' => 'unassigned']);
        }

        AuditLog::record(
            'Assignment Removed', 'assignment',
            "Removed: {$teacherName} → {$subjectName}",
            'warning'
        );

        return back()->with([
            'status'  => 'success',
            'message' => "{$subjectName} removed from {$teacherName}'s load.",
        ]);
    }

    /**
     * Clear all assignments and reset
     */
    public function clearAll()
    {
        Assignment::truncate();
        Subject::query()->update(['status' => 'unassigned']);
        Teacher::query()->update(['current_units' => 0]);

        AuditLog::record('Assignments Cleared', 'assignment', 'All assignments cleared', 'warning');

        return back()->with(['status' => 'success', 'message' => 'All assignments cleared.']);
    }

    /**
     * Data validation summary page
     */
    public function validation()
    {
        $teacherStats = [
            'total'            => Teacher::count(),
            'active'           => Teacher::where('status', 'active')->count(),
            'no_expertise'     => Teacher::where('expertise', '[]')->orWhereNull('expertise')->count(),
        ];

        $subjectStats = [
            'total'            => Subject::count(),
            'unassigned'       => Subject::where('status', 'unassigned')->count(),
            'no_expertise_req' => Subject::where('required_expertise', '[]')->orWhereNull('required_expertise')->count(),
        ];

        $recentLogs = AuditLog::orderBy('created_at', 'desc')->limit(15)->get();

        return view('validation', compact('teacherStats', 'subjectStats', 'recentLogs'));
    }
}