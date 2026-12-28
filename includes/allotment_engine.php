<?php
/**
 * Centralized Admission Portal (CAP) – MG University
 * Centralized Allotment Engine (Transactional, Pure Merit + Higher-Preference Upgrade)
 *
 * Rules implemented per confirmed specification:
 *  1. Only successfully submitted applications (is_submitted = 1, payment_status = 'paid',
 *     status IN ('submitted','under_verification','verified')) participate.
 *  2. Students are ranked strictly by merit:
 *       - index_mark DESC
 *       - core_percentage DESC (tie-breaker 1)
 *       - dob ASC (older candidate first, tie-breaker 2)
 *       - total_marks DESC (tie-breaker 3)
 *       - submitted_at ASC (earlier submission first, tie-breaker 4)
 *  3. Course eligibility criteria (minimum core percentage, eligible boards, required subjects) are enforced.
 *  4. Preferences are evaluated strictly in priority_order ASC.
 *  5. Only available 50% CAP seats (`available_cap_seats > 0`) are allotted.
 *  6. Duplicate simultaneous allotments are prevented by UNIQUE constraints on `allotments`
 *     AND transactional in-memory tracking.
 *  7. Multi-round upgrade: students already allotted in a previous round (status NOT IN ('confirmed','declined','cancelled'))
 *     stay eligible ONLY for strictly higher preferences (lower priority_order number).
 *     If upgraded, the previously held seat is released (+1 available, -1 allotted) and the new seat decremented.
 *  8. Confirmed students are locked and never reassigned.
 *  9. Executed inside a single PDO transaction with `SELECT ... FOR UPDATE` on seat_matrix.
 * 10. Complete audit history preserved in `allotment_history` for every round.
 */

require_once __DIR__ . '/functions.php';

/**
 * Fetches eligible submitted applications sorted in merit order.
 *
 * @return array<int, array>
 */
function fetch_merit_candidates(PDO $pdo, bool $forUpdate = false): array
{
    $lock = $forUpdate ? ' FOR UPDATE' : '';
    $sql = "
        SELECT
            a.id AS application_id,
            a.student_id,
            a.application_number,
            a.status AS application_status,
            a.submitted_at,
            s.full_name,
            s.dob,
            s.gender,
            s.category,
            s.plus_two_board,
            s.user_id,
            ad.board,
            ad.subject_1_name, ad.subject_2_name, ad.subject_3_name, ad.subject_4_name,
            ad.total_marks,
            ad.total_max_marks,
            ad.core_percentage,
            ad.grace_marks_claimed,
            ad.grace_marks_approved,
            ad.grace_verified,
            ad.index_mark
        FROM applications a
        INNER JOIN students s ON s.id = a.student_id
        INNER JOIN student_academic_details ad ON ad.student_id = s.id
        WHERE a.is_submitted = 1
          AND a.payment_status = 'paid'
          AND a.status IN ('submitted', 'under_verification', 'verified')
        ORDER BY
            ad.index_mark DESC,
            ad.core_percentage DESC,
            s.dob ASC,
            ad.total_marks DESC,
            a.submitted_at ASC{$lock}
    ";
    return $pdo->query($sql)->fetchAll();
}

/**
 * Recalculates index mark snapshots and merit ranks for all submitted applications.
 *
 * @return int Number of candidates ranked.
 */
