<?php
// ความก้าวหน้าผู้เรียน: ใช้ร่วมกันระหว่างหน้า "ความก้าวหน้าของฉัน" (นักเรียน) และแดชบอร์ดคะแนน (ครู)
require_once __DIR__ . '/boards.php'; // งานค้างส่งรวมใบงานบนกระดานกิจกรรม

/** แบบทดสอบ/งานที่เผยแพร่ของรายวิชา เรียงตามลำดับบทเรียน [key => ['kind','title','lesson_title','lesson_id','media_id','max','quiz_kind']] */
function progress_items(int $courseId): array
{
    $lessons = [];
    foreach (db_all('SELECT id, title, sort_order FROM lessons WHERE course_id = ? AND is_published = 1 ORDER BY sort_order, id', [$courseId]) as $n => $l) $lessons[(int)$l['id']] = $l + ['n' => $n];
    $items = [];
    foreach (grade_sources($courseId) as $key => $s) {
        if (!isset($lessons[(int)$s['lesson_id']]) || !$s['is_published']) continue;
        $isQuiz = $s['media_type'] === 'quiz';
        $items[$key] = ['kind' => $s['media_type'], 'title' => $s['title'], 'lesson_title' => $lessons[(int)$s['lesson_id']]['title'], 'lesson_id' => (int)$s['lesson_id'],
            'media_id' => (int)$s['source_media_id'], 'max' => $isQuiz ? quiz_total((string)$s['quiz_data']) : (float)$s['assignment_points'],
            'quiz_kind' => $isQuiz ? quiz_parse((string)$s['quiz_data'])['kind'] : '', 'order' => $lessons[(int)$s['lesson_id']]['n'] * 1000 + (int)$s['source_media_id']];
    }
    uasort($items, fn($a, $b) => $a['order'] <=> $b['order']);
    return $items;
}

/**
 * ผลของผู้เรียนแต่ละรายการ [user_id => [key => ['attempts','best','latest','status','late']]] (best/latest เป็นร้อยละ)
 * $userId = 0 → ทุกคนในรายวิชา
 */
function progress_results(int $courseId, int $userId = 0): array
{
    $results = [];
    $filter = $userId ? ' AND x.user_id = ?' : '';
    $params = $userId ? [$courseId, $userId] : [$courseId];
    if (quiz_ready()) foreach (db_all("SELECT x.lesson_id, x.source_media_id, x.user_id, x.score, x.total FROM quiz_attempts x JOIN lessons l ON l.id = x.lesson_id WHERE l.course_id = ?$filter ORDER BY x.id", $params) as $a) {
        $r = &$results[$a['user_id']]['quiz:' . $a['lesson_id'] . ':' . $a['source_media_id']];
        $percent = $a['total'] ? round($a['score'] * 100 / $a['total'], 2) : 0.0;
        $best = $r === null || $percent > $r['best'];
        $r = ['score' => $best ? (float)$a['score'] : $r['score'], 'max_score' => $best ? (float)$a['total'] : $r['max_score'], 'attempts' => ($r['attempts'] ?? 0) + 1, 'best' => max($r['best'] ?? 0, $percent), 'latest' => $percent, 'first' => $r['first'] ?? $percent, 'status' => 'graded', 'late' => false];
        unset($r);
    }
    if (assignments_ready()) foreach (db_all("SELECT x.lesson_id, x.source_media_id, x.user_id, x.score, x.max_score, x.status, x.is_late FROM assignment_submissions x JOIN lessons l ON l.id = x.lesson_id WHERE l.course_id = ?$filter ORDER BY x.id", $params) as $s) {
        $r = &$results[$s['user_id']]['assignment:' . $s['lesson_id'] . ':' . $s['source_media_id']];
        $percent = $s['score'] !== null && (float)$s['max_score'] > 0 ? round($s['score'] * 100 / $s['max_score'], 2) : null;
        $r = ['score' => $s['score'] === null ? null : (float)$s['score'], 'max_score' => (float)$s['max_score'], 'attempts' => ($r['attempts'] ?? 0) + 1, 'best' => $percent === null ? ($r['best'] ?? null) : max($r['best'] ?? 0, $percent), 'latest' => $percent, 'first' => $r['first'] ?? $percent, 'status' => $s['status'], 'late' => (bool)$s['is_late']];
        unset($r);
    }
    return $results;
}

/** สรุปภาพรวมของผู้เรียนหนึ่งคน */
function progress_summary(array $items, array $results): array
{
    $quizzes = array_filter($items, fn($i) => $i['kind'] === 'quiz');
    $assignments = array_filter($items, fn($i) => $i['kind'] === 'assignment');
    $quizDone = array_intersect_key($results, $quizzes);
    $scored = array_filter(array_column(array_intersect_key($results, $items), 'best'), fn($v) => $v !== null);
    return [
        'quiz_total' => count($quizzes), 'quiz_done' => count($quizDone),
        'assignment_total' => count($assignments), 'assignment_done' => count(array_intersect_key($results, $assignments)),
        'assignment_pending' => count(array_filter(array_intersect_key($results, $assignments), fn($r) => $r['status'] !== 'graded')),
        'average' => $scored ? round(array_sum($scored) / count($scored), 1) : null,
    ];
}

