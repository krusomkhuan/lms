// สุ่มรายชื่อผู้เรียนตอบคำถาม: แอนิเมชันหมุนชื่อ, ไม่สุ่มซ้ำ, ตัดคนไม่มาเรียน, จำผลไว้ใน localStorage
(function () {
    var cfg = window.PICKER, roster = cfg.roster;
    var $ = function (id) { return document.getElementById(id); };
    var stage = $('pk-stage'), nameEl = $('pk-name'), codeEl = $('pk-code'), label = $('pk-label'), left = $('pk-left');
    var btnSpin = $('pk-spin'), noRepeat = $('pk-norepeat'), rosterEl = $('pk-roster'), histEl = $('pk-history');
    var byId = {}; roster.forEach(function (s) { byId[s.id] = s; });

    // สถานะที่จำไว้: excluded = ไม่ร่วมสุ่ม, history = ลำดับคนที่ถูกเลือก
    var state = { excluded: [], history: [], norepeat: true };
    try { var saved = JSON.parse(localStorage.getItem(cfg.key) || 'null'); if (saved) state = Object.assign(state, saved); } catch (e) {}
    state.excluded = state.excluded.filter(function (id) { return byId[id]; });
    state.history = state.history.filter(function (id) { return byId[id]; });
    noRepeat.checked = state.norepeat !== false;
    function save() { try { localStorage.setItem(cfg.key, JSON.stringify(state)); } catch (e) {} }

    var spinning = false, soundOn = true, audio = null;
    function tick(freq, dur) {
        if (!soundOn) return;
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();
            var o = audio.createOscillator(), g = audio.createGain(), t0 = audio.currentTime;
            o.type = 'triangle'; o.frequency.value = freq;
            g.gain.setValueAtTime(0.12, t0); g.gain.exponentialRampToValueAtTime(0.001, t0 + dur);
            o.connect(g); g.connect(audio.destination); o.start(t0); o.stop(t0 + dur);
        } catch (e) {}
    }

    function pool() {
        return roster.filter(function (s) {
            return state.excluded.indexOf(s.id) < 0 && !(noRepeat.checked && state.history.indexOf(s.id) >= 0);
        });
    }
    function esc(t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; }

    function renderRoster() {
        rosterEl.innerHTML = roster.map(function (s) {
            var inPool = state.excluded.indexOf(s.id) < 0, picked = state.history.indexOf(s.id) >= 0;
            return '<label class="' + (picked ? 'picked' : '') + '"><input type="checkbox" class="form-check-input mt-0" data-id="' + s.id + '"' + (inPool ? ' checked' : '') + '>'
                + '<span>' + esc(s.name) + '</span><small>' + esc(s.code) + '</small></label>';
        }).join('');
        $('pk-in-count').textContent = (roster.length - state.excluded.length) + '/' + roster.length;
        histEl.innerHTML = state.history.map(function (id) { return '<li>' + esc(byId[id].name) + (byId[id].code ? ' <span class="text-muted">(' + esc(byId[id].code) + ')</span>' : '') + '</li>'; }).join('');
        $('pk-hist-count').textContent = state.history.length;
        var n = pool().length;
        left.textContent = 'เหลือผู้ที่ยังสุ่มได้ ' + n + ' คน';
        btnSpin.disabled = spinning || n === 0;
        if (!spinning && n === 0) label.textContent = noRepeat.checked && state.history.length ? 'สุ่มครบทุกคนแล้ว — กด “เริ่มรอบใหม่”' : 'ไม่มีรายชื่อที่ร่วมสุ่ม';
    }

    function spin() {
        var p = pool();
        if (spinning || !p.length) return;
        if (audio && audio.state === 'suspended') audio.resume();
        spinning = true; btnSpin.disabled = true;
        var winner = p[Math.floor(Math.random() * p.length)];
        var show = p.length > 1 ? p : roster; // มีคนเดียวก็ยังหมุนให้ดูตื่นเต้น
        nameEl.className = 'picker-name spinning'; codeEl.innerHTML = '&nbsp;';
        label.textContent = 'กำลังสุ่ม...';
        var delay = 40, steps = 0, total = 22 + Math.floor(Math.random() * 5); // หมุนราว 3 วินาที
        (function step() {
            steps++;
            if (steps < total) {
                nameEl.textContent = show[Math.floor(Math.random() * show.length)].name;
                tick(500 + Math.random() * 300, 0.04);
                delay *= 1.08;
                setTimeout(step, delay);
                return;
            }
            nameEl.textContent = winner.name;
            codeEl.textContent = winner.code ? 'รหัส ' + winner.code : ' ';
            nameEl.className = 'picker-name winner';
            label.textContent = 'ผู้ตอบคำถามคือ';
            tick(784, 0.15); setTimeout(function () { tick(1047, 0.3); }, 150);
            state.history.push(winner.id); save();
            spinning = false; renderRoster();
        })();
    }

    rosterEl.addEventListener('change', function (ev) {
        var id = parseInt(ev.target.getAttribute('data-id'), 10); if (!id) return;
        state.excluded = state.excluded.filter(function (x) { return x !== id; });
        if (!ev.target.checked) state.excluded.push(id);
        save(); renderRoster();
    });
    $('pk-all').addEventListener('click', function () { state.excluded = []; save(); renderRoster(); });
    $('pk-none').addEventListener('click', function () { state.excluded = roster.map(function (s) { return s.id; }); save(); renderRoster(); });
    $('pk-clear').addEventListener('click', function () {
        if (state.history.length && !confirm('ล้างรายชื่อที่ถูกเลือกแล้ว และเริ่มสุ่มรอบใหม่?')) return;
        state.history = []; save();
        nameEl.className = 'picker-name'; nameEl.textContent = '?'; codeEl.innerHTML = '&nbsp;';
        label.textContent = 'กดปุ่ม “สุ่ม” เพื่อเลือกผู้ตอบคำถาม';
        renderRoster();
    });
    noRepeat.addEventListener('change', function () { state.norepeat = noRepeat.checked; save(); renderRoster(); });
    btnSpin.addEventListener('click', spin);
    $('pk-sound').addEventListener('click', function () {
        soundOn = !soundOn;
        this.innerHTML = '<i class="bi ' + (soundOn ? 'bi-volume-up' : 'bi-volume-mute') + '"></i>';
    });
    function toggleFull() {
        if (document.fullscreenElement) document.exitFullscreen();
        else if (stage.requestFullscreen) stage.requestFullscreen();
    }
    $('pk-full').addEventListener('click', toggleFull);
    $('pk-exit').addEventListener('click', toggleFull);
    document.addEventListener('keydown', function (ev) {
        if (/^(INPUT|TEXTAREA|SELECT|BUTTON)$/.test(ev.target.tagName)) return;
        if (ev.code === 'Space' || ev.key === 'Enter') { ev.preventDefault(); spin(); }
        else if (ev.key === 'f' || ev.key === 'F') toggleFull();
    });

    renderRoster();
})();
