<?php
// หลังบ้าน: เครื่องมือช่วยสอน — สุ่มรายชื่อผู้เรียนตอบคำถาม (เลือกรายวิชา/กลุ่ม → สุ่ม แบบไม่ซ้ำได้)
require_once __DIR__ . '/../includes/bootstrap.php';
$me = require_role('admin', 'teacher');
$pageTitle = 'สุ่มรายชื่อตอบคำถาม';
$courses = $me['role'] === 'admin' ? db_all('SELECT id,code,title FROM courses ORDER BY code')
    : db_all('SELECT c.id,c.code,c.title FROM courses c JOIN course_teachers ct ON ct.course_id=c.id WHERE ct.teacher_id=? ORDER BY c.code', [(int)$me['id']]);
$courseId = get_int('course_id');
$groupId = get_int('group_id');
$groups = []; $roster = [];
if ($courseId) {
    if (!can_manage_course($courseId)) { http_response_code(403); exit('ไม่มีสิทธิ์ใช้รายวิชานี้'); }
    $groups = grade_groups($courseId);
    if ($groupId && !in_array($groupId, array_map('intval', array_column($groups, 'id')), true)) $groupId = 0;
    foreach (grade_roster($courseId, $groupId) as $r) {
        $roster[] = ['id' => (int)$r['id'], 'name' => $r['fullname'], 'code' => (string)$r['student_code']];
    }
}
require __DIR__ . '/_top.php';
?>
<link href="<?= url('assets/css/picker.css') ?>?v=<?= (int)@filemtime(ROOT_PATH . '/assets/css/picker.css') ?>" rel="stylesheet">

<form method="get" class="row g-2 align-items-end mb-3">
    <div class="col-md-6">
        <label class="form-label" for="pk-course">รายวิชา</label>
        <select id="pk-course" name="course_id" class="form-select" onchange="this.form.group_id.value=0;this.form.submit()">
            <option value="0">— เลือกรายวิชา —</option>
            <?php foreach ($courses as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= $courseId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['code'] . ' ' . $c['title']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label" for="pk-group">กลุ่มผู้เรียน</label>
        <select id="pk-group" name="group_id" class="form-select" onchange="this.form.submit()" <?= $courseId ? '' : 'disabled' ?>>
            <option value="0">ทุกกลุ่ม / ลงทะเบียนรายบุคคล</option>
            <?php foreach ($groups as $g): ?>
                <option value="<?= (int)$g['id'] ?>" <?= $groupId === (int)$g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
</form>

<?php if (!$courses): ?>
    <div class="alert alert-info">ยังไม่มีรายวิชาที่จัดการได้</div>
<?php elseif (!$courseId): ?>
    <div class="alert alert-info"><i class="bi bi-info-circle"></i> เลือกรายวิชาเพื่อโหลดรายชื่อผู้เรียน</div>
<?php elseif (!$roster): ?>
    <div class="alert alert-warning">รายวิชา/กลุ่มนี้ยังไม่มีผู้เรียน</div>
<?php else: ?>
<div class="row g-3">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-3 p-lg-4">
                <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" id="pk-norepeat" checked>
                        <label class="form-check-label" for="pk-norepeat">ไม่สุ่มซ้ำคนที่ถูกเลือกแล้ว</label>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-light" id="pk-sound" title="เปิด/ปิดเสียง"><i class="bi bi-volume-up"></i></button>
                        <button type="button" class="btn btn-dark" id="pk-full"><i class="bi bi-arrows-fullscreen"></i> เต็มจอ</button>
                    </div>
                </div>
                <div id="pk-stage" class="picker-stage">
                    <div class="picker-label" id="pk-label">กดปุ่ม “สุ่ม” เพื่อเลือกผู้ตอบคำถาม</div>
                    <div class="picker-name" id="pk-name">?</div>
                    <div class="picker-code" id="pk-code">&nbsp;</div>
                    <div class="picker-controls">
                        <button type="button" class="btn btn-warning btn-lg px-5" id="pk-spin"><i class="bi bi-shuffle"></i> สุ่ม</button>
                        <button type="button" class="btn btn-outline-light btn-lg picker-exit" id="pk-exit"><i class="bi bi-fullscreen-exit"></i></button>
                    </div>
                    <div class="picker-left" id="pk-left"></div>
                </div>
                <div class="form-text mt-2">คีย์ลัด: <kbd>Space</kbd> / <kbd>Enter</kbd> สุ่ม · <kbd>F</kbd> เต็มจอ · ระบบจำรายชื่อที่ถูกสุ่มแล้วไว้ในเบราว์เซอร์นี้</div>
            </div>
        </div>
        <div class="card border-0 shadow-sm rounded-4 mt-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="mb-0"><i class="bi bi-clock-history"></i> ถูกเลือกแล้ว <span class="badge bg-secondary" id="pk-hist-count">0</span></h6>
                    <button type="button" class="btn btn-sm btn-outline-danger" id="pk-clear"><i class="bi bi-arrow-counterclockwise"></i> เริ่มรอบใหม่</button>
                </div>
                <ol class="mb-0 small" id="pk-history"></ol>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-2">
                    <h6 class="mb-0"><i class="bi bi-people"></i> รายชื่อที่ร่วมสุ่ม <span class="badge bg-primary" id="pk-in-count"></span></h6>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-secondary" id="pk-all">เลือกทั้งหมด</button>
                        <button type="button" class="btn btn-outline-secondary" id="pk-none">ไม่เลือก</button>
                    </div>
                </div>
                <div class="form-text mb-2">เอาเครื่องหมายออกสำหรับคนที่ไม่มาเรียน</div>
                <div class="picker-roster" id="pk-roster"></div>
            </div>
        </div>
    </div>
</div>
<script>window.PICKER = <?= json_encode(['key' => 'lms-picker-' . $courseId . '-' . $groupId, 'roster' => $roster], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="<?= url('assets/js/picker.js') ?>?v=<?= (int)@filemtime(ROOT_PATH . '/assets/js/picker.js') ?>"></script>
<?php endif; ?>
<?php require __DIR__ . '/_bottom.php'; ?>
