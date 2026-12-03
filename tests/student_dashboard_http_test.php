<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config/config.php';
if (!defined('BASE_URL')) define('BASE_URL', 'http://localhost/lms');
require __DIR__ . '/../includes/functions.php';
foreach (['lesson_media', 'quiz', 'assignments', 'schedule', 'gradebook', 'progress', 'student_dashboard'] as $inc) require_once __DIR__ . '/../includes/' . $inc . '.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
$conn->set_charset('utf8mb4');
function ensure($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function request_page($client, $path, $data = null) {
    curl_setopt_array($client, [CURLOPT_URL => 'http://localhost/lms/' . $path, CURLOPT_POST => $data !== null, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 20]);
    if ($data !== null) curl_setopt($client, CURLOPT_POSTFIELDS, http_build_query($data));
    $body = curl_exec($client);
    ensure($body !== false, curl_error($client));
    ensure(!preg_match('/Fatal error|Warning:|Notice:|Deprecated:/', $body), 'PHP output error on ' . $path);
    return $body;
}
$users = []; $courses = []; $clients = [];
try {
    $password = bin2hex(random_bytes(20));
    foreach (['student', 'student', 'teacher'] as $role) {
        $username = 'dash_' . bin2hex(random_bytes(6));
        $users[] = db_exec('INSERT INTO users (username,password,fullname,role,consent_version,consent_at) VALUES (?,?,?,?,?,NOW())', [$username, password_hash($password, PASSWORD_DEFAULT), 'Dashboard fixture', $role, setting('privacy_version', '1')]);
        $client = curl_init(); curl_setopt($client, CURLOPT_COOKIEFILE, ''); $clients[] = $client;
        $html = request_page($client, 'login.php');
        preg_match('/name="csrf" value="([^"]*)"/', $html, $m);
        ensure(isset($m[1]), 'Login CSRF');
        request_page($client, 'login.php', ['csrf' => html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'), 'username' => $username, 'password' => $password]);
    }
    foreach (['DASH-A', 'DASH-B', 'DASH-PRIVATE'] as $code) $courses[] = db_exec("INSERT INTO courses (code,title,status,sequential_lessons) VALUES (?,?,'published',0)", [$code, $code . ' fixture']);
    foreach (array_slice($courses, 0, 2) as $id) db_exec('INSERT INTO enrollments (course_id,user_id) VALUES (?,?)', [$id, $users[0]]);
    $quiz = json_encode([['text' => 'Q', 'options' => ['A', 'B'], 'correct' => 0]]);
    $lesson = db_exec("INSERT INTO lessons (course_id,title,media_type,quiz_data,is_published,sort_order) VALUES (?,'Dashboard quiz','quiz',?,1,1)", [$courses[0], $quiz]);
    $extra = db_exec("INSERT INTO lesson_media (lesson_id,title,media_type,quiz_data,is_published,sort_order) VALUES (?,'Additional exam','quiz',?,1,1)", [$lesson, $quiz]);
    foreach ([[0, 0, 1], [0, 1, 1], [0, 0, 1], [$extra, 0, 1]] as [$mid, $score, $max]) {
        db_exec('INSERT INTO quiz_attempts (lesson_id,source_media_id,user_id,quiz_title,score,total,answers,quiz_snapshot,submission_token) VALUES (?,?,?,?,?,?,?, ?,?)', [$lesson, $mid, $users[0], 'Q', $score, $max, '[]', '[]', bin2hex(random_bytes(32))]);
    }
    foreach (['graded', 'submitted', 'revision', 'missing'] as $status) {
        $lid = db_exec("INSERT INTO lessons (course_id,title,media_type,assignment_points,is_published,sort_order) VALUES (?,?,'assignment',10,1,2)", [$courses[0], 'Work ' . $status]);
        if ($status !== 'missing') db_exec('INSERT INTO assignment_submissions (lesson_id,source_media_id,user_id,assignment_title,max_score,score,status,submission_token) VALUES (?,0,?,?,10,?,?,?)', [$lid, $users[0], 'Work', $status === 'graded' ? 7 : null, $status, bin2hex(random_bytes(32))]);
    }
    db_exec("INSERT INTO lessons (course_id,title,media_type,quiz_data,is_published,sort_order) VALUES (?,'Unattempted exam','quiz',?,1,3)", [$courses[0], $quiz]);
    db_exec("INSERT INTO lessons (course_id,title,media_type,quiz_data,is_published,sort_order) VALUES (?,'HIDDEN EXAM','quiz',?,0,4)", [$courses[0], $quiz]);
    db_exec("INSERT INTO lessons (course_id,title,media_type,assignment_points,is_published,sort_order) VALUES (?,'ONLY COURSE B','assignment',20,1,1)", [$courses[1]]);
    $d = student_dashboard($courses[0], $users[0]);
    ensure($d['earned'] === 8.0 && $d['max'] === 43.0, 'Highest quiz and graded raw scores');
    ensure($d['assignment_missing'] === 1 && $d['quiz_missing'] === 1 && $d['pending'] === 1 && $d['revision'] === 1, 'Status breakdown');
    ensure($d['items']['quiz:' . $lesson . ':' . $extra]['state'] === 'graded', 'Zero-score additional exam is completed');
    if (boards_ready()) {
        foreach (['graded', 'submitted', 'revision', 'viewer', 'archived'] as $status) {
            $bid = db_exec('INSERT INTO boards (course_id,title,is_assignment,max_points,status,student_role) VALUES (?,?,1,10,?,?)', [$courses[0], 'Board ' . $status, $status === 'archived' ? 'archived' : 'open', $status === 'viewer' ? 'viewer' : 'contributor']);
            if ($status === 'graded' || $status === 'revision') db_exec('INSERT INTO board_scores (board_id,user_id,score,status) VALUES (?,?,6,?)', [$bid, $users[0], $status]);
            if ($status === 'submitted') db_exec("INSERT INTO board_posts (board_id,user_id,title,status) VALUES (?,?,'Fixture','pending')", [$bid, $users[0]]);
        }
        $d = student_dashboard($courses[0], $users[0]);
        ensure($d['earned'] === 14.0 && $d['max'] === 73.0 && $d['pending'] === 2 && $d['revision'] === 2, 'Board scores and submissions included; viewer/archived excluded');
    }
    $page = request_page($clients[0], 'my-progress.php?course_id=' . $courses[0]);
    ensure(str_contains($page, 'Dashboard ความก้าวหน้าของฉัน') && str_contains($page, 'DASH-A fixture') && str_contains($page, 'DASH-B fixture'), 'Course summary cards');
    ensure(!str_contains($page, 'DASH-PRIVATE') && !str_contains($page, 'HIDDEN EXAM'), 'Unenrolled and unpublished excluded');
    $detail = explode('id="course-detail"', $page)[1] ?? '';
    ensure(str_contains($detail, 'Unattempted exam') && !str_contains($detail, 'ONLY COURSE B'), 'Selected course details isolated');
    if (in_array('--snapshot', $argv, true)) file_put_contents(__DIR__ . '/student_dashboard_preview.html', $page);
    $page = request_page($clients[0], 'my-progress.php?course_id=' . $courses[1]);
    $detail = explode('id="course-detail"', $page)[1] ?? '';
    ensure(str_contains($detail, 'ONLY COURSE B') && !str_contains($detail, 'Unattempted exam'), 'Course switching');
    ensure(!str_contains(request_page($clients[0], 'my-progress.php?course_id=' . $courses[2]), 'DASH-PRIVATE'), 'Tampered course id denied');
    ensure(str_contains(request_page($clients[1], 'my-progress.php'), 'ยังไม่มีรายวิชาที่กำลังเรียน'), 'Empty student');
    request_page($clients[2], 'my-progress.php');
    ensure(!str_contains(curl_getinfo($clients[2], CURLINFO_EFFECTIVE_URL), 'my-progress.php'), 'Teacher redirected');
    echo "Student dashboard HTTP tests passed: totals, attempts, statuses, course isolation, access and empty state\n";
} finally {
    foreach ($courses as $id) db_exec('DELETE FROM courses WHERE id = ?', [$id]);
    foreach ($users as $id) db_exec('DELETE FROM users WHERE id = ?', [$id]);
    foreach ($clients as $client) curl_close($client);
    echo "Dashboard test fixtures removed\n";
}
