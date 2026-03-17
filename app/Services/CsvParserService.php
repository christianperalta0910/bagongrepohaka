<?php

namespace App\Services;

use App\Models\Teacher;
use App\Models\Subject;
use App\Models\AuditLog;
use Illuminate\Http\UploadedFile;

class CsvParserService
{
    public function parseTeachers(UploadedFile $file): array
    {
        $rows     = $this->parseCsvFile($file);
        $imported = 0;
        $errors   = [];
        $warnings = [];
        $skipped  = [];

        foreach ($rows as $index => $row) {
            $lineNum = $index + 2;

            $employeeId = $this->getValue($row, ['employee_id']);
            $name       = $this->getValue($row, ['name']);

            if (empty($name)) {
                $errors[] = "Line {$lineNum}: Missing teacher name — row skipped.";
                continue;
            }
            if (empty($employeeId)) {
                $errors[] = "Line {$lineNum}: Missing employee ID for '{$name}' — row skipped.";
                continue;
            }

            $email        = $this->getValue($row, ['email']);
            $department   = $this->getValue($row, ['department', 'dept']);
            $expertiseRaw = $this->getValue($row, ['expertise', 'expertise_areas']);
            $maxUnits     = (int) ($this->getValue($row, ['max_units', 'maximum_units', 'max units']) ?: 21);
            $availability = $this->getValue($row, ['availability', 'available_days']);

            $expertise       = array_values(array_filter(array_map('trim', explode(',', $expertiseRaw ?: ''))));
            $availabilityArr = $availability
                ? array_values(array_filter(array_map('trim', explode(',', $availability))))
                : [];

            // Parse employment type — normalize input first
            $employmentRaw  = $this->getValue($row, ['employment_type', 'employment type', 'type']);
            $employmentType = 'full_time'; // default

            if ($employmentRaw) {
                // Normalize: lowercase, replace spaces/dashes with underscores
                $emp = strtolower(trim($employmentRaw));
                $emp = str_replace([' ', '-'], '_', $emp);

                // Match exact values first
                if ($emp === 'full_time' || $emp === 'fulltime' || $emp === 'full') {
                    $employmentType = 'full_time';
                } elseif ($emp === 'part_time_load' || $emp === 'parttimeload' || str_contains($emp, 'load')) {
                    $employmentType = 'part_time_load';
                } elseif ($emp === 'part_time' || $emp === 'parttime' || $emp === 'part') {
                    $employmentType = 'part_time';
                }
            }

            if ($maxUnits > 35) {
                $warnings[] = "Line {$lineNum}: {$name} has unusually high max_units ({$maxUnits}).";
            }

            try {
                $existing = Teacher::where('employee_id', $employeeId)->first();

                if ($existing) {
                    $skipped[] = "Line {$lineNum}: {$name} ({$employeeId}) is already in the system — skipped.";
                    continue;
                }

                Teacher::create([
                    'employee_id'     => $employeeId,
                    'name'            => $name,
                    'email'           => $email,
                    'department'      => $department,
                    'expertise'       => $expertise,
                    'max_units'       => $maxUnits,
                    'availability'    => $availabilityArr,
                    'employment_type' => $employmentType,
                    'status'          => 'active',
                ]);
                $imported++;
            } catch (\Exception $e) {
                $errors[] = "Line {$lineNum}: Failed to save '{$name}' — " . $e->getMessage();
            }
        }

        AuditLog::record(
            'Teachers CSV Imported', 'upload',
            "Imported {$imported} teacher record(s), skipped " . count($skipped) . " existing from " . $file->getClientOriginalName(),
            empty($errors) ? 'success' : 'warning',
            ['imported' => $imported, 'skipped' => count($skipped), 'errors' => count($errors)]
        );

        return compact('imported', 'errors', 'warnings', 'skipped');
    }

