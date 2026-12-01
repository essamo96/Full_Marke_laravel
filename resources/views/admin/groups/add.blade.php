@extends('admin.layout.mainLayouts.master')
@section('title')
    @lang('app.groups') - {{ isset($subject) ? (app()->getLocale() == 'ar' ? $subject->name_ar : $subject->name_en) : 'إضافة مجموعة' }}
@stop
@section('breadcrumb')
    <li class="breadcrumb-item text-muted">
        <a href="{{ route('programs.view') }}" class="text-muted text-hover-primary">@lang('app.programs')</a>
    </li>
    <li class="breadcrumb-item">
        <span class="bullet bg-gray-400 w-5px h-2px"></span>
    </li>
    @if(isset($program))
        <li class="breadcrumb-item text-muted">
            <a href="{{ route('programs.subjects.view', Crypt::encrypt($program->id)) }}" class="text-muted text-hover-primary">@lang('app.subjects')</a>
        </li>
        <li class="breadcrumb-item">
            <span class="bullet bg-gray-400 w-5px h-2px"></span>
        </li>
    @endif
    @if(isset($subject))
        <li class="breadcrumb-item text-muted">
            <a href="{{ route('subjects.groups.view', Crypt::encrypt($subject->id)) }}" class="text-muted text-hover-primary">@lang('app.groups')</a>
        </li>
    @else
        <li class="breadcrumb-item text-muted">
            <a href="{{ route('groups.view') }}" class="text-muted text-hover-primary">@lang('app.groups')</a>
        </li>
    @endif
    <li class="breadcrumb-item">
        <span class="bullet bg-gray-400 w-5px h-2px"></span>
    </li>
    <li class="breadcrumb-item text-muted">@lang('app.' . ($info && $info->id ? 'edit' : 'add'))</li>
