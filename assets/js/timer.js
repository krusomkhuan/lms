// นาฬิกาจับเวลาดิจิทัล: นับถอยหลัง / จับเวลา (stopwatch) + เต็มจอ + เสียงเตือน
(function () {
    var $ = function (id) { return document.getElementById(id); };
    var stage = $('timer-stage'), display = $('t-display'), label = $('t-label'), bar = $('t-bar');
    var btnStart = $('t-start'), btnReset = $('t-reset'), btnLap = $('t-lap'), btnFull = $('t-full'), btnSound = $('t-sound'), laps = $('t-laps');
    var inH = $('t-h'), inM = $('t-m'), inS = $('t-s'), inTitle = $('t-title'), setup = $('t-setup');

    var mode = 'down', running = false, total = 300000, elapsed = 0, startAt = 0, raf = 0, soundOn = true, finished = false, lastBeep = -1;
    var audio = null;

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function fmt(ms, withMs) {
        var t = Math.floor(ms / 1000), h = Math.floor(t / 3600), m = Math.floor(t % 3600 / 60), s = t % 60;
        var out = (h ? h + ':' + pad(m) : pad(m)) + ':' + pad(s);
        if (withMs) out += '<span class="ms">.' + pad(Math.floor(ms % 1000 / 10)) + '</span>';
        return out;
    }
    function readInputs() {
        var h = Math.max(0, Math.min(23, parseInt(inH.value, 10) || 0));
        var m = Math.max(0, Math.min(59, parseInt(inM.value, 10) || 0));
        var s = Math.max(0, Math.min(59, parseInt(inS.value, 10) || 0));
        return ((h * 60 + m) * 60 + s) * 1000;
    }
    function now() { return running ? elapsed + (performance.now() - startAt) : elapsed; }

    function beep(freq, dur, times) {
        if (!soundOn) return;
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();
            for (var i = 0; i < (times || 1); i++) {
                var o = audio.createOscillator(), g = audio.createGain(), t0 = audio.currentTime + i * (dur + 0.12);
                o.type = 'square'; o.frequency.value = freq;
                g.gain.setValueAtTime(0.15, t0); g.gain.exponentialRampToValueAtTime(0.001, t0 + dur);
                o.connect(g); g.connect(audio.destination); o.start(t0); o.stop(t0 + dur);
            }
        } catch (e) { /* เบราว์เซอร์ไม่รองรับเสียง */ }
    }

    function render() {
        var e = now();
        stage.classList.remove('warn');
        if (mode === 'down') {
            var left = Math.max(0, total - e);
            display.innerHTML = fmt(left + (left > 0 ? 999 : 0), false);
            bar.style.width = (total ? left / total * 100 : 0) + '%';
            var secLeft = Math.ceil(left / 1000);
            if (left > 0 && secLeft <= 10) {
                stage.classList.add('warn');
                if (running && secLeft !== lastBeep) { lastBeep = secLeft; beep(880, 0.08); }
            }
            if (left <= 0 && running) finish();
        } else {
            display.innerHTML = fmt(e, true);
            bar.style.width = '100%';
        }
        if (running) raf = requestAnimationFrame(render);
    }

    function finish() {
        elapsed = total; running = false; finished = true;
        cancelAnimationFrame(raf);
        stage.classList.add('done'); stage.classList.remove('warn');
        label.textContent = 'หมดเวลา!';
        setStartBtn();
        beep(660, 0.35, 4);
    }

    function setStartBtn() {
        btnStart.className = 'btn btn-lg ' + (running ? 'btn-warning' : 'btn-success');
        btnStart.innerHTML = running ? '<i class="bi bi-pause-fill"></i> หยุดชั่วคราว'
            : (elapsed > 0 && !finished ? '<i class="bi bi-play-fill"></i> ทำต่อ' : '<i class="bi bi-play-fill"></i> เริ่ม');
        stage.classList.toggle('running', running);
        setup.querySelectorAll('input, button').forEach(function (el) { el.disabled = running || (elapsed > 0 && !finished); });
    }

    function toggle() {
        if (finished) reset();
        if (running) {
            elapsed = now(); running = false; cancelAnimationFrame(raf);
            label.textContent = 'หยุดชั่วคราว';
        } else {
            if (mode === 'down') {
                if (elapsed === 0) total = readInputs();
                if (total <= 0) { inM.focus(); return; }
            }
            if (audio && audio.state === 'suspended') audio.resume();
            startAt = performance.now(); running = true;
            label.textContent = inTitle.value.trim() || (mode === 'down' ? 'กำลังนับถอยหลัง' : 'กำลังจับเวลา');
            raf = requestAnimationFrame(render);
        }
        setStartBtn();
    }

    function reset() {
        running = false; finished = false; elapsed = 0; lastBeep = -1;
        cancelAnimationFrame(raf);
        stage.classList.remove('done', 'warn');
        total = readInputs();
        laps.innerHTML = '';
        label.textContent = inTitle.value.trim() || 'พร้อมเริ่ม';
        setStartBtn(); render();
    }

    function lap() {
        if (mode !== 'up' || !running) return;
        var li = document.createElement('li');
        li.innerHTML = 'รอบที่ ' + (laps.children.length + 1) + ' — ' + fmt(now(), true);
        laps.insertBefore(li, laps.firstChild);
    }

    function setMode(m) {
        mode = m;
        btnLap.hidden = m !== 'up';
        document.querySelectorAll('#t-setup .row').forEach(function (el) { el.style.display = m === 'down' ? '' : 'none'; });
        reset();
    }

    function toggleFull() {
        if (document.fullscreenElement) document.exitFullscreen();
        else if (stage.requestFullscreen) stage.requestFullscreen();
    }

    btnStart.addEventListener('click', toggle);
    btnReset.addEventListener('click', reset);
    btnLap.addEventListener('click', lap);
    btnFull.addEventListener('click', toggleFull);
    $('t-exit').addEventListener('click', toggleFull);
    btnSound.addEventListener('click', function () {
        soundOn = !soundOn;
        btnSound.innerHTML = '<i class="bi ' + (soundOn ? 'bi-volume-up' : 'bi-volume-mute') + '"></i>';
    });
    document.querySelectorAll('input[name="tmode"]').forEach(function (r) {
        r.addEventListener('change', function () { setMode(r.value); });
    });
    $('t-presets').addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-min]'); if (!b) return;
        var m = parseInt(b.getAttribute('data-min'), 10);
        if (mode !== 'down') { $('mode-down').checked = true; setMode('down'); } // ในโหมดจับเวลา กดเลือกเวลา = สลับไปนับถอยหลัง
        inH.value = Math.floor(m / 60); inM.value = m % 60; inS.value = 0;
        reset();
    });
    [inH, inM, inS, inTitle].forEach(function (el) { el.addEventListener('input', function () { if (!running && elapsed === 0) reset(); }); });

    document.addEventListener('keydown', function (ev) {
        if (/^(INPUT|TEXTAREA|SELECT)$/.test(ev.target.tagName)) return;
        if (ev.code === 'Space') { ev.preventDefault(); toggle(); }
        else if (ev.key === 'r' || ev.key === 'R') reset();
        else if (ev.key === 'f' || ev.key === 'F') toggleFull();
        else if (ev.key === 'l' || ev.key === 'L') lap();
    });

    var checked = document.querySelector('input[name="tmode"]:checked'); // เบราว์เซอร์อาจจำโหมดเดิมไว้หลังรีเฟรช
    setMode(checked ? checked.value : 'down');
})();
