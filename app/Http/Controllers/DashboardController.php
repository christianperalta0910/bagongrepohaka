<?php

namespace App\Http\Controllers;

use App\Models\Teacher;
use App\Models\Subject;
use App\Models\Assignment;
use App\Models\AuditLog;

class DashboardController extends Controller
{
    public function index()
    {
        $stats = [
            'total_teachers'      => Teacher::where('status', 'active')->count(),
            'total_subjects'      => Subject::count(),
            'assigned_subjects'   => Subject::where('status', 'assigned')->count(),
            'pending_assignments' => Assignment::where('status', 'pending')->count(),
            'flagged_assignments' => Assignment::where('status', 'flagged')->count(),
            'approved_assignments'=> Assignment::where('status', 'approved')->count(),
        ];

        $stats['unassigned_subjects'] = $stats['total_subjects'] - $stats['assigned_subjects'];
        $stats['assignment_rate']     = $stats['total_subjects'] > 0
            ? round(($stats['assigned_subjects'] / $stats['total_subjects']) * 100)
            : 0;

        $recentActivity     = AuditLog::orderBy('created_at', 'desc')->limit(8)->get();
        $overloadedTeachers = Teacher::where('status', 'active')->get()->filter(fn($t) => $t->is_overloaded);

        $systemStatus = [
            ['name' => 'Data Validation'],
            ['name' => 'AI Assignment Engine'],
            ['name' => 'Report Generator'],
            ['name' => 'Database Sync'],
        ];

        $teachers = Teacher::where('status', 'active')->orderBy('name')->get();

        $subjects = Subject::with(['assignments' => function($q) {
            $q->with('teacher')->whereIn('status', ['approved', 'flagged', 'pending']);
        }])->orderBy('name')->get();

        // Pre-build subject data for JS modal (all processing done in PHP)
        $subjectData = $subjects->map(function($s) {
            return [
                'id'     => $s->id,
                'name'   => $s->name,
                'code'   => $s->code,
                'units'  => $s->units,
                'status' => $s->status,
                'assignments' => $s->assignments->map(function($a) {
                    if (!$a->teacher) return null;
                    $t = $a->teacher;

                    // Load all assignments for this teacher
                    $allAssignments = Assignment::with('subject')
                        ->where('teacher_id', $t->id)
                        ->whereIn('status', ['approved', 'flagged', 'pending'])
                        ->get()
                        ->map(fn($x) => [
                            'subject_name' => $x->subject->name ?? 'N/A',
                            'subject_code' => $x->subject->code ?? '',
                            'units'        => $x->units,
                            'day'          => $x->assigned_day,
                            'time'         => $x->assigned_time,
                            'status'       => $x->status,
                            'is_overload'  => $x->is_overload,
                        ]);

                    return [
                        'teacher_name'    => $t->name,
                        'employee_id'     => $t->employee_id,
                        'department'      => $t->department,
                        'current_units'   => $t->total_assigned_units,
                        'max_units'       => $t->max_units,
                        'load_pct'        => $t->load_percentage,
                        'assignment_day'  => $a->assigned_day,
                        'assignment_time' => $a->assigned_time,
                        'status'          => $a->status,
                        'is_overload'     => $a->is_overload,
                        'match_type'      => $a->match_type,
                        'all_assignments' => $allAssignments,
                    ];
                })->filter()->values(),
            ];
        });

        return view('dashboard', compact(
            'stats', 'recentActivity', 'overloadedTeachers',
            'systemStatus', 'teachers', 'subjects', 'subjectData'
        ));
    }
}