<?php
// หลังบ้าน: เครื่องมือช่วยสอน — นาฬิกาจับเวลาดิจิทัล (นับถอยหลัง / จับเวลา) แสดงเต็มจอสำหรับฉายหน้าห้อง
require_once __DIR__ . '/../includes/bootstrap.php';
$me = require_role('admin', 'teacher');
$pageTitle = 'นาฬิกาจับเวลา';
require __DIR__ . '/_top.php';
?>
<link href="<?= url('assets/css/timer.css') ?>?v=<?= (int)@filemtime(ROOT_PATH . '/assets/css/timer.css') ?>" rel="stylesheet">

<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body p-3 p-lg-4">
        <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
            <div class="btn-group" role="group" aria-label="โหมด">
                <input type="radio" class="btn-check" name="tmode" id="mode-down" value="down" checked>
                <label class="btn btn-outline-primary" for="mode-down"><i class="bi bi-hourglass-split"></i> นับถอยหลัง</label>
                <input type="radio" class="btn-check" name="tmode" id="mode-up" value="up">
                <label class="btn btn-outline-primary" for="mode-up"><i class="bi bi-stopwatch"></i> จับเวลา</label>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-light" id="t-sound" title="เปิด/ปิดเสียง"><i class="bi bi-volume-up"></i></button>
                <button type="button" class="btn btn-dark" id="t-full"><i class="bi bi-arrows-fullscreen"></i> เต็มจอ</button>
            </div>
        </div>

        <div id="timer-stage" class="timer-stage">
            <div class="timer-label" id="t-label">พร้อมเริ่ม</div>
            <div class="timer-display" id="t-display" aria-live="off">05:00</div>
            <div class="timer-bar"><div id="t-bar"></div></div>
            <div class="timer-controls">
                <button type="button" class="btn btn-success btn-lg" id="t-start"><i class="bi bi-play-fill"></i> เริ่ม</button>
                <button type="button" class="btn btn-outline-light btn-lg" id="t-lap" hidden><i class="bi bi-flag"></i> บันทึกรอบ</button>
                <button type="button" class="btn btn-outline-light btn-lg" id="t-reset"><i class="bi bi-arrow-counterclockwise"></i> รีเซ็ต</button>
                <button type="button" class="btn btn-outline-light btn-lg timer-exit" id="t-exit"><i class="bi bi-fullscreen-exit"></i></button>
            </div>
            <ol class="timer-laps" id="t-laps"></ol>
        </div>

        <div id="t-setup" class="mt-3">
            <div class="d-flex flex-wrap gap-2 mb-3" id="t-presets">
                <?php foreach ([1, 3, 5, 10, 15, 20, 30, 45, 60] as $m): ?>
                    <button type="button" class="btn btn-outline-secondary" data-min="<?= $m ?>"><?= $m ?> นาที</button>
                <?php endforeach; ?>
            </div>
            <div class="row g-2 align-items-end">
                <div class="col-4 col-md-2"><label class="form-label small" for="t-h">ชั่วโมง</label><input type="number" id="t-h" class="form-control" min="0" max="23" value="0"></div>
                <div class="col-4 col-md-2"><label class="form-label small" for="t-m">นาที</label><input type="number" id="t-m" class="form-control" min="0" max="59" value="5"></div>
                <div class="col-4 col-md-2"><label class="form-label small" for="t-s">วินาที</label><input type="number" id="t-s" class="form-control" min="0" max="59" value="0"></div>
                <div class="col-12 col-md-6"><label class="form-label small" for="t-title">ชื่อกิจกรรม (แสดงเหนือนาฬิกา)</label><input type="text" id="t-title" class="form-control" maxlength="80" placeholder="เช่น ทำแบบฝึกหัดที่ 1"></div>
            </div>
            <div class="form-text mt-2">คีย์ลัด: <kbd>Space</kbd> เริ่ม/หยุด · <kbd>R</kbd> รีเซ็ต · <kbd>F</kbd> เต็มจอ · <kbd>L</kbd> บันทึกรอบ (โหมดจับเวลา)</div>
        </div>
    </div>
</div>

<script src="<?= url('assets/js/timer.js') ?>?v=<?= (int)@filemtime(ROOT_PATH . '/assets/js/timer.js') ?>"></script>
<?php require __DIR__ . '/_bottom.php'; ?>