@endsection
@section('page-content')
    <div class="app-main flex-column flex-row-fluid" id="kt_app_main">
        <div id="kt_app_content" class="app-content flex-column-fluid">
            <div id="kt_app_content_container" class="app-container container-xxl">
                <div class="card">
                    <div class="card-body py-4">
                        @include('admin.layout.masterLayouts.error')
                        <form
                            action="{{ $info && $info->id ? route('groups.edit.submit', [Crypt::encrypt($subject->id), Crypt::encrypt($info->id)]) : (isset($subject) ? route('groups.add.submit', Crypt::encrypt($subject->id)) : route('groups.add.global.submit')) }}"
                            method="POST">
                            @csrf
                            @if(isset($subject))
                                <input type="hidden" name="subject_id" value="{{ $subject->id }}">
                            @else
                                <div class="row mb-3">
                                    <div class="col-md-12">
                                        <label class="p-2 required">المادة الدراسية (Subject)</label>
                                        <select name="subject_id" class="form-select" data-control="select2" data-placeholder="اختر المادة الدراسية" required>
                                            <option value=""></option>
                                            @foreach ($subjects as $sub)
                                                <option value="{{ $sub->id }}" {{ old('subject_id') == $sub->id ? 'selected' : '' }}>
                                                    {{ app()->getLocale() == 'ar' ? $sub->name_ar : $sub->name_en }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            @endif
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label class="p-2 required">الاسم</label>
                                            <input type="text" name="name" value="{{ old('name', $info->name ?? '') }}"
                                                class="form-control" required>
                                        </div>
                                        <div class="col-md-6">
                                            @include('admin.components.file-picker', ['name' => 'image', 'value' => $info->image ?? old('image'), 'label' => 'صورة المجموعة', 'folder' => 'groups'])
                                        </div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label class="p-2 required">المعلم</label>
                                            <select name="teacher_id" id="group_teacher_id" class="form-select" data-control="select2" required>
                                                <option value="">اختر المعلم</option>
                                                @php $selectedTeacher = old('teacher_id', $info->teacher_id ?? request('teacher_id', '')); @endphp
                                                @foreach ($teachers as $teacher)
                                                    <option value="{{ $teacher->id }}" {{ $selectedTeacher == $teacher->id ? 'selected' : '' }}>
                                                        {{ $teacher->name }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-6 d-flex align-items-end">
                                            <button type="button" class="btn btn-light-success w-100" id="ts_open_panel" data-bs-toggle="offcanvas" data-bs-target="#ts_panel" aria-controls="ts_panel">
                                                <i class="bi bi-calendar2-week fs-4"></i> الأوقات المتاحة للمعلم (محاضرة ساعتين)
                                            </button>
                                        </div>
                                    </div>
                                    <div id="ts_conflict" class="alert d-none mb-3"></div>
                                    <div class="row mb-3">
                                        <div class="col-md-12">
                                            <label class="p-2 required">أيام الدراسة</label>
                                            @php $selectedDays = old('days', $info->days ?? (array) request('days', [])); @endphp
                                            <div class="d-flex flex-wrap gap-5 mt-2">
                                                @foreach(['sat' => 'السبت', 'sun' => 'الأحد', 'mon' => 'الاثنين', 'tue' => 'الثلاثاء', 'wed' => 'الأربعاء', 'thu' => 'الخميس', 'fri' => 'الجمعة'] as $val => $label)
                                                    <label class="form-check form-check-custom form-check-solid">
                                                        <input class="form-check-input" type="checkbox" name="days[]" value="{{ $val }}" {{ in_array($val, is_array($selectedDays) ? $selectedDays : []) ? 'checked' : '' }}/>
                                                        <span class="form-check-label fw-semibold text-gray-700">{{ $label }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-md-4">
                                            <label class="p-2 required">وقت البدء</label>
                                            <input type="time" name="start_time" id="group_start_time" value="{{ old('start_time', isset($info->start_time) ? \Carbon\Carbon::parse($info->start_time)->format('H:i') : request('start_time', '')) }}"
                                                class="form-control" required>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="p-2 required">وقت الانتهاء</label>
                                            <input type="time" name="end_time" id="group_end_time" value="{{ old('end_time', isset($info->end_time) ? \Carbon\Carbon::parse($info->end_time)->format('H:i') : request('end_time', '')) }}"
                                                class="form-control" required>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="p-2 required">السعة القصوى (الطلاب)</label>
                                            <input type="number" name="max_capacity" value="{{ old('max_capacity', $info->max_capacity ?? '') }}"
                                                class="form-control" min="1" required>
                                        </div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            @php
                                                $startDateValue = old('start_date', isset($info->start_date) ? \Carbon\Carbon::parse($info->start_date)->format('Y-m-d') : '');
                                                $notStarted = (bool) old('not_started', $info && $info->id && ! $info->start_date);
                                            @endphp
                                            <div class="d-flex align-items-center justify-content-between">
                                                <label class="p-2" for="group_start_date">تاريخ البدء</label>
                                                <label class="form-check form-switch form-check-custom form-check-solid">
                                                    <input class="form-check-input h-20px w-35px" type="checkbox" name="not_started" value="1" id="group_not_started" {{ $notStarted ? 'checked' : '' }}>
                                                    <span class="form-check-label fw-semibold text-gray-700 fs-7">لم تبدأ بعد (التاريخ غير محدد)</span>
                                                </label>
                                            </div>
                                            <input type="date" name="start_date" id="group_start_date" value="{{ $notStarted ? '' : $startDateValue }}" class="form-control" {{ $notStarted ? 'disabled' : '' }}>
                                            <div class="form-text">اتركه فارغاً إذا لم يتحدد موعد البدء بعد — يمكنك إضافة الطلاب وتوزيعهم على المجموعة الآن، وتحديد التاريخ لاحقاً.</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="p-2">تاريخ الانتهاء</label>
                                            <input type="date" name="end_date" value="{{ old('end_date', isset($info->end_date) ? \Carbon\Carbon::parse($info->end_date)->format('Y-m-d') : '') }}" class="form-control">
                                        </div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label class="p-2">رابط Zoom</label>
                                            <input type="url" name="zoom_link" value="{{ old('zoom_link', $info->zoom_link ?? '') }}" class="form-control">
                                        </div>
                                        <div class="col-md-6 d-flex flex-column justify-content-center align-items-center">
                                            <label class="p-2 fw-semibold fs-6">@lang('app.status')</label>
                                            @php $statusValue = old('is_active', $info->is_active ?? 1); @endphp
                                            <div class="form-check form-switch mt-2">
                                                <input class="form-check-input" type="checkbox" name="is_active" value="1"
                                                    {{ $statusValue == 1 ? 'checked' : '' }} style="width: 40px; height: 20px;">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="text-center pt-2">
                                <button type="submit" class="btn btn-primary">@lang('app.save')</button>
                                <a href="{{ isset($subject) ? route('subjects.groups.view', Crypt::encrypt($subject->id)) : route('groups.view') }}" class="btn btn-light me-3">@lang('app.cancel')</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@stop

@push('styles')
    @include('admin.scheduling.parts.styles')
@endpush

@section('js')
    {{-- Side panel: the chosen teacher's free 2-hour blocks; a click fills day + time. --}}
    <div class="offcanvas offcanvas-end" tabindex="-1" id="ts_panel" aria-labelledby="ts_panel_title" style="width: 640px; max-width: 96vw;">
        <div class="offcanvas-header border-bottom">
            <div>
                <h4 class="offcanvas-title fw-bold mb-1" id="ts_panel_title">الأوقات المتاحة للمعلم</h4>
                <div class="text-muted fs-8">اضغط على أي مربع أخضر لاختيار محاضرة مدتها ساعتان — يتم تعبئة اليوم والوقت في النموذج.</div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="إغلاق"></button>
        </div>
        <div class="offcanvas-body">
            <div id="ts_panel_head" class="mb-4"></div>
            <div id="ts_panel_note" class="d-none mb-4"></div>
            <div id="ts_panel_body" class="ts-compact"></div>
        </div>
    </div>

    <script src="{{ asset_ver('assets/js/teacher-scheduling.js') }}"></script>
    <script>
        (function () {
            const dataUrl = @json(route('scheduling.data'));
            const ignoreGroupId = @json($info->id ?? null);
            const notStarted = document.getElementById('group_not_started');
            const startDate = document.getElementById('group_start_date');
            const startEl = document.getElementById('group_start_time');
            const endEl = document.getElementById('group_end_time');
            const conflictEl = document.getElementById('ts_conflict');
            const panelBody = document.getElementById('ts_panel_body');
            const panelHead = document.getElementById('ts_panel_head');
            const panelNote = document.getElementById('ts_panel_note');
            const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            const toMin = (t) => { const [h, m] = String(t).split(':').map(Number); return h * 60 + (m || 0); };
            let data = null;
            let loadedFor = null;

            // "Not started yet" switch: no start date while it is on.
            notStarted?.addEventListener('change', () => {
                startDate.disabled = notStarted.checked;
                if (notStarted.checked) startDate.value = '';
            });

            const teacherId = () => $('#group_teacher_id').val();
            const selectedDays = () => Array.from(document.querySelectorAll('input[name="days[]"]:checked')).map((el) => el.value);

            async function ensureData() {
                const id = teacherId();
                if (!id) { data = null; loadedFor = null; return; }
                if (loadedFor === id && data) return;
                data = await TeacherScheduling.load(dataUrl, { teacher_id: id, ignore_group_id: ignoreGroupId });
                loadedFor = id;
            }

            function teacher() { return data?.teachers?.[0] ?? null; }

            function renderPanel() {
                const t = teacher();
                if (!teacherId()) {
                    panelHead.innerHTML = '';
                    panelBody.innerHTML = '<div class="ts-empty"><i class="bi bi-person-badge fs-2x text-gray-400 mb-3"></i><div>اختر المعلم في النموذج أولاً.</div></div>';
                    return;
                }
                if (!t) {
                    panelHead.innerHTML = '';
                    panelBody.innerHTML = '<div class="ts-empty"><div>هذا المعلم غير فعال.</div></div>';
                    return;
                }
                const hours = t.totals.free_minutes / 60;
                panelHead.innerHTML = `<div class="d-flex align-items-center gap-3">
                        <div class="symbol symbol-45px symbol-circle"><img src="${esc(t.photo)}" alt=""></div>
                        <div class="flex-grow-1">
                            <div class="fw-bold fs-5">${esc(t.name)}</div>
                            <div class="d-flex gap-2 flex-wrap mt-1">
                                <span class="ts-stat ts-stat--green"><b>${Number.isInteger(hours) ? hours : hours.toFixed(1)}</b> ساعة متاحة</span>
                                <span class="ts-stat ts-stat--green"><b>${t.totals.suggested}</b> محاضرة ممكنة</span>
                                <span class="ts-stat ts-stat--red"><b>${t.totals.lectures}</b> محاضرة قائمة</span>
                            </div>
                        </div>
                    </div>
                    ${t.has_availability ? '' : '<div class="alert alert-warning py-2 px-3 mt-3 mb-0 fs-7">لم يحدد هذا المعلم أوقاته المتاحة بعد من بوابة المعلم — تظهر محاضراته القائمة فقط.</div>'}`;
                TeacherScheduling.renderWeek(panelBody, data, { onPick });
            }

            function onPick(pick) {
                const box = document.querySelector(`input[name="days[]"][value="${pick.day}"]`);
                if (box) box.checked = true;
                startEl.value = pick.start;
                endEl.value = pick.end;

                // Same time on the other days: the group meets at one time on all its days.
                const t = teacher();
                const alsoFree = data.days.filter((d) => d.key !== pick.day && t.week[d.key].slots.some((s) => s.start === pick.start));
                panelNote.className = 'alert alert-success py-3 px-4 mb-4';
                panelNote.innerHTML = `<div class="fw-bold mb-1"><i class="bi bi-check-circle-fill text-success"></i> تم اختيار ${esc(pick.dayLabel)} ${esc(pick.label)}</div>`
                    + (alsoFree.length
                        ? `<div class="fs-7 mb-2">نفس الوقت متاح أيضاً في (اضغط لإضافة اليوم):</div><div class="d-flex gap-2 flex-wrap">${alsoFree.map((d) => `<button type="button" class="btn btn-sm ${selectedDays().includes(d.key) ? 'btn-success' : 'btn-light-success'}" data-add-day="${d.key}">${esc(d.label)}</button>`).join('')}</div>`
                        : '<div class="fs-7">لا يوجد يوم آخر يتوفر فيه نفس الوقت لهذا المعلم.</div>');
                checkConflicts();
            }

            panelNote.addEventListener('click', (e) => {
                const btn = e.target.closest('[data-add-day]');
                if (!btn) return;
                const box = document.querySelector(`input[name="days[]"][value="${btn.dataset.addDay}"]`);
                if (box) box.checked = !box.checked;
                btn.classList.toggle('btn-success', !!box?.checked);
                btn.classList.toggle('btn-light-success', !box?.checked);
                checkConflicts();
            });

            /** Live check of the chosen days/time against the teacher's week. */
            function checkConflicts() {
                const t = teacher();
                const days = selectedDays();
                const show = (cls, html) => { conflictEl.className = `alert ${cls} mb-3`; conflictEl.innerHTML = html; };
                if (!t || !days.length || !startEl.value || !endEl.value) { conflictEl.className = 'alert d-none mb-3'; return; }

                const s = toMin(startEl.value), e = toMin(endEl.value);
                if (e <= s) { conflictEl.className = 'alert d-none mb-3'; return; }
                const dayStart = toMin(data.day_start), dayEnd = toMin(data.day_end), n = data.cells.length;
                const from = Math.max(0, Math.floor((s - dayStart) / 30)), to = Math.min(n, Math.ceil((e - dayStart) / 30));

                const clashes = [], outside = [];
                days.forEach((d) => {
                    const plan = t.week[d];
                    const lecture = plan.lectures.find((l) => s < toMin(l.end) && e > toMin(l.start));
                    if (lecture) { clashes.push(`${esc(plan.label)}: «${esc(lecture.name)}» ${esc(lecture.label)}`); return; }
                    if (plan.cells.slice(from, to).some((c) => c.state !== 'available')) outside.push(plan.label);
                });

                const notes = [];
                if (s < dayStart || e > dayEnd) notes.push(`الموعد خارج دوام الأكاديمية (${esc(data.cell_labels[0])} – ${esc(data.day_end)}).`);
                if (e - s !== data.lecture_cells * 30) notes.push('مدة المحاضرة المعتمدة ساعتان.');

                if (clashes.length) {
                    show('alert-danger', `<div class="fw-bold mb-1"><i class="bi bi-x-octagon-fill"></i> تعارض: المعلم لديه محاضرة في نفس الوقت — لن يتم حفظ المجموعة بهذا الموعد</div><ul class="mb-0 ps-5">${clashes.map((c) => `<li>${c}</li>`).join('')}</ul>`);
                } else if (outside.length || notes.length) {
                    show('alert-warning', '<div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill"></i> تنبيه</div>'
                        + (outside.length ? `<div>الوقت خارج ما حدده المعلم كمتاح يوم: ${outside.map(esc).join('، ')}.</div>` : '')
                        + notes.map((x) => `<div>${x}</div>`).join(''));
                } else {
                    show('alert-success', '<i class="bi bi-check-circle-fill"></i> الموعد متاح للمعلم في كل الأيام المختارة ولا يتعارض مع محاضراته.');
                }
            }

            async function refresh() {
                try {
                    await ensureData();
                } catch (e) {
                    panelBody.innerHTML = `<div class="alert alert-danger">${esc(e.message)}</div>`;
                    return;
                }
                renderPanel();
                checkConflicts();
            }

            $('#group_teacher_id').on('change', () => { panelNote.className = 'd-none'; refresh(); });
            document.getElementById('ts_panel').addEventListener('show.bs.offcanvas', refresh);
            [startEl, endEl].forEach((el) => el.addEventListener('change', checkConflicts));
            document.querySelectorAll('input[name="days[]"]').forEach((el) => el.addEventListener('change', checkConflicts));

            if (teacherId()) refresh();
        })();
    </script>
@stop
