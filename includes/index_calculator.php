<?php
/**
 * Centralized Admission Portal (CAP) – MG University
 * Index Mark Calculation & Eligibility Module
 *
 * IMPORTANT UNIVERSITY RULE (Configured per Portal Specification):
 *   Index Mark = Percentage of the 4 specified Plus Two core subjects
 *                out of their maximum marks + applicable grace marks.
 *
 *   Formula:
 *     core_obtained   = subject_1_mark + subject_2_mark + subject_3_mark + subject_4_mark
 *     core_max        = subject_1_max  + subject_2_max  + subject_3_max  + subject_4_max
 *     core_percentage = (core_obtained / core_max) * 100
 *     index_mark      = core_percentage + effective_grace_marks
 *
 *   Language 1 and Language 2 are strictly EXCLUDED from index mark calculation.
 *   Only Plus Two marks are used.
 */

if (!defined('CAP_INIT')) {
    require_once __DIR__ . '/../config/config.php';
}

/**
 * Returns the configurable grace mark categories available in MG University CAP.
 *
 * @return array<string, float> Map of category label => suggested default max points
 */
function get_grace_mark_categories(): array
{
    return [
        'None'                 => 0.0,
        'NCC'                  => 15.0,
        'NSS'                  => 15.0,
        'Scouts & Guides'      => 10.0,
        'Sports (State/Nat.)'  => 15.0,
        'Ex-Servicemen Ward'   => 10.0,
        'Arts/Kalolsavam'      => 10.0,
        'Other Approved Grace' => 15.0,
    ];
}

/**
 * Calculates total marks, core 4-subject percentage, and final index mark.
 *
 * @param array $marks Associative array of Plus Two marks and max values.
 * @param float $maxGraceCap Maximum allowed grace marks from admission_settings.
 * @param bool  $useApprovedGrace If true, uses grace_marks_approved (when verified by admin);
 *                                otherwise caps grace_marks_claimed for provisional display.
 *
 * @return array{
 *     core_obtained: float,
 *     core_max: float,
 *     language_obtained: float,
 *     language_max: float,
 *     total_marks: float,
 *     total_max_marks: float,
 *     core_percentage: float,
 *     effective_grace: float,
 *     index_mark: float,
 *     formula_breakdown: string
 * }
 */
function calculate_index_mark(array $marks, float $maxGraceCap = 15.0, bool $useApprovedGrace = true): array
{
    // Core 4 subjects ONLY (included in Index Mark)
    $s1 = max(0.0, (float)($marks['subject_1_mark'] ?? 0));
    $s2 = max(0.0, (float)($marks['subject_2_mark'] ?? 0));
    $s3 = max(0.0, (float)($marks['subject_3_mark'] ?? 0));
    $s4 = max(0.0, (float)($marks['subject_4_mark'] ?? 0));

    $m1 = max(1.0, (float)($marks['subject_1_max'] ?? 100));
    $m2 = max(1.0, (float)($marks['subject_2_max'] ?? 100));
    $m3 = max(1.0, (float)($marks['subject_3_max'] ?? 100));
    $m4 = max(1.0, (float)($marks['subject_4_max'] ?? 100));

    // Languages (stored for total marks & records ONLY; strictly excluded from index mark)
    $l1 = max(0.0, (float)($marks['language_1_mark'] ?? 0));
    $l2 = max(0.0, (float)($marks['language_2_mark'] ?? 0));
    $lm1 = max(1.0, (float)($marks['language_1_max'] ?? 100));
    $lm2 = max(1.0, (float)($marks['language_2_max'] ?? 100));

    $coreObtained = $s1 + $s2 + $s3 + $s4;
    $coreMax = $m1 + $m2 + $m3 + $m4;

    $langObtained = $l1 + $l2;
    $langMax = $lm1 + $lm2;

    $totalObtained = $coreObtained + $langObtained;
    $totalMax = $coreMax + $langMax;

    // Percentage of the 4 core subjects out of their maximum marks
    $corePercentage = $coreMax > 0 ? round(($coreObtained / $coreMax) * 100, 3) : 0.0;

    // Grace marks handling
    $graceVerified = !empty($marks['grace_verified']);
    if ($useApprovedGrace && $graceVerified) {
        $rawGrace = max(0.0, (float)($marks['grace_marks_approved'] ?? 0));
    } elseif ($useApprovedGrace && !$graceVerified) {
        // Use claimed grace capped provisionally until admin explicitly verifies/adjusts
        $rawGrace = max(0.0, (float)($marks['grace_marks_claimed'] ?? 0));
    } else {
        $rawGrace = max(0.0, (float)($marks['grace_marks_claimed'] ?? 0));
    }

    $effectiveGrace = min($rawGrace, max(0.0, $maxGraceCap));
    $indexMark = round($corePercentage + $effectiveGrace, 3);

    $breakdown = sprintf(
        '((%.2f / %.2f) × 100) + %.2f grace = %.3f',
        $coreObtained,
        $coreMax,
        $effectiveGrace,
        $indexMark
    );

    return [
        'core_obtained'     => round($coreObtained, 2),
        'core_max'          => round($coreMax, 2),
        'language_obtained' => round($langObtained, 2),
        'language_max'      => round($langMax, 2),
        'total_marks'       => round($totalObtained, 2),
        'total_max_marks'   => round($totalMax, 2),
        'core_percentage'   => $corePercentage,
        'effective_grace'   => round($effectiveGrace, 2),
        'index_mark'        => $indexMark,
        'formula_breakdown' => $breakdown,
    ];
}