/** ระดับสีตามร้อยละ */
function progress_color(?float $percent): string
{
    if ($percent === null) return 'secondary';
    return $percent >= 80 ? 'success' : ($percent >= 50 ? 'warning' : 'danger');
}

/** รายวิชาที่ผู้ใช้หลังบ้านจัดการได้ (admin ทุกวิชา, ครูเฉพาะวิชาที่สอน) พร้อมจำนวนข้อสอบในคลัง */
function staff_courses(array $me): array
{
    $bankCount = question_bank_ready() ? '(SELECT COUNT(*) FROM question_bank b WHERE b.course_id = c.id)' : '0';
    return $me['role'] === 'admin'
        ? db_all("SELECT c.id, c.code, c.title, c.status, $bankCount AS bank_count FROM courses c ORDER BY c.code")
        : db_all("SELECT c.id, c.code, c.title, c.status, $bankCount AS bank_count FROM courses c JOIN course_teachers ct ON ct.course_id = c.id AND ct.teacher_id = ? ORDER BY c.code", [(int)$me['id']]);
}

/**
 * งานค้างส่งของนักเรียน (ยังไม่ส่ง หรือครูให้แก้ไข) ที่ยังส่งได้ในรายวิชาที่เรียนอยู่
 * คืนรายการ ['course','title','lesson_id','media_id','due','late','revision'] เรียง เลยกำหนด → ใกล้กำหนด → ไม่มีกำหนด
 */
function student_pending_work(int $userId): array
{
    static $cache = [];
    if (isset($cache[$userId])) return $cache[$userId];
    if (!assignments_ready()) return $cache[$userId] = [];
    $items = [];
    $latest = [];
    foreach (db_all('SELECT lesson_id, source_media_id, status FROM assignment_submissions WHERE user_id = ? ORDER BY id', [$userId]) as $s) {
        $latest[$s['lesson_id'] . ':' . $s['source_media_id']] = $s['status'];
    }
    foreach (db_all("SELECT c.id, c.title FROM courses c WHERE c.status = 'published' AND c.id IN " . student_course_ids_sql(), [$userId, $userId]) as $course) {
        $lessons = [];
        foreach (db_all('SELECT * FROM lessons WHERE course_id = ? AND is_published = 1', [(int)$course['id']]) as $l) {
            if (lesson_schedule_open($l)) $lessons[(int)$l['id']] = $l;
        }
        foreach (grade_sources((int)$course['id']) as $source) {
            if ($source['media_type'] !== 'assignment' || !$source['is_published'] || !isset($lessons[(int)$source['lesson_id']])) continue;
            $status = $latest[$source['lesson_id'] . ':' . $source['source_media_id']] ?? null;
            if ($status !== null && $status !== 'revision') continue;
            $state = assignment_schedule_state($source);
            if ($state !== 'open' && $state !== 'late') continue;
            $items[] = ['course' => $course['title'], 'title' => $source['title'], 'lesson_id' => (int)$source['lesson_id'], 'media_id' => (int)$source['source_media_id'],
                'due' => $source['submission_due_at'] ?? null, 'late' => $state === 'late', 'revision' => $status === 'revision'];
        }
    }
    // ใบงานบนกระดานกิจกรรมที่ยังไม่ส่ง หรือครูให้แก้ไข
    foreach (board_pending_for($userId) as $p) {
        $items[] = ['course' => $p['board']['course_title'], 'title' => $p['board']['title'] . ' (กระดานกิจกรรม)', 'board_id' => (int)$p['board']['id'], 'lesson_id' => 0, 'media_id' => 0,
            'due' => $p['board']['due_at'], 'late' => $p['late'], 'revision' => $p['revision']];
    }
    usort($items, fn($a, $b) => [!$a['late'], $a['due'] === null, $a['due']] <=> [!$b['late'], $b['due'] === null, $b['due']]);
    return $cache[$userId] = $items;
}

/** ลิงก์และคำอธิบายกำหนดส่งของงานค้าง */
function pending_work_url(array $item): string
{
    if (!empty($item['board_id'])) return url('board.php?id=' . $item['board_id']);
    return url('lesson.php?id=' . $item['lesson_id'] . ($item['media_id'] ? '&media_id=' . $item['media_id'] : ''));
}

function pending_work_due(array $item): string
{
    if ($item['late']) return 'เลยกำหนด ' . thai_date($item['due'], true) . ' (ยังส่งได้ ติดสถานะส่งล่าช้า)';
    return $item['due'] ? 'กำหนดส่ง ' . thai_date($item['due'], true) : 'ไม่กำหนดวันส่ง';
}