    public function parseSubjects(UploadedFile $file): array
    {
        $rows     = $this->parseCsvFile($file);
        $imported = 0;
        $errors   = [];
        $warnings = [];
        $skipped  = [];

        foreach ($rows as $index => $row) {
            $lineNum = $index + 2;

            $code = $this->getValue($row, ['code', 'subject_code', 'course_code']);
            $name = $this->getValue($row, ['name', 'subject_name', 'course_name']);

            if (empty($code) || empty($name)) {
                $errors[] = "Line {$lineNum}: Missing subject code or name — row skipped.";
                continue;
            }

            $units        = (int) ($this->getValue($row, ['units', 'credit_units', 'credits']) ?: 3);
            $department   = $this->getValue($row, ['department', 'dept']);
            $description  = $this->getValue($row, ['description']);
            $expertiseRaw = $this->getValue($row, ['required_expertise', 'expertise', 'expertise_tags']);
            $prereqsRaw   = $this->getValue($row, ['prerequisites', 'prereqs']);

            $requiredExpertise = array_values(array_filter(array_map('trim', explode(',', $expertiseRaw ?: ''))));
            $prerequisites     = array_values(array_filter(array_map('trim', explode(',', $prereqsRaw ?: ''))));

            if ($units > 6) {
                $warnings[] = "Line {$lineNum}: {$name} has {$units} units which is unusually high.";
            }

            try {
                $existing = Subject::where('code', $code)->first();

                if ($existing) {
                    $skipped[] = "Line {$lineNum}: {$name} ({$code}) is already in the system — skipped.";
                    continue;
                }

                Subject::create([
                    'code'               => $code,
                    'name'               => $name,
                    'units'              => $units,
                    'department'         => $department,
                    'description'        => $description,
                    'required_expertise' => $requiredExpertise,
                    'prerequisites'      => $prerequisites,
                    'status'             => 'unassigned',
                ]);
                $imported++;
            } catch (\Exception $e) {
                $errors[] = "Line {$lineNum}: Failed to save '{$name}' — " . $e->getMessage();
            }
        }

        AuditLog::record(
            'Subjects CSV Imported', 'upload',
            "Imported {$imported} subject record(s), skipped " . count($skipped) . " existing from " . $file->getClientOriginalName(),
            empty($errors) ? 'success' : 'warning',
            ['imported' => $imported, 'skipped' => count($skipped), 'errors' => count($errors)]
        );

        return compact('imported', 'errors', 'warnings', 'skipped');
    }

    private function parseCsvFile(UploadedFile $file): array
    {
        $rows    = [];
        $headers = [];
        $path    = $file->getRealPath();

        if (($handle = fopen($path, 'r')) === false) {
            return [];
        }

        $lineNum = 0;
        while (($data = fgetcsv($handle, 10000, ',')) !== false) {
            // Skip completely empty lines
            if (empty(array_filter($data, fn($v) => trim($v) !== ''))) {
                continue;
            }

            if ($lineNum === 0) {
                // Header row — strip BOM + all invisible characters + lowercase
                $headers = array_map(function ($h) {
                    $h = preg_replace('/\xEF\xBB\xBF/', '', $h);       // UTF-8 BOM
                    $h = preg_replace('/[\x00-\x1F\x7F\xA0]/u', '', $h); // control chars
                    $h = trim($h, " \t\n\r\0\x0B\"'");
                    $h = strtolower(str_replace([' ', '-'], '_', $h));  // normalize
                    return $h;
                }, $data);
            } else {
                $headerCount = count($headers);
                $dataCount   = count($data);
                if ($headerCount === 0) continue;
                if ($dataCount < $headerCount) $data = array_pad($data, $headerCount, '');
                if ($dataCount > $headerCount) $data = array_slice($data, 0, $headerCount);
                $rows[] = array_combine($headers, $data);
            }
            $lineNum++;
        }

        fclose($handle);
        return $rows;
    }

    private function getValue(array $row, array $keys): ?string
    {
        foreach ($keys as $key) {
            // Normalize key to match how headers are stored (lowercase + underscores)
            $normalized = strtolower(str_replace([' ', '-'], '_', $key));
            if (isset($row[$normalized]) && trim($row[$normalized]) !== '') {
                return trim($row[$normalized]);
            }
        }
        return null;
    }
}