/**
 * Checks whether a student satisfies a course's eligibility requirements.
 *
 * @param array $studentRow  Row from students table.
 * @param array $academicRow Row from student_academic_details table.
 * @param array $courseRow   Row from courses table.
 *
 * @return array{eligible: bool, reason: string}
 */
function check_course_eligibility(array $studentRow, array $academicRow, array $courseRow): array
{
    // 1. Minimum percentage check (based on core 4-subject percentage)
    $minPct = (float)($courseRow['min_percentage'] ?? 0);
    $corePct = (float)($academicRow['core_percentage'] ?? 0);
    if ($minPct > 0 && $corePct < $minPct) {
        return [
            'eligible' => false,
            'reason'   => sprintf(
                'Core 4-subject percentage (%.2f%%) is below required minimum (%.2f%%).',
                $corePct,
                $minPct
            ),
        ];
    }

    // 2. Eligible board check
    $eligibleBoardsRaw = trim((string)($courseRow['eligible_boards'] ?? ''));
    if ($eligibleBoardsRaw !== '' && strtoupper($eligibleBoardsRaw) !== 'ALL') {
        $eligibleBoards = array_map(
            static fn($b) => strtolower(trim($b)),
            explode(',', $eligibleBoardsRaw)
        );
        $studentBoard = strtolower(trim((string)($academicRow['board'] ?? $studentRow['plus_two_board'] ?? '')));
        if ($studentBoard !== '' && !in_array($studentBoard, $eligibleBoards, true)) {
            return [
                'eligible' => false,
                'reason'   => sprintf(
                    'Board "%s" is not in the eligible list (%s).',
                    $academicRow['board'] ?? $studentRow['plus_two_board'],
                    $eligibleBoardsRaw
                ),
            ];
        }
    }

    // 3. Required subject check (comma-separated subject keywords matched against student's 4 core subjects)
    $reqSubjectsRaw = trim((string)($courseRow['required_subjects'] ?? ''));
    if ($reqSubjectsRaw !== '') {
        $studentSubjects = [
            strtolower(trim((string)($academicRow['subject_1_name'] ?? ''))),
            strtolower(trim((string)($academicRow['subject_2_name'] ?? ''))),
            strtolower(trim((string)($academicRow['subject_3_name'] ?? ''))),
            strtolower(trim((string)($academicRow['subject_4_name'] ?? ''))),
        ];
        // Support OR within "/" e.g. "Mathematics/Computer Science" and AND with ","
        $groups = array_filter(array_map('trim', explode(',', $reqSubjectsRaw)));
        foreach ($groups as $group) {
            $alternatives = array_filter(array_map(static fn($s) => strtolower(trim($s)), explode('/', $group)));
            $matched = false;
            foreach ($alternatives as $alt) {
                foreach ($studentSubjects as $ss) {
                    if ($ss !== '' && (str_contains($ss, $alt) || str_contains($alt, $ss))) {
                        $matched = true;
                        break 2;
                    }
                }
            }
            if (!$matched) {
                return [
                    'eligible' => false,
                    'reason'   => sprintf('Required Plus Two subject "%s" not found among the 4 core subjects.', $group),
                ];
            }
        }
    }

    return ['eligible' => true, 'reason' => 'Eligible'];
}
