<?php
/**
 * AJAX Endpoint: Returns active courses assigned to a college with live eligibility & CAP seat info.
 */
require_once __DIR__ . '/../includes/auth_check.php';
$auth = require_student();
$student = $auth['student'];
$pdo = getDB();

$collegeId = (int)($_GET['college_id'] ?? 0);
if ($collegeId <= 0) {
    json_response(['success' => true, 'courses' => []]);
}

$acStmt = $pdo->prepare('SELECT * FROM student_academic_details WHERE student_id = ? LIMIT 1');
$acStmt->execute([$student['id']]);
$academic = $acStmt->fetch();

$stmt = $pdo->prepare("
    SELECT co.id, co.course_code, co.name, co.stream, co.min_percentage,
           co.eligible_boards, co.required_subjects,
           COALESCE(sm.cap_seats, 0) AS cap_seats,
           COALESCE(sm.available_cap_seats, 0) AS available_cap_seats
    FROM college_courses cc
    INNER JOIN courses co ON co.id = cc.course_id
    INNER JOIN colleges cl ON cl.id = cc.college_id
    LEFT JOIN seat_matrix sm ON sm.college_id = cc.college_id AND sm.course_id = cc.course_id
    WHERE cc.college_id = ? AND cc.status = 'active' AND co.status = 'active' AND cl.status = 'active'
    ORDER BY co.name ASC
");
$stmt->execute([$collegeId]);
$courses = $stmt->fetchAll();

$result = [];
foreach ($courses as $co) {
    $elig = $academic ? check_course_eligibility($student, $academic, $co) : ['eligible' => true, 'reason' => 'Enter marks to verify eligibility'];
    $result[] = [
        'id'                  => (int)$co['id'],
        'course_code'         => $co['course_code'],
        'name'                => $co['name'],
        'stream'              => $co['stream'],
        'cap_seats'           => (int)$co['cap_seats'],
        'available_cap_seats' => (int)$co['available_cap_seats'],
        'eligible'            => $elig['eligible'],
        'reason'              => $elig['reason'],
    ];
}

json_response(['success' => true, 'courses' => $result]);
