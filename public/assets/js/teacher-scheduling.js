/*
 * Teacher scheduling grids for the admin side: the "Lecture Scheduling" page and
 * the side panel of the group add/edit form. Renders the JSON of
 * SchedulingController@getData (built by App\Services\TeacherSchedulePlanner).
 *
 *   TeacherScheduling.load(url, params)                 -> Promise<data>
 *   TeacherScheduling.renderWeek(el, data, { onPick })  one card per teacher, days x half hours
 *   TeacherScheduling.renderDay(el, data, day, { onPick }) teachers x half hours for one day
 *
 * onPick({ teacher, day, dayLabel, start, end, label }) fires when the admin
 * clicks a free 2-hour block.
 */
(function () {
    'use strict';

    const STATE_LABEL = { available: 'متاح', busy: 'مشغول (حدده المعلم)', lecture: 'محاضرة قائمة', unset: 'غير محدد' };

    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const toMin = (t) => { const [h, m] = String(t).split(':').map(Number); return h * 60 + (m || 0); };

    function hoursLabel(minutes) {
        const h = minutes / 60;
        return (Number.isInteger(h) ? h : h.toFixed(1)) + ' ساعة';
    }

    function cellSpan(data, start, end) {
        const dayStart = toMin(data.day_start);
        const n = data.cells.length;
        const from = Math.max(0, Math.min(n, Math.floor((toMin(start) - dayStart) / 30)));
        const to = Math.max(0, Math.min(n, Math.ceil((toMin(end) - dayStart) / 30)));
        return [from, to];
    }

    function timeHeader(data) {
        let html = '<div class="ts-row ts-row--head"><div class="ts-label"></div><div class="ts-track">';
        data.cells.forEach((t, i) => {
            if (t.endsWith(':00')) {
                const span = i + 1 < data.cells.length ? 2 : 1;
                html += `<div class="ts-hour" style="grid-column:${i + 1} / span ${span}">${esc(data.cell_labels[i])}</div>`;
            }
        });
        return html + '</div><div class="ts-side"></div></div>';
    }

    /** One timeline row: background cells, running lectures, suggested 2h blocks. */
    function track(data, dayPlan, ctx) {
        const slotStarts = new Set(dayPlan.slots.map((s) => s.cell));
        let html = '<div class="ts-track">';

        dayPlan.cells.forEach((c, i) => {
            const isStart = slotStarts.has(i);
            const title = `${dayPlan.label} ${data.cell_labels[i]} — ${STATE_LABEL[c.state]}${c.group ? ': ' + c.group : ''}${isStart ? ' — اضغط لاختيار محاضرة تبدأ هنا' : ''}`;
            html += `<div class="ts-cell ts-${c.state}${isStart ? ' ts-can-start' : ''}" style="grid-column:${i + 1}" data-i="${i}" ${isStart ? `data-start="${esc(c.time)}"` : ''} title="${esc(title)}"></div>`;
        });

        dayPlan.lectures.forEach((l) => {
            const [from, to] = cellSpan(data, l.start, l.end);
            if (to <= from) return;
            html += `<div class="ts-lecture${l.clash ? ' is-clash' : ''}" style="grid-column:${from + 1} / ${to + 1}" title="${esc(`${l.name}${l.subject ? ' — ' + l.subject : ''} (${l.label})${l.not_started ? ' — لم تبدأ بعد' : ''}${l.clash ? ' — خارج أوقات المعلم المتاحة!' : ''}`)}">`
                + `<span>${esc(l.name)}</span></div>`;
        });

        dayPlan.suggested.forEach((s) => {
            html += `<button type="button" class="ts-suggest" style="grid-column:${s.cell + 1} / span ${data.lecture_cells}" data-start="${esc(s.start)}" title="${esc(`محاضرة مقترحة: ${dayPlan.label} ${s.label}`)}">`
                + `<i class="bi bi-plus-circle-fill"></i><span dir="ltr">${esc(s.start)}–${esc(s.end)}</span></button>`;
        });

        return html + '</div>';
    }

    function slotChips(dayPlan) {
        if (!dayPlan.suggested.length) return '<span class="ts-none">لا يوجد</span>';
        return dayPlan.suggested.map((s) => `<button type="button" class="ts-chip" data-start="${esc(s.start)}">${esc(s.label)}</button>`).join('');
    }

    function teacherBadges(t) {
        const parts = [];
        if (!t.has_availability) parts.push('<span class="badge badge-light-warning">لم يحدد أوقاته بعد</span>');
        t.branches.forEach((b) => parts.push(`<span class="badge badge-light-info">${esc(b)}</span>`));
        return parts.join(' ');
    }

    function emptyState(text) {
        return `<div class="ts-empty"><i class="bi bi-calendar-x fs-2x text-gray-400 mb-3"></i><div>${esc(text)}</div></div>`;
    }

    function legend() {
        return `<div class="ts-legend">
            <span><i class="ts-sw ts-available"></i> متاح</span>
            <span><i class="ts-sw ts-sw-suggest"></i> محاضرة مقترحة (ساعتان) — اضغط لاختيارها</span>
            <span><i class="ts-sw ts-lecture-sw"></i> محاضرة قائمة (مشغول)</span>
            <span><i class="ts-sw ts-busy"></i> مشغول (حدده المعلم)</span>
            <span><i class="ts-sw ts-unset"></i> غير محدد</span>
            <span class="text-muted"><i class="bi bi-mouse"></i> مرّر على الخانات الخضراء لرؤية أي بداية أخرى ممكنة</span>
        </div>`;
    }

    // ------------------------------------------------------------ interaction

    function wire(root, data, resolve, onPick) {
        // Hover preview: the 4 cells a lecture starting here would take.
        root.addEventListener('mouseover', (e) => {
            const cell = e.target.closest('.ts-can-start');
            root.querySelectorAll('.ts-preview').forEach((el) => el.classList.remove('ts-preview'));
            if (!cell) return;
            const trackEl = cell.parentElement;
            const i = Number(cell.dataset.i);
            for (let k = i; k < i + data.lecture_cells; k++) trackEl.querySelector(`.ts-cell[data-i="${k}"]`)?.classList.add('ts-preview');
        });
        root.addEventListener('mouseleave', () => root.querySelectorAll('.ts-preview').forEach((el) => el.classList.remove('ts-preview')));

        root.addEventListener('click', (e) => {
            const hit = e.target.closest('[data-start]');
            if (!hit || !onPick) return;
            const row = hit.closest('[data-teacher][data-day]');
            if (!row) return;
            const { teacher, dayPlan } = resolve(Number(row.dataset.teacher), row.dataset.day);
            const start = hit.dataset.start;
            const slot = dayPlan.slots.find((s) => s.start === start);
            if (!slot) return;
            onPick({ teacher, day: dayPlan.day, dayLabel: dayPlan.label, start: slot.start, end: slot.end, label: slot.label });
        });
    }

    function finder(data) {
        return (teacherId, day) => {
            const teacher = data.teachers.find((t) => t.id === teacherId);
            return { teacher, dayPlan: teacher.week[day] };
        };
    }

    // ------------------------------------------------------------ views

    function renderWeek(root, data, opts = {}) {
        if (!data.teachers.length) { root.innerHTML = emptyState('لا يوجد معلمون مطابقون للفلتر.'); return; }

        let html = legend();
        data.teachers.forEach((t) => {
            html += `<div class="ts-teacher card card-bordered mb-6">
                <div class="card-header min-h-60px px-5">
                    <div class="d-flex align-items-center gap-3 flex-wrap py-3">
                        <div class="symbol symbol-40px symbol-circle"><img src="${esc(t.photo)}" alt=""></div>
                        <div>
                            <div class="fw-bold fs-5 text-gray-900">${esc(t.name)}</div>
                            <div class="fs-8 text-muted">${esc(t.subjects.join('، '))}</div>
                        </div>
                        <div class="d-flex gap-1 flex-wrap">${teacherBadges(t)}</div>
                    </div>
                    <div class="d-flex align-items-center gap-2 flex-wrap py-3">
                        <span class="ts-stat ts-stat--green"><b>${hoursLabel(t.totals.free_minutes)}</b> متاحة</span>
                        <span class="ts-stat ts-stat--green"><b>${t.totals.suggested}</b> محاضرة ممكنة</span>
                        <span class="ts-stat ts-stat--red"><b>${t.totals.lectures}</b> محاضرة قائمة</span>
                    </div>
                </div>
                <div class="card-body p-4"><div class="ts-scroll"><div class="ts-board" style="--ts-cells:${data.cells.length}">${timeHeader(data)}`;

            data.days.forEach((d) => {
                const p = t.week[d.key];
                html += `<div class="ts-row${opts.highlightDay === d.key ? ' is-today' : ''}" data-teacher="${t.id}" data-day="${d.key}">
                    <div class="ts-label"><span class="fw-bold">${esc(d.label)}</span><span class="fs-9 text-muted">${p.free_minutes ? hoursLabel(p.free_minutes) + ' متاحة' : (p.is_set ? 'لا وقت متاح' : 'غير محدد')}</span></div>
                    ${track(data, p)}
                    <div class="ts-side">${slotChips(p)}</div>
                </div>`;
            });

            html += '</div></div></div></div>';
        });

        root.innerHTML = html;
        wire(root, data, finder(data), opts.onPick);
    }

    function renderDay(root, data, day, opts = {}) {
        if (!data.teachers.length) { root.innerHTML = emptyState('لا يوجد معلمون مطابقون للفلتر.'); return; }

        const dayLabel = data.days.find((d) => d.key === day)?.label ?? day;
        const teachers = data.teachers.slice().sort((a, b) => b.week[day].suggested.length - a.week[day].suggested.length || b.week[day].free_minutes - a.week[day].free_minutes);

        // How many teachers can start a 2-hour lecture at each half hour.
        const counts = data.cells.map((_, i) => teachers.filter((t) => t.week[day].slots.some((s) => s.cell === i)).length);
        const max = Math.max(1, ...counts);

        let html = legend() + `<div class="ts-scroll"><div class="ts-board" style="--ts-cells:${data.cells.length}">${timeHeader(data)}`;
        html += `<div class="ts-row ts-row--heat"><div class="ts-label"><span class="fw-bold">عدد المعلمين المتاحين</span><span class="fs-9 text-muted">لبدء محاضرة ساعتين</span></div><div class="ts-track">`;
        counts.forEach((n, i) => {
            const alpha = n ? (0.18 + 0.82 * n / max).toFixed(2) : 0;
            html += `<div class="ts-heat${n === max && n > 0 ? ' is-best' : ''}" style="grid-column:${i + 1};--a:${alpha}" title="${esc(`${data.cell_labels[i]}: ${n} معلم`)}">${n || ''}</div>`;
        });
        html += '</div><div class="ts-side"></div></div>';

        teachers.forEach((t) => {
            const p = t.week[day];
            html += `<div class="ts-row" data-teacher="${t.id}" data-day="${day}">
                <div class="ts-label ts-label--teacher">
                    <div class="symbol symbol-30px symbol-circle"><img src="${esc(t.photo)}" alt=""></div>
                    <div class="d-flex flex-column"><span class="fw-bold text-truncate">${esc(t.name)}</span>
                    <span class="fs-9 text-muted">${t.has_availability ? (p.free_minutes ? hoursLabel(p.free_minutes) + ' متاحة' : 'لا وقت متاح') : 'لم يحدد أوقاته'}</span></div>
                </div>
                ${track(data, p)}
                <div class="ts-side">${slotChips(p)}</div>
            </div>`;
        });

        html += '</div></div>';
        root.innerHTML = `<div class="fs-6 fw-semibold text-gray-700 mb-3">${esc(dayLabel)} — ${teachers.length} معلم</div>` + html;
        wire(root, data, finder(data), opts.onPick);
    }

    async function load(url, params = {}) {
        const query = new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined && v !== false));
        const res = await fetch(`${url}?${query}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error('تعذر تحميل الأوقات المتاحة');
        return res.json();
    }

    window.TeacherScheduling = { load, renderWeek, renderDay };
})();