function recalculate_merit_list(PDO $pdo): int
{
    $settings = get_settings(true);
    $maxGraceCap = (float)($settings['max_grace_marks'] ?? 15.0);

    $stmt = $pdo->query("
        SELECT ad.*, a.id AS application_id
        FROM student_academic_details ad
        INNER JOIN applications a ON a.student_id = ad.student_id
        WHERE a.is_submitted = 1
          AND a.payment_status = 'paid'
          AND a.status IN ('submitted', 'under_verification', 'verified')
    ");
    $rows = $stmt->fetchAll();

    $updAcad = $pdo->prepare('UPDATE student_academic_details SET total_marks = ?, total_max_marks = ?, core_percentage = ?, index_mark = ? WHERE id = ?');
    $updApp = $pdo->prepare('UPDATE applications SET index_mark_snapshot = ? WHERE id = ?');

    foreach ($rows as $row) {
        $calc = calculate_index_mark($row, $maxGraceCap, true);
        $updAcad->execute([
            $calc['total_marks'],
            $calc['total_max_marks'],
            $calc['core_percentage'],
            $calc['index_mark'],
            $row['id'],
        ]);
        $updApp->execute([$calc['index_mark'], $row['application_id']]);
    }

    // Rank candidates strictly by merit order with tie-breakers
    $candidates = fetch_merit_candidates($pdo);
    $updRank = $pdo->prepare('UPDATE applications SET merit_rank = ?, index_mark_snapshot = ? WHERE id = ?');
    $rank = 1;
    foreach ($candidates as $cand) {
        $updRank->execute([$rank, $cand['index_mark'], $cand['application_id']]);
        $rank++;
    }

    return count($candidates);
}

/**
 * Executes a centralized allotment round inside an atomic database transaction.
 *
 * @return array{
 *     success: bool,
 *     message: string,
 *     round?: int,
 *     stats?: array
 * }
 */
function run_allotment_round(PDO $pdo, int $roundNumber, int $adminUserId): array
{
    if ($roundNumber < 1) {
        return ['success' => false, 'message' => 'Allotment round number must be at least 1.'];
    }

    $settings = get_settings(true);
    if ($roundNumber > (int)($settings['max_rounds'] ?? 4)) {
        return ['success' => false, 'message' => 'Round number exceeds the configured maximum rounds.'];
    }

    try {
        $pdo->beginTransaction();

        // Check if this round was already executed
        $chkRound = $pdo->prepare('SELECT COUNT(*) FROM allotment_history WHERE round_number = ?');
        $chkRound->execute([$roundNumber]);
        if ((int)$chkRound->fetchColumn() > 0) {
            $pdo->rollBack();
            return ['success' => false, 'message' => "Allotment Round {$roundNumber} has already been processed."];
        }

        // Recalculate index marks & merit ranking before allotment
        $totalCandidates = recalculate_merit_list($pdo);
        if ($totalCandidates === 0) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'No eligible submitted & paid applications found for allotment.'];
        }

        // Lock active seat_matrix rows for update
        $seatRows = $pdo->query("
            SELECT sm.*, cl.name AS college_name, co.name AS course_name,
                   co.min_percentage, co.eligible_boards, co.required_subjects
            FROM seat_matrix sm
            INNER JOIN colleges cl ON cl.id = sm.college_id AND cl.status = 'active'
            INNER JOIN courses co ON co.id = sm.course_id AND co.status = 'active'
            INNER JOIN college_courses cc ON cc.college_id = sm.college_id AND cc.course_id = sm.course_id AND cc.status = 'active'
            FOR UPDATE
        ")->fetchAll();

        $seats = [];
        foreach ($seatRows as $sr) {
            $key = $sr['college_id'] . ':' . $sr['course_id'];
            $seats[$key] = $sr;
        }

        // Load existing active allotments (locked)
        $existingRows = $pdo->query('SELECT * FROM allotments FOR UPDATE')->fetchAll();
        $existingByStudent = [];
        foreach ($existingRows as $er) {
            $existingByStudent[(int)$er['student_id']] = $er;
        }

        // Load all merit-ordered candidates
        $candidates = fetch_merit_candidates($pdo);

        // Fetch all preferences in one query grouped by application_id
        $prefRows = $pdo->query("
            SELECT ap.*, co.min_percentage, co.eligible_boards, co.required_subjects,
                   co.status AS course_status, cl.status AS college_status
            FROM application_preferences ap
            INNER JOIN colleges cl ON cl.id = ap.college_id
            INNER JOIN courses co ON co.id = ap.course_id
            ORDER BY ap.application_id ASC, ap.priority_order ASC
        ")->fetchAll();

        $prefsByApp = [];
        foreach ($prefRows as $pr) {
            $prefsByApp[(int)$pr['application_id']][] = $pr;
        }

        // Prepared statements
        $insAllotment = $pdo->prepare(
            "INSERT INTO allotments
             (application_id, student_id, college_id, course_id, round_number, preference_order,
              index_mark, merit_position, memo_number, status, is_published, allotted_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'allotted', 0, NOW())"
        );
        $updAllotmentUpgrade = $pdo->prepare(
            "UPDATE allotments
             SET college_id = ?, course_id = ?, round_number = ?, preference_order = ?,
                 index_mark = ?, merit_position = ?, memo_number = ?, status = 'upgraded',
                 is_published = 0, allotted_at = NOW()
             WHERE id = ?"
        );
        $insHistory = $pdo->prepare(
            "INSERT INTO allotment_history
             (round_number, application_id, student_id, college_id, course_id,
              previous_college_id, previous_course_id, action_type, preference_order,
              index_mark, merit_position, memo_number, is_published, processed_by, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)"
        );
        $updSeat = $pdo->prepare(
            "UPDATE seat_matrix
             SET allotted_cap_seats = ?, available_cap_seats = ?
             WHERE id = ?"
        );
        $updAdmPendingCancel = $pdo->prepare(
            "DELETE FROM admissions WHERE allotment_id = ? AND status = 'pending'"
        );
        $updAdmUpsert = $pdo->prepare(
            "INSERT INTO admissions (allotment_id, application_id, student_id, college_id, course_id, status)
             VALUES (?, ?, ?, ?, ?, 'pending')
             ON DUPLICATE KEY UPDATE
               college_id = VALUES(college_id),
               course_id = VALUES(course_id),
               status = IF(status = 'confirmed', 'confirmed', 'pending'),
               remarks = IF(status = 'confirmed', remarks, NULL)"
        );

        $stats = [
            'candidates_evaluated' => count($candidates),
            'fresh_allotments'     => 0,
            'upgraded'             => 0,
            'retained'             => 0,
            'confirmed_skipped'    => 0,
            'not_allotted'         => 0,
            'ineligible_prefs'     => 0,
        ];

        $dirtySeatKeys = [];
        $meritPos = 0;

        foreach ($candidates as $cand) {
            $meritPos++;
            $studentId = (int)$cand['student_id'];
            $appId = (int)$cand['application_id'];
            $existing = $existingByStudent[$studentId] ?? null;

            // Lock out students whose admission is already confirmed, declined, or cancelled
            if ($existing !== null && in_array($existing['status'], ['confirmed', 'declined', 'cancelled'], true)) {
                $stats['confirmed_skipped']++;
                continue;
            }

            $currentPrefLimit = ($existing !== null) ? (int)$existing['preference_order'] : PHP_INT_MAX;
            $studentPrefs = $prefsByApp[$appId] ?? [];
            $allocatedPref = null;

            foreach ($studentPrefs as $pref) {
                $prefOrder = (int)$pref['priority_order'];
                // For already-allotted students, only consider strictly higher preferences
                if ($prefOrder >= $currentPrefLimit) {
                    break;
                }

                if ($pref['college_status'] !== 'active' || $pref['course_status'] !== 'active') {
                    continue;
                }

                $key = $pref['college_id'] . ':' . $pref['course_id'];
                if (!isset($seats[$key])) {
                    continue;
                }

                // Check course eligibility
                $elig = check_course_eligibility($cand, $cand, $seats[$key]);
                if (!$elig['eligible']) {
                    $stats['ineligible_prefs']++;
                    continue;
                }

                // Check CAP seat availability
                if ((int)$seats[$key]['available_cap_seats'] > 0) {
                    $allocatedPref = $pref;
                    break;
                }
            }

            if ($allocatedPref !== null) {
                $newKey = $allocatedPref['college_id'] . ':' . $allocatedPref['course_id'];
                $memoNo = generate_memo_number($roundNumber, $studentId);

                if ($existing === null) {
                    // Fresh allotment
                    $seats[$newKey]['allotted_cap_seats'] = (int)$seats[$newKey]['allotted_cap_seats'] + 1;
                    $seats[$newKey]['available_cap_seats'] = (int)$seats[$newKey]['available_cap_seats'] - 1;
                    $dirtySeatKeys[$newKey] = true;

                    $insAllotment->execute([
                        $appId,
                        $studentId,
                        (int)$allocatedPref['college_id'],
                        (int)$allocatedPref['course_id'],
                        $roundNumber,
                        (int)$allocatedPref['priority_order'],
                        $cand['index_mark'],
                        $meritPos,
                        $memoNo,
                    ]);
                    $allotmentId = (int)$pdo->lastInsertId();

                    $updAdmUpsert->execute([
                        $allotmentId,
                        $appId,
                        $studentId,
                        (int)$allocatedPref['college_id'],
                        (int)$allocatedPref['course_id'],
                    ]);

                    $insHistory->execute([
                        $roundNumber,
                        $appId,
                        $studentId,
                        (int)$allocatedPref['college_id'],
                        (int)$allocatedPref['course_id'],
                        null,
                        null,
                        'fresh_allotment',
                        (int)$allocatedPref['priority_order'],
                        $cand['index_mark'],
                        $meritPos,
                        $memoNo,
                        $adminUserId,
                        'Fresh merit allotment in Round ' . $roundNumber,
                    ]);
                    $stats['fresh_allotments']++;
                } else {
                    // Upgrade from lower preference to strictly higher preference
                    $oldKey = $existing['college_id'] . ':' . $existing['course_id'];
                    if (isset($seats[$oldKey])) {
                        $seats[$oldKey]['allotted_cap_seats'] = max(0, (int)$seats[$oldKey]['allotted_cap_seats'] - 1);
                        $seats[$oldKey]['available_cap_seats'] = min(
                            (int)$seats[$oldKey]['cap_seats'],
                            (int)$seats[$oldKey]['available_cap_seats'] + 1
                        );
                        $dirtySeatKeys[$oldKey] = true;
                    }

                    $seats[$newKey]['allotted_cap_seats'] = (int)$seats[$newKey]['allotted_cap_seats'] + 1;
                    $seats[$newKey]['available_cap_seats'] = (int)$seats[$newKey]['available_cap_seats'] - 1;
                    $dirtySeatKeys[$newKey] = true;

                    $updAllotmentUpgrade->execute([
                        (int)$allocatedPref['college_id'],
                        (int)$allocatedPref['course_id'],
                        $roundNumber,
                        (int)$allocatedPref['priority_order'],
                        $cand['index_mark'],
                        $meritPos,
                        $memoNo,
                        (int)$existing['id'],
                    ]);

                    // Reset pending admission record to point at newly upgraded college/course
                    $updAdmPendingCancel->execute([(int)$existing['id']]);
                    $updAdmUpsert->execute([
                        (int)$existing['id'],
                        $appId,
                        $studentId,
                        (int)$allocatedPref['college_id'],
                        (int)$allocatedPref['course_id'],
                    ]);

                    $insHistory->execute([
                        $roundNumber,
                        $appId,
                        $studentId,
                        (int)$allocatedPref['college_id'],
                        (int)$allocatedPref['course_id'],
                        (int)$existing['college_id'],
                        (int)$existing['course_id'],
                        'upgraded',
                        (int)$allocatedPref['priority_order'],
                        $cand['index_mark'],
                        $meritPos,
                        $memoNo,
                        $adminUserId,
                        sprintf(
                            'Upgraded from Preference #%d to #%d in Round %d',
                            $existing['preference_order'],
                            $allocatedPref['priority_order'],
                            $roundNumber
                        ),
                    ]);
                    $stats['upgraded']++;
                }
            } elseif ($existing !== null) {
                // Retained previous allotment
                $insHistory->execute([
                    $roundNumber,
                    $appId,
                    $studentId,
                    (int)$existing['college_id'],
                    (int)$existing['course_id'],
                    (int)$existing['college_id'],
                    (int)$existing['course_id'],
                    'retained',
                    (int)$existing['preference_order'],
                    $cand['index_mark'],
                    $meritPos,
                    $existing['memo_number'],
                    $adminUserId,
                    'Retained previous allotment from Round ' . $existing['round_number'],
                ]);
                $stats['retained']++;
            } else {
                $stats['not_allotted']++;
            }
        }

        // Persist modified seat counts
        foreach (array_keys($dirtySeatKeys) as $key) {
            $sr = $seats[$key];
            $updSeat->execute([
                (int)$sr['allotted_cap_seats'],
                (int)$sr['available_cap_seats'],
                (int)$sr['id'],
            ]);
        }

        // Update current round marker in admission_settings
        $updSetting = $pdo->prepare('UPDATE admission_settings SET current_round = GREATEST(current_round, ?) WHERE id = 1');
        $updSetting->execute([$roundNumber]);

        $pdo->commit();

        return [
            'success' => true,
            'round'   => $roundNumber,
            'stats'   => $stats,
            'message' => sprintf(
                'Allotment Round %d completed successfully. Fresh: %d, Upgraded: %d, Retained: %d, Not Allotted: %d.',
                $roundNumber,
                $stats['fresh_allotments'],
                $stats['upgraded'],
                $stats['retained'],
                $stats['not_allotted']
            ),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[CAP Allotment Engine Error] ' . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Allotment failed and was rolled back safely: ' . $e->getMessage(),
        ];
    }
}

/**
 * Publishes allotment results for a specific round and notifies all affected students & colleges.
 */
function publish_allotment_round(PDO $pdo, int $roundNumber, int $adminUserId): array
{
    try {
        $pdo->beginTransaction();

        $chk = $pdo->prepare('SELECT COUNT(*) FROM allotment_history WHERE round_number = ?');
        $chk->execute([$roundNumber]);
        if ((int)$chk->fetchColumn() === 0) {
            $pdo->rollBack();
            return ['success' => false, 'message' => "No allotment records found for Round {$roundNumber}."];
        }

        $pdo->prepare('UPDATE allotment_history SET is_published = 1 WHERE round_number = ?')->execute([$roundNumber]);
        $pdo->prepare('UPDATE allotments SET is_published = 1 WHERE round_number <= ?')->execute([$roundNumber]);
        $pdo->prepare('UPDATE admission_settings SET allotment_published_round = GREATEST(allotment_published_round, ?) WHERE id = 1')->execute([$roundNumber]);

        // Notify affected students individually
        $stuStmt = $pdo->prepare("
            SELECT DISTINCT s.user_id, s.full_name, cl.name AS college_name, co.name AS course_name, ah.action_type
            FROM allotment_history ah
            INNER JOIN students s ON s.id = ah.student_id
            INNER JOIN colleges cl ON cl.id = ah.college_id
            INNER JOIN courses co ON co.id = ah.course_id
            WHERE ah.round_number = ?
        ");
        $stuStmt->execute([$roundNumber]);
        $allottedStudents = $stuStmt->fetchAll();

        $insNotif = $pdo->prepare(
            "INSERT INTO notifications (user_id, target_role, title, message, category, is_public, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );

        foreach ($allottedStudents as $st) {
            $actionLabel = match ($st['action_type']) {
                'upgraded'        => 'upgraded to',
                'retained'        => 'retained at',
                default           => 'allotted',
            };
            $msg = sprintf(
                'Dear %s, Round %d allotment results have been published. You have been %s %s – %s. Please view and download your Allotment Memo.',
                $st['full_name'],
                $roundNumber,
                $actionLabel,
                $st['course_name'],
                $st['college_name']
            );
            $insNotif->execute([
                (int)$st['user_id'],
                'student',
                "Round {$roundNumber} Allotment Published",
                $msg,
                'success',
                0,
                $adminUserId,
            ]);
        }

        // Notify public & colleges
        $insNotif->execute([
            null,
            'all',
            "CAP Allotment Round {$roundNumber} Published",
            "Mahatma Gandhi University has published Centralized Allotment Round {$roundNumber} results. Candidates can log in to download their Allotment Memo and complete college admission before the deadline.",
            'announcement',
            1,
            $adminUserId,
        ]);

        $pdo->commit();
        return [
            'success' => true,
            'message' => "Allotment Round {$roundNumber} has been published and notifications have been dispatched.",
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[CAP Publish Allotment Error] ' . $e->getMessage());
        return ['success' => false, 'message' => 'Failed to publish allotment results.'];
    }
}
