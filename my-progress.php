<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/student_dashboard.php';
$me = require_login();
$uid = (int)$me['id'];
$preview = student_preview();
if ($me['role'] !== 'student' && !$preview) redirect('my-courses.php');
$courses = $preview
    ? db_all("SELECT c.id, c.code, c.title FROM courses c WHERE c.status = 'published'" . ($me['role'] === 'admin' ? '' : ' AND c.id IN (SELECT course_id FROM course_teachers WHERE teacher_id = ?)') . ' ORDER BY c.code', $me['role'] === 'admin' ? [] : [$uid])
    : db_all("SELECT c.id, c.code, c.title FROM courses c WHERE c.status = 'published' AND c.id IN " . student_course_ids_sql() . ' ORDER BY c.code', [$uid, $uid]);
$courseId = in_array(get_int('course_id'), array_map('intval', array_column($courses, 'id')), true) ? get_int('course_id') : (int)($courses[0]['id'] ?? 0);
$dashboards = [];
foreach ($courses as $c) {
    $dashboards[(int)$c['id']] = student_dashboard((int)$c['id'], $uid);
    if ((int)$c['id'] === $courseId) $course = $c;
}
$pageTitle = 'Dashboard ความก้าวหน้าของฉัน';
$states = ['missing' => ['ยังไม่ส่ง', 'danger'], 'revision' => ['ต้องแก้ไข', 'danger'], 'submitted' => ['รอตรวจ', 'warning'], 'graded' => ['ตรวจแล้ว', 'success']];
$windows = ['upcoming' => 'ยังไม่เปิด', 'closed' => 'ปิดรับแล้ว', 'late' => 'เลยกำหนด · ยังส่งได้', 'open' => 'เปิดอยู่'];
require __DIR__ . '/includes/header.php';
?>
<link href="<?= url('assets/css/student-dashboard.css') ?>?v=<?= (int)filemtime(__DIR__ . '/assets/css/student-dashboard.css') ?>" rel="stylesheet">
<main class="container py-4 student-dashboard">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div><div class="text-vt small fw-semibold mb-1">ภาพรวมการเรียนของคุณ</div><h1 class="h3 mb-1">Dashboard ความก้าวหน้าของฉัน</h1><p class="text-muted mb-0">ดูคะแนน งานค้าง และการสอบ แยกตามรายวิชาที่กำลังเรียน</p></div>
        <?php if (!$preview): ?><a class="btn btn-outline-primary" href="<?= url('my-grades.php') ?>">ผลการเรียนที่ครูประกาศ <i class="bi bi-arrow-up-right"></i></a><?php endif; ?>
    </div>
    <?php if (!$courses): ?>
        <div class="card border-0 shadow-sm text-center py-5"><div class="card-body"><i class="bi bi-journal-x fs-1 text-muted"></i><p class="mt-3">ยังไม่มีรายวิชาที่กำลังเรียน</p><a href="<?= url('courses.php') ?>" class="btn btn-vt">ดูรายวิชาทั้งหมด</a></div></div>
    <?php else: ?>
    <h2 class="h5 mb-3">รายวิชาของฉัน <span class="text-muted small">เลือกวิชาเพื่อดูรายละเอียด</span></h2>
    <div class="row g-3 mb-4" aria-label="สรุปแยกตามรายวิชา">
        <?php foreach ($courses as $c): $d = $dashboards[(int)$c['id']]; $selected = (int)$c['id'] === $courseId; ?>
        <div class="col-md-6 col-xl-4">
            <a class="dashboard-course card h-100 shadow-sm text-decoration-none text-body <?= $selected ? 'is-selected' : '' ?>" href="<?= url('my-progress.php?course_id=' . (int)$c['id']) ?>#course-detail" <?= $selected ? 'aria-current="true"' : '' ?>>
                <div class="card-body"><div class="d-flex justify-content-between gap-2 mb-2"><span class="badge bg-primary-subtle text-primary"><?= e($c['code']) ?></span><?php if ($selected): ?><span class="small text-primary"><i class="bi bi-check-circle-fill"></i> กำลังดู</span><?php endif; ?></div>
                    <h3 class="h6 mb-3"><?= e($c['title']) ?></h3>
                    <div class="small text-muted">คะแนนสะสม</div><div class="fs-4 fw-semibold mb-3"><?= dashboard_number($d['earned']) ?> <span class="small text-muted fw-normal">/ <?= dashboard_number($d['max']) ?></span></div>
                    <div class="d-flex flex-wrap gap-2 small mb-3"><span class="badge bg-danger-subtle text-danger">ยังไม่ส่ง <?= $d['assignment_missing'] ?></span><span class="badge bg-warning-subtle text-warning-emphasis">ยังไม่สอบ <?= $d['quiz_missing'] ?></span><span class="badge bg-light text-dark border">ต้องแก้ไข <?= $d['revision'] ?> · รอตรวจ <?= $d['pending'] ?></span></div>
                    <div class="d-flex justify-content-between small text-muted mb-1"><span>ส่งงาน / ทำข้อสอบแล้ว <?= $d['done'] ?>/<?= $d['total'] ?></span><span><?= $d['percent'] ?>%</span></div>
                    <div class="progress" style="height:6px" aria-hidden="true"><div class="progress-bar bg-success" style="width:<?= $d['percent'] ?>%"></div></div>
                </div>
            </a>
        </div>
        <?php endforeach; ?>
    </div>
    <?php
    $d = $dashboards[$courseId];
    $lessonProgress = course_progress($courseId, $uid);
    $grade = gradebook_ready() ? db_one('SELECT r.total, r.grade_label, g.created_at FROM grade_results r JOIN grade_runs g ON g.id = r.run_id WHERE r.user_id = ? AND g.course_id = ? ORDER BY r.run_id DESC LIMIT 1', [$uid, $courseId]) : null;
    $todo = array_filter($d['items'], fn($i) => in_array($i['state'], ['missing', 'revision'], true));
    uasort($todo, fn($a, $b) => [$a['due'] === null, $a['due']] <=> [$b['due'] === null, $b['due']]);
    ?>
    <section id="course-detail" class="dashboard-detail" aria-labelledby="course-title">
        <div class="dashboard-heading rounded-4 p-4 mb-4"><div class="small mb-2">รายละเอียดเฉพาะรายวิชา · <?= e($course['code']) ?></div><h2 class="h4 mb-2" id="course-title"><?= e($course['title']) ?></h2><div class="small">ความคืบหน้าบทเรียน <?= $lessonProgress ?>%</div><div class="progress mt-2" style="height:8px" role="progressbar" aria-label="ความคืบหน้าบทเรียน" aria-valuenow="<?= $lessonProgress ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-warning" style="width:<?= $lessonProgress ?>%"></div></div></div>
        <div class="row g-3 mb-3">
            <?php foreach ([
                ['bi-trophy', 'คะแนนสะสม', dashboard_number($d['earned']) . ' / ' . dashboard_number($d['max']), 'คะแนนจากรายการที่ตรวจแล้ว', 'primary'],
                ['bi-journal-x', 'งานที่ยังไม่ส่ง', $d['assignment_missing'] . ' งาน', 'คะแนนเต็ม ' . dashboard_number($d['assignment_missing_points']) . ' · ต้องแก้ไขอีก ' . $d['revision'] . ' งาน', 'danger'],
                ['bi-ui-checks', 'ยังไม่ได้สอบ', $d['quiz_missing'] . ' รายการ', 'คะแนนเต็มรวม ' . dashboard_number($d['quiz_missing_points']) . ' คะแนน', 'warning'],
                ['bi-hourglass-split', 'งานที่รอตรวจ', $d['pending'] . ' งาน', 'คะแนนเต็มรวม ' . dashboard_number($d['pending_points']) . ' คะแนน', 'info'],
            ] as [$icon, $label, $value, $hint, $color]): ?>
            <div class="col-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><i class="bi <?= $icon ?> text-<?= $color ?> fs-4"></i><div class="small text-muted mt-2"><?= $label ?></div><div class="fs-4 fw-semibold my-1"><?= e($value) ?></div><div class="small text-muted"><?= e($hint) ?></div></div></div></div>
            <?php endforeach; ?>
        </div>
        <div class="small text-muted mb-2">คะแนนเต็มของรายการที่ยังไม่ส่ง / ยังไม่สอบ / ต้องแก้ไข รวม <strong><?= dashboard_number($d['missing_points']) ?> คะแนน</strong> (ยังไม่ได้รับคะแนน)</div>
        <details class="small text-muted mb-4"><summary>วิธีคิดคะแนนสะสม</summary><p class="mt-2 mb-0">รวมคะแนนดิบของแบบทดสอบ (ครั้งที่ดีที่สุด) งานล่าสุดที่ตรวจแล้ว และใบงานบนกระดาน ไม่ถ่วงน้ำหนักเกรด ใช้คะแนนเต็มที่บันทึกไว้เมื่อทำรายการ หากยังไม่ทำใช้คะแนนเต็มปัจจุบัน ส่วนใบงานบนกระดานใช้คะแนนเต็มปัจจุบันของกระดาน</p></details>
        <?php if ($grade): ?><div class="alert alert-success d-flex flex-wrap justify-content-between gap-2"><span><i class="bi bi-award"></i> ผลการเรียนที่ครูประกาศของวิชานี้: <strong><?= e($grade['total']) ?> / 100 · เกรด <?= e($grade['grade_label']) ?></strong></span><small><?= e(thai_date($grade['created_at'], true)) ?></small></div><?php endif; ?>
        <?php if (boards_ready() && $me['role'] === 'student'): $lv = xp_level(xp_total($courseId, $uid)); ?>
        <div class="card border-0 shadow-sm mb-4"><div class="card-body d-flex flex-wrap align-items-center gap-3"><span class="badge bg-warning text-dark fs-6">Lv.<?= $lv['level'] ?></span><span class="flex-grow-1">⭐ <?= number_format($lv['stars']) ?> ดาว จากกระดานกิจกรรมของวิชานี้</span><a class="btn btn-sm btn-outline-primary" href="<?= url('my-activities.php?course_id=' . $courseId) ?>">กิจกรรมของฉัน <i class="bi bi-arrow-right"></i></a></div></div>
        <?php endif; ?>
        <?php $pairs = quiz_ready() ? prepost_pairs($courseId) : []; if ($pairs): ?>
        <details class="card border-0 shadow-sm mb-4"><summary class="card-body fw-semibold">ผลก่อนเรียน–หลังเรียนของวิชานี้</summary><div class="card-body pt-0">
            <?php foreach ($pairs as $pair): $pre = $d['results']['quiz:' . $pair['pre_key']]['first'] ?? null; $post = $d['results']['quiz:' . $pair['post_key']]['best'] ?? null; ?>
            <div class="border-top py-3"><div class="fw-semibold small mb-2"><?= e($pair['pre']['title']) ?> → <?= e($pair['post']['title']) ?></div><div class="d-flex flex-wrap gap-3 small"><span>ก่อนเรียน <?= $pre === null ? 'ยังไม่ทำ' : e($pre) . '%' ?></span><span>หลังเรียน <?= $post === null ? 'ยังไม่ทำ' : e($post) . '%' ?></span><?php if ($pre !== null && $post !== null): $change = round($post - $pre, 1); ?><span class="fw-semibold text-<?= $change >= 0 ? 'success' : 'danger' ?>">เปลี่ยนแปลง <?= ($change > 0 ? '+' : '') . $change ?> จุดเปอร์เซ็นต์</span><?php endif; ?></div></div>
            <?php endforeach; ?>
        </div></details>
        <?php endif; ?>
        <div class="row g-4">
            <div class="col-lg-5"><div class="card border-0 shadow-sm h-100"><div class="card-body">
                <h3 class="h5 mb-1">สิ่งที่ต้องทำต่อ <span class="badge bg-danger-subtle text-danger"><?= count($todo) ?></span></h3><p class="text-muted small">งานที่ยังไม่ส่ง ต้องแก้ไข และการสอบที่ยังไม่ได้ทำ</p>
                <?php if (!$todo): ?><div class="text-center py-4 text-success"><i class="bi bi-check-circle fs-1"></i><p class="mt-2 mb-0"><?= $d['total'] ? 'ส่งงานและทำแบบทดสอบครบแล้ว' : 'รายวิชานี้ยังไม่มีงานหรือแบบทดสอบ' ?></p></div><?php endif; ?>
                <div class="list-group list-group-flush">
                <?php foreach ($todo as $item): ?>
                    <a class="list-group-item list-group-item-action px-0 py-3" href="<?= e($item['href']) ?>"><div class="d-flex justify-content-between gap-2"><span class="fw-semibold"><?= e($item['title']) ?></span><span class="badge align-self-start bg-danger-subtle text-danger"><?= $item['state'] === 'revision' ? 'ต้องแก้ไข' : ($item['kind'] === 'quiz' ? 'ยังไม่สอบ' : 'ยังไม่ส่ง') ?></span></div><div class="text-muted small mt-1"><?= e($item['lesson_title']) ?> · <?= dashboard_number($item['full_score']) ?> คะแนน</div><div class="small mt-1 text-<?= in_array($item['window'], ['closed', 'late'], true) ? 'danger' : 'muted' ?>"><?= e($windows[$item['window']]) ?><?= $item['due'] ? ' · กำหนด ' . e(thai_date($item['due'], true)) : '' ?></div><div class="small text-primary mt-2">ดูรายละเอียด <i class="bi bi-arrow-right"></i></div></a>
                <?php endforeach; ?>
                </div>
            </div></div></div>
            <div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body">
                <h3 class="h5 mb-1">คะแนนทั้งหมดในวิชานี้</h3><p class="text-muted small">ตรวจสอบคะแนนและสถานะของแต่ละรายการ</p>
                <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="กรองรายการคะแนน">
                    <?php foreach (['all' => 'ทั้งหมด', 'missing' => 'ยังไม่ส่ง / ยังไม่สอบ', 'revision' => 'ต้องแก้ไข', 'submitted' => 'รอตรวจ', 'graded' => 'ตรวจแล้ว'] as $filter => $label): ?><button type="button" class="btn btn-sm <?= $filter === 'all' ? 'btn-primary' : 'btn-outline-primary' ?>" data-score-filter="<?= $filter ?>" aria-pressed="<?= $filter === 'all' ? 'true' : 'false' ?>"><?= $label ?></button><?php endforeach; ?>
                </div>
                <div class="list-group list-group-flush" id="score-list">
                <?php foreach ($d['items'] as $item): [$label, $color] = $states[$item['state']]; if ($item['state'] === 'missing' && $item['kind'] === 'quiz') $label = 'ยังไม่สอบ'; ?>
                    <a class="list-group-item list-group-item-action px-0 py-3" data-score-state="<?= $item['state'] ?>" href="<?= e($item['href']) ?>"><div class="d-flex justify-content-between gap-3"><div><div class="fw-semibold"><?= e($item['title']) ?></div><div class="small text-muted mt-1"><?= e($item['lesson_title']) ?> · <?= $item['kind'] === 'quiz' ? e(QUIZ_KINDS[$item['quiz_kind']] ?? 'แบบทดสอบ') : 'งานมอบหมาย' ?></div></div><div class="text-end flex-shrink-0"><div class="fw-semibold mb-1"><?= $item['score'] === null ? '—' : dashboard_number($item['score']) ?> <span class="text-muted small">/ <?= dashboard_number($item['full_score']) ?></span></div><span class="badge bg-<?= $color ?>-subtle text-<?= $color === 'warning' ? 'warning-emphasis' : $color ?>"><?= $label ?></span></div></div></a>
                <?php endforeach; ?>
                </div>
                <p class="text-muted text-center py-4 mb-0" id="score-empty" role="status" <?= $d['items'] ? 'hidden' : '' ?>>ไม่มีรายการในหมวดนี้</p>
            </div></div></div>
        </div>
    </section>
    <?php endif; ?>
</main>
<script>
document.querySelectorAll('[data-score-filter]').forEach(button => {
    button.addEventListener('click', () => {
        const filter = button.dataset.scoreFilter;
        let visible = 0;
        document.querySelectorAll('[data-score-state]').forEach(row => {
            row.hidden = filter !== 'all' && row.dataset.scoreState !== filter;
            if (!row.hidden) visible++;
        });
        document.querySelectorAll('[data-score-filter]').forEach(other => {
            const active = other === button;
            other.classList.toggle('btn-primary', active);
            other.classList.toggle('btn-outline-primary', !active);
            other.setAttribute('aria-pressed', String(active));
        });
        document.getElementById('score-empty').hidden = visible > 0;
    });
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
