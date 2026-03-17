<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Teacher;
use App\Models\Subject;
use App\Models\AuditLog;
use App\Services\AIAssignmentService;
use Illuminate\Http\Request;

class AssignmentController extends Controller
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

        // Sort by employment priority: full_time first, then part_time_load, then part_time
        $pagedTeachers = $teacherQuery->orderByRaw("CASE employment_type
            WHEN 'full_time'      THEN 1
            WHEN 'part_time_load' THEN 2
            WHEN 'part_time'      THEN 3
            ELSE 2 END")
            ->orderBy('name')
            ->paginate(4)
            ->withQueryString();

        $pagedTeachers->each(fn ($t) => $t->load([
            'activeAssignments' => fn ($q) => $q->with('subject')->whereIn('status', ['approved','flagged','pending'])->orderBy('created_at'),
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
            ->with('activeAssignments')
            ->get();

        $subjects = Subject::where('status', 'unassigned')->orderBy('name')->get();

        return view('assignment', compact('pagedTeachers', 'stats', 'teachers', 'subjects'));
    }

    /**
     * Run AI SmartLoad — uses Claude API if available, falls back to expert system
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
     * Manual override — ADDS a subject to a professor's load without removing existing ones.
     * Also saves the assigned day/time and checks for slot conflicts.
     */
    public function manualOverride(Request $request)
    {
        $request->validate([
            'teacher_id'      => 'required|exists:teachers,id',
            'subject_id'      => 'required|array|min:1',
            'subject_id.*'    => 'required|exists:subjects,id',
            'override_reason' => 'required|string|max:500',
            'assigned_day'    => 'nullable|array',
            'assigned_time'   => 'nullable|array',
        ]);

        $teacher     = Teacher::findOrFail($request->teacher_id);
        $subjectIds  = array_filter((array) $request->subject_id);
        $days        = (array) ($request->assigned_day  ?? []);
        $times       = (array) ($request->assigned_time ?? []);
        $saved       = [];
        $anyOverload = false;
        $conflicts   = [];

        foreach ($subjectIds as $i => $subjectId) {
            if (empty($subjectId)) continue;

            $subject      = Subject::findOrFail($subjectId);
            $assignedDay  = !empty($days[$i])  ? $days[$i]  : null;
            $assignedTime = !empty($times[$i]) ? $times[$i] : null;

            // Slot conflict check
            if ($assignedDay && $assignedTime) {
                $conflict = Assignment::where('teacher_id', $teacher->id)
                    ->where('assigned_day', $assignedDay)
                    ->where('assigned_time', $assignedTime)
                    ->whereIn('status', ['approved', 'flagged', 'pending'])
                    ->where('subject_id', '!=', $subject->id)
                    ->with('subject')->first();

                if ($conflict) {
                    $conflicts[] = "{$subject->name}: {$assignedDay} at {$assignedTime} is already used by '{$conflict->subject?->name}'.";
                    $assignedDay  = null;
                    $assignedTime = null;
                }
            }

            $newTotal    = $teacher->fresh()->total_assigned_units + $subject->units;
            $isOverload  = $newTotal > $teacher->max_units;
            if ($isOverload) $anyOverload = true;

            $dayTime   = $assignedDay && $assignedTime ? " Scheduled: {$assignedDay} at {$assignedTime}." : '';
            $rationale = "Manually assigned. Reason: {$request->override_reason}.{$dayTime}";

            Assignment::updateOrCreate(
                ['subject_id' => $subject->id],
                [
                    'teacher_id'      => $teacher->id,
                    'units'           => $subject->units,
                    'match_score'     => 100,
                    'match_type'      => 'manual_override',
                    'assigned_day'    => $assignedDay,
                    'assigned_time'   => $assignedTime,
                    'status'          => $isOverload ? 'flagged' : 'approved',
                    'is_overload'     => $isOverload,
                    'rationale'       => $rationale,
                    'override_reason' => $request->override_reason,
                    'overridden_by'   => 'Program Chair',
                ]
            );

            $subject->update(['status' => 'assigned']);

            // Add slot to availability if new
            if ($assignedDay && $assignedTime) {
                $slotKey  = strtolower($assignedDay) . ':' . $assignedTime;
                $existing = $teacher->fresh()->availability ?? [];
                if (!in_array($slotKey, $existing)) {
                    $existing[] = $slotKey;
                    $teacher->update(['availability' => $existing]);
                }
            }

            $saved[] = $subject->name;
        }

        // Sync current_units
        $teacher->update(['current_units' => $teacher->fresh()->total_assigned_units]);

        AuditLog::record(
            'Subjects Assigned', 'assignment',
            "Assigned to {$teacher->name}: " . implode(', ', $saved) . ". Reason: {$request->override_reason}",
            $anyOverload ? 'warning' : 'success'
        );

        $msg = "✅ " . count($saved) . " subject(s) added to {$teacher->name}: " . implode(', ', $saved) . ".";
        if (!empty($conflicts)) $msg .= " ⚠ Slot conflicts skipped: " . implode(' ', $conflicts);
        if ($anyOverload)        $msg .= " ⚠ Some assignments exceed the unit limit and were flagged.";

        return redirect()->route('assignment')->with([
            'status'  => $anyOverload ? 'warning' : 'success',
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

        // Return subject to unassigned if no other active assignments remain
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