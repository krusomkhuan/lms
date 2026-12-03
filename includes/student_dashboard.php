<?php
// Read-only dashboard data. Call only after checking access to the course.
function student_dashboard(int $courseId, int $userId): array
{
    $items = progress_items($courseId);
    $results = progress_results($courseId, $userId)[$userId] ?? [];
    $sources = grade_sources($courseId);
    $lessons = array_column(db_all('SELECT * FROM lessons WHERE course_id = ? AND is_published = 1', [$courseId]), null, 'id');
    foreach ($items as $key => &$item) {
        $source = $sources[$key];
        $item['window'] = !lesson_schedule_open($lessons[$item['lesson_id']])
            ? (!empty($lessons[$item['lesson_id']]['available_from']) && date('Y-m-d H:i:s') < $lessons[$item['lesson_id']]['available_from'] ? 'upcoming' : 'closed')
            : ($item['kind'] === 'quiz' ? quiz_schedule_state(quiz_parse($source['quiz_data'])) : assignment_schedule_state($source));
        $item['due'] = $item['kind'] === 'quiz' ? (quiz_parse($source['quiz_data'])['closes_at'] ?: null) : ($source['submission_due_at'] ?? null);
        $item['href'] = url('lesson.php?id=' . $item['lesson_id'] . ($item['media_id'] ? '&media_id=' . $item['media_id'] : ''));
    }
    unset($item);
    if (boards_ready()) {
        $roles = array_column(db_all('SELECT m.board_id, m.role FROM board_members m JOIN boards b ON b.id = m.board_id WHERE b.course_id = ? AND m.user_id = ?', [$courseId, $userId]), 'role', 'board_id');
        $boardResults = array_column(db_all("SELECT b.id, s.score, s.status, EXISTS (SELECT 1 FROM board_posts p WHERE p.board_id = b.id AND p.user_id = ? AND p.deleted_at IS NULL AND p.status <> 'rejected') AS sent,
            EXISTS (SELECT 1 FROM board_posts p WHERE p.board_id = b.id AND p.user_id = ? AND p.deleted_at IS NULL AND p.status = 'rejected') AS rejected
            FROM boards b LEFT JOIN board_scores s ON s.board_id = b.id AND s.user_id = ? WHERE b.course_id = ?", [$userId, $userId, $userId, $courseId]), null, 'id');
        foreach (course_boards($courseId, false) as $board) {
            if (!$board['is_assignment'] || !board_can($roles[$board['id']] ?? $board['student_role'], 'post')) continue;
            if ($board['lesson_id'] && !isset($lessons[$board['lesson_id']])) continue;
            $key = 'board:' . $board['id'] . ':0';
            $items[$key] = ['kind' => 'assignment', 'title' => $board['title'], 'lesson_title' => 'กระดานกิจกรรม', 'max' => (float)$board['max_points'], 'quiz_kind' => '',
                'window' => board_window($board), 'due' => $board['due_at'], 'href' => url('board.php?id=' . (int)$board['id'])];
            $r = $boardResults[$board['id']];
            if ($r['sent'] || $r['status'] !== null || $r['rejected']) {
                $results[$key] = ['score' => $r['score'], 'max_score' => $board['max_points'],
                    'status' => $r['status'] === 'revision' || (!$r['sent'] && $r['rejected']) ? 'revision' : ($r['score'] !== null ? 'graded' : 'submitted')];
            }
        }
    }
    return student_dashboard_summary($items, $results) + ['results' => $results];
}

function student_dashboard_summary(array $items, array $results): array
{
    $summary = ['earned' => 0.0, 'max' => 0.0, 'missing_points' => 0.0, 'pending_points' => 0.0, 'quiz_missing_points' => 0.0, 'assignment_missing_points' => 0.0, 'quiz_missing' => 0, 'assignment_missing' => 0, 'revision' => 0, 'pending' => 0, 'done' => 0, 'total' => count($items), 'items' => []];
    foreach ($items as $key => $item) {
        $r = $results[$key] ?? null;
        $state = !$r ? 'missing' : ($item['kind'] === 'quiz' ? 'graded' : ($r['status'] === 'revision' ? 'revision' : ($r['status'] === 'graded' && $r['score'] !== null ? 'graded' : 'submitted')));
        $max = max(0, (float)($r['max_score'] ?? $item['max']));
        $score = $state === 'graded' ? (float)$r['score'] : null;
        $summary['max'] += $max;
        $summary['earned'] += $score ?? 0;
        if ($state === 'missing') {
            $field = $item['kind'] === 'quiz' ? 'quiz_missing' : 'assignment_missing';
            $summary[$field]++;
            $summary[$field . '_points'] += $max;
        }
        if ($state === 'revision') $summary['revision']++;
        if ($state === 'submitted') { $summary['pending']++; $summary['pending_points'] += $max; }
        if ($state === 'missing' || $state === 'revision') $summary['missing_points'] += $max;
        else $summary['done']++;
        $summary['items'][$key] = $item + ['state' => $state, 'score' => $score, 'full_score' => $max];
    }
    foreach (['earned', 'max', 'missing_points', 'pending_points', 'quiz_missing_points', 'assignment_missing_points'] as $field) $summary[$field] = round($summary[$field], 2);
    $summary['percent'] = $summary['total'] ? (int)round($summary['done'] * 100 / $summary['total']) : 0;
    return $summary;
}

function dashboard_number(float $value): string
{
    return rtrim(rtrim(number_format($value, 2, '.', ','), '0'), '.');
}
