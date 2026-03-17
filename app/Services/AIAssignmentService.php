<?php

namespace App\Services;

use App\Models\Teacher;
use App\Models\Subject;
use App\Models\Assignment;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AIAssignmentService
{
    private string $apiKey;
    private string $model = 'claude-sonnet-4-20250514';

    public function __construct()
    {
        $this->apiKey = config('services.anthropic.key', env('ANTHROPIC_API_KEY'));
    }

    public function generateAssignments(): array
    {
        $teachers = Teacher::where('status', 'active')->get();
        $subjects = Subject::where('status', 'unassigned')->get();

        // Only unassigned subjects are processed — existing assignments are never touched
        $existing = Assignment::whereIn('status', ['approved', 'flagged', 'pending'])->count();

        if ($teachers->isEmpty()) {
            return ['success' => false, 'message' => 'No professors found. Upload a professors CSV first.'];
        }
        if ($subjects->isEmpty()) {
            return [
                'success' => false,
                'message' => $existing > 0
                    ? "All {$existing} subject(s) are already assigned."
                    : 'No subjects found. Upload a subjects CSV first.',
            ];
        }

                try {
            $prompt        = $this->buildAssignmentPrompt($teachers, $subjects);
            $response      = $this->callClaudeAPI($prompt);
            $aiAssignments = $this->parseAIResponse($response);
            $saved         = $this->saveAssignments($aiAssignments, $teachers, $subjects);

            AuditLog::record('SmartLoad Assignment Generated', 'assignment',
                "Claude AI generated {$saved} assignments for " . $subjects->count() . " subjects",
                'success', ['mode' => 'ai']);

            return [
                'success'             => true,
                'assignments_created' => $saved,
                'message'             => "✅ {$saved} assignment(s) generated.",
            ];

        } catch (\Exception $e) {
            $err         = $e->getMessage();
            $useFallback = str_contains($err, 'credit') || str_contains($err, 'auth')
                        || str_contains($err, '401') || str_contains($err, '400');

            if ($useFallback) {
                Log::warning('Claude API unavailable, using SmartLoad expert system: ' . $err);
                return $this->generateSmartFallback($teachers, $subjects);
            }

            Log::error('AI Assignment Error: ' . $err);
            AuditLog::record('SmartLoad Failed', 'assignment', $err, 'error');
            return ['success' => false, 'message' => 'Assignment engine error: ' . $err];
        }
    }

    private function generateSmartFallback($teachers, $subjects): array
    {
        $assignments = [];
        $unitTracker = $teachers->mapWithKeys(fn($t) => [$t->id => $t->total_assigned_units])->toArray();

        // Pre-populate slotTracker with slots ALREADY used in the database
        // so SmartLoad never double-assigns a slot on a second run
        $slotTracker = [];
        Assignment::whereIn('status', ['approved', 'flagged', 'pending'])
            ->whereNotNull('assigned_day')
            ->whereNotNull('assigned_time')
            ->get()
            ->each(function ($a) use (&$slotTracker) {
                $key = strtolower($a->assigned_day) . '_' . $a->assigned_time;
                $slotTracker[$a->teacher_id][$key] = true;
            });
        $skipped     = [];

        // Sort teachers: full_time first, then part_time_load, then part_time
        $sorted = $teachers->sortBy(fn($t) => match($t->employment_type ?? 'full_time') {
            'full_time'      => 1,
            'part_time_load' => 2,
            default          => 3,
        });

        foreach ($subjects as $subject) {
            $requiredExp = array_map('strtolower', $subject->required_expertise ?? []);
            $bestTeacher = null;
            $bestScore   = -1;
            $bestSlot    = null;

            foreach ($sorted as $teacher) {
                $used      = $unitTracker[$teacher->id] ?? 0;
                $available = $teacher->max_units - $used;
                if ($available < $subject->units) continue;

                $teacherExp       = array_map('strtolower', $teacher->expertise ?? []);
                $expertiseMatches = count(array_intersect($requiredExp, $teacherExp));

                // Expertise required — skip if zero match
                if ($expertiseMatches === 0) continue;

                // Check if this teacher has at least one free slot
                $avail     = $teacher->availability ?? [];
                $usedSlots = $slotTracker[$teacher->id] ?? [];
                $freeSlot  = null;

                foreach ($avail as $slot) {
                    $slot = trim($slot);
                    if (!str_contains($slot, ':')) continue;
                    $cp  = strpos($slot, ':');
                    $day = trim(substr($slot, 0, $cp));
                    $tm  = trim(substr($slot, $cp + 1));
                    $key = strtolower($day) . '_' . $tm;

                    if (!isset($usedSlots[$key])) {
                        $freeSlot = ['day' => $day, 'time' => $tm, 'key' => $key];
                        break;
                    }
                }

                // No free slot for this teacher — skip them entirely
                if (!$freeSlot) continue;

                $deptMatch     = strtolower($teacher->department ?? '') === strtolower($subject->department ?? '');
                $capacityScore = $teacher->max_units > 0 ? ($available / $teacher->max_units) * 2 : 0;
                $score         = ($expertiseMatches * 10) + ($deptMatch ? 3 : 0) + $capacityScore;

                if ($score > $bestScore) {
                    $bestScore   = $score;
                    $bestTeacher = $teacher;
                    $bestSlot    = $freeSlot;
                }
            }

            // No qualified professor OR no free slot found — skip subject entirely
            if (!$bestTeacher || !$bestSlot) {
                $reason    = !$bestTeacher ? 'no qualified professor' : 'no available schedule slot';
                $skipped[] = $subject->name . " ({$reason})";
                continue;
            }

            // Lock the slot so no other subject gets it
            $slotTracker[$bestTeacher->id][$bestSlot['key']] = true;

            $maxPossible = (count($requiredExp) * 10) + 5;
            $matchScore  = $maxPossible > 0
                ? (int) min(100, max(60, round(($bestScore / $maxPossible) * 100))) : 70;

            $tExp      = implode(', ', $bestTeacher->expertise ?? []);
            $sExp      = implode(', ', $subject->required_expertise ?? []);
            $used      = $unitTracker[$bestTeacher->id];
            $max       = $bestTeacher->max_units;
            $rationale = "{$bestTeacher->name} assigned based on expertise match — "
                       . "teacher expertise [{$tExp}] matches subject requirement [{$sExp}]. "
                       . "Scheduled: {$bestSlot['day']} at {$bestSlot['time']}. "
                       . "Current load: {$used}/{$max} units.";

            $assignments[] = [
                'teacher_id'    => $bestTeacher->id,
                'subject_id'    => $subject->id,
                'match_score'   => $matchScore,
                'match_type'    => 'expertise',
                'rationale'     => $rationale,
                'assigned_day'  => $bestSlot['day'],
                'assigned_time' => $bestSlot['time'],
            ];

            $unitTracker[$bestTeacher->id] += $subject->units;
        }

        $saved = $this->saveAssignments($assignments, $teachers, $subjects);

        $skipMsg = !empty($skipped)
            ? " ⚠ " . count($skipped) . " subject(s) could not be assigned (no available slot or expertise match)."
            : '';

        AuditLog::record('SmartLoad Expert System Used', 'assignment',
            "Expert system generated {$saved} assignments.{$skipMsg}",
            empty($skipped) ? 'success' : 'warning');

        return [
            'success'             => true,
            'assignments_created' => $saved,
            'message'             => "✅ {$saved} assignment(s) generated.{$skipMsg}",
        ];
    }

    private function buildAssignmentPrompt($teachers, $subjects): string
    {
        $teacherData = $teachers->map(fn($t) => [
            'id'              => $t->id,
            'name'            => $t->name,
            'expertise'       => $t->expertise ?? [],
            'available_units' => max(0, $t->max_units - $t->total_assigned_units),
            'availability'    => $t->availability ?? [],
        ])->toArray();

        $subjectData = $subjects->map(fn($s) => [
            'id'                 => $s->id,
            'name'               => $s->name,
            'units'              => $s->units,
            'required_expertise' => $s->required_expertise ?? [],
        ])->toArray();

        return "You are an academic load assignment system for a Philippine college.\n\n"
             . "TEACHERS:\n" . json_encode($teacherData, JSON_PRETTY_PRINT)
             . "\n\nSUBJECTS:\n" . json_encode($subjectData, JSON_PRETTY_PRINT) . "\n\n"
             . "RULES:\n"
             . "1. ONLY assign a subject to a professor if their expertise array overlaps with the subject's required_expertise.\n"
             . "2. NEVER assign a subject to a professor with zero expertise overlap.\n"
             . "3. Respect available_units — do not exceed.\n"
             . "4. If no professor qualifies, skip the subject.\n\n"
             . "Respond ONLY with a valid JSON array:\n"
             . '[{"teacher_id":<n>,"subject_id":<n>,"match_score":<0-100>,"match_type":"expertise","rationale":"<reason>"}]';
    }

    private function callClaudeAPI(string $prompt): string
    {
        $response = Http::withHeaders([
            'x-api-key'         => $this->apiKey,
            'anthropic-version' => '2023-06-01',
            'Content-Type'      => 'application/json',
        ])->timeout(60)->post('https://api.anthropic.com/v1/messages', [
            'model'      => $this->model,
            'max_tokens' => 4096,
            'messages'   => [['role' => 'user', 'content' => $prompt]],
        ]);

        if (!$response->successful()) {
            throw new \Exception('API error: ' . $response->status() . ' - ' . $response->body());
        }

        return $response->json()['content'][0]['text'] ?? '';
    }

    private function parseAIResponse(string $response): array
    {
        $cleaned = trim(preg_replace('/```json\s*|\s*```/', '', $response));
        $result  = json_decode($cleaned, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \Exception('Failed to parse AI response: ' . json_last_error_msg());
        }
        return $result ?? [];
    }

    private function saveAssignments(array $aiAssignments, $teachers, $subjects): int
    {
        $saved       = 0;
        $unitTracker = [];

        foreach ($aiAssignments as $a) {
            $teacherId = $a['teacher_id'] ?? null;
            $subjectId = $a['subject_id'] ?? null;
            if (!$teacherId || !$subjectId) continue;

            $teacher = $teachers->find($teacherId);
            $subject = $subjects->find($subjectId);
            if (!$teacher || !$subject) continue;

            if (!isset($unitTracker[$teacherId])) {
                $unitTracker[$teacherId] = $teacher->total_assigned_units;
            }

            $newTotal   = $unitTracker[$teacherId] + $subject->units;
            $isOverload = $newTotal > $teacher->max_units;

            Assignment::updateOrCreate(
                ['subject_id' => $subjectId],
                [
                    'teacher_id'    => $teacherId,
                    'units'         => $subject->units,
                    'rationale'     => $a['rationale']     ?? 'Auto-assigned by SmartLoad',
                    'match_score'   => $a['match_score']   ?? 75,
                    'match_type'    => $a['match_type']    ?? 'expertise',
                    'assigned_day'  => $a['assigned_day']  ?? null,
                    'assigned_time' => $a['assigned_time'] ?? null,
                    'is_overload'   => $isOverload,
                    'status'        => $isOverload ? 'flagged' : 'approved',
                ]
            );

            $subject->update(['status' => 'assigned']);
            $unitTracker[$teacherId] = $newTotal;
            $saved++;
        }

        return $saved;
    }
}