<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../includes/student_dashboard.php';
function ensure($ok, $message) { if (!$ok) throw new RuntimeException($message); }
$items = [];
foreach (['quiz' => 10, 'assignment' => 20, 'pending' => 30, 'revision' => 40, 'zero' => 5, 'missing_quiz' => 6, 'missing_work' => 8] as $key => $max) {
    $items[$key] = ['kind' => in_array($key, ['quiz', 'zero', 'missing_quiz']) ? 'quiz' : 'assignment', 'max' => $max];
}
$results = ['quiz' => ['score' => 8, 'max_score' => 10], 'assignment' => ['score' => 15, 'max_score' => 20, 'status' => 'graded'],
    'pending' => ['score' => 25, 'max_score' => 30, 'status' => 'submitted'], 'revision' => ['score' => 35, 'max_score' => 40, 'status' => 'revision'],
    'zero' => ['score' => 0, 'max_score' => 5], 'other_course' => ['score' => 999, 'max_score' => 999, 'status' => 'graded']];
$d = student_dashboard_summary($items, $results);
ensure($d['earned'] === 23.0 && $d['max'] === 119.0, 'Raw totals exclude pending/revision/other-course scores');
ensure($d['pending'] === 1 && $d['pending_points'] === 30.0, 'Pending work kept separate');
ensure($d['quiz_missing'] === 1 && $d['assignment_missing'] === 1 && $d['revision'] === 1 && $d['missing_points'] === 54.0, 'Missing points and counts');
ensure($d['quiz_missing_points'] === 6.0 && $d['assignment_missing_points'] === 8.0, 'Separate missed exam and assignment points');
ensure($d['items']['zero']['state'] === 'graded' && $d['items']['zero']['score'] === 0.0, 'Zero score is completed');
ensure($d['done'] === 4 && $d['percent'] === 57, 'Completion includes submitted work but excludes revisions');
$empty = student_dashboard_summary([], $results);
ensure($empty['max'] === 0.0 && $empty['percent'] === 0, 'Empty course');
ensure(dashboard_number(1000.0) === '1,000' && dashboard_number(0.0) === '0' && dashboard_number(8.25) === '8.25', 'Score formatting');
echo "Student dashboard summary tests passed\n";
