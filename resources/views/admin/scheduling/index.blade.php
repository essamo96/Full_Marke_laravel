@extends('admin.layout.mainLayouts.master')
@section('title')
    جدولة المحاضرات — أوقات المعلمين المتاحة
@stop

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">
        <a href="{{ route('groups.view') }}" class="text-muted text-hover-primary">@lang('app.groups')</a>
    </li>
    <li class="breadcrumb-item">
        <span class="bullet bg-gray-400 w-5px h-2px"></span>
    </li>
    <li class="breadcrumb-item text-muted">جدولة المحاضرات</li>
@endsection

@push('styles')
    @include('admin.scheduling.parts.styles')
@endpush

@section('page-content')
    <div class="app-main flex-column flex-row-fluid" id="kt_app_main">
        <div id="kt_app_content" class="app-content flex-column-fluid">
            <div id="kt_app_content_container" class="app-container container-fluid">

                <div class="card mb-6">
                    <div class="card-body py-5">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-4 mb-5">
                            <div>
                                <h3 class="fw-bold mb-1">أوقات المعلمين المتاحة لمحاضرات مدتها ساعتان</h3>
                                <div class="text-muted fs-7">
                                    الوقت المتاح = ما حدده المعلم كمتاح (من {{ \App\Services\TeacherSchedulePlanner::label(\App\Services\TeacherSchedulePlanner::DAY_START) }}
                                    حتى {{ \App\Services\TeacherSchedulePlanner::label(\App\Services\TeacherSchedulePlanner::DAY_END) }})
                                    ناقص محاضرات مجموعاته الفعالة — فلا يظهر أي موعد يتعارض مع محاضرة قائمة.
                                </div>
                            </div>
                            <div class="btn-group" role="group" aria-label="طريقة العرض">
                                <button type="button" class="btn btn-sm btn-primary" data-view="week"><i class="bi bi-calendar-week"></i> أسبوعي</button>
                                <button type="button" class="btn btn-sm btn-light" data-view="day"><i class="bi bi-calendar-day"></i> يومي</button>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-lg-3 col-md-6">
                                <label class="form-label fs-7 fw-semibold">الفرع</label>
                                <select id="ts_branch" class="form-select form-select-solid" data-control="select2" data-placeholder="كل الفروع">
                                    <option value=""></option>
                                    @foreach($branches as $branch)
                                        <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                                    @endforeach
                                    <option value="none">معلمون بدون فرع محدد</option>
                                </select>
                            </div>
                            <div class="col-lg-3 col-md-6">
                                <label class="form-label fs-7 fw-semibold">المادة</label>
                                <select id="ts_subject" class="form-select form-select-solid" data-control="select2" data-placeholder="كل المواد">
                                    <option value=""></option>
                                    @foreach($subjects as $subject)
                                        <option value="{{ $subject->id }}">{{ $subject->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-lg-3 col-md-6">
                                <label class="form-label fs-7 fw-semibold">المعلم</label>
                                <select id="ts_teacher" class="form-select form-select-solid" data-control="select2" data-placeholder="كل المعلمين">
                                    <option value=""></option>
                                    @foreach($teachers as $teacher)
                                        <option value="{{ $teacher->id }}">{{ $teacher->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-lg-3 col-md-6 d-flex flex-column justify-content-end gap-2">
                                <button type="button" class="btn btn-sm btn-light-danger" id="ts_reset"><i class="bi bi-eraser"></i> @lang('app.clear')</button>
                                <label class="form-check form-switch form-check-custom form-check-solid">
                                    <input class="form-check-input h-20px w-35px" type="checkbox" id="ts_only_free">
                                    <span class="form-check-label fs-7 fw-semibold text-gray-700">إخفاء من لا يملك وقتاً متاحاً</span>
                                </label>
                                <label class="form-check form-switch form-check-custom form-check-solid" title="للمعلمين الذين لم يحددوا أوقاتهم بعد: اعتبار كل الدوام متاحاً ما عدا محاضراتهم">
                                    <input class="form-check-input h-20px w-35px" type="checkbox" id="ts_assume_unset">
                                    <span class="form-check-label fs-7 fw-semibold text-gray-700">اعتبار الأوقات غير المحددة متاحة</span>
                                </label>
                            </div>
                        </div>

                        <div class="d-none mt-5" id="ts_day_tabs">
                            <ul class="nav nav-pills nav-pills-custom gap-2">
                                @foreach(\App\Services\TeacherSchedulePlanner::DAYS as $day)
                                    <li class="nav-item">
                                        <button type="button" class="nav-link btn btn-sm btn-color-gray-700 btn-active-light-primary px-4 py-2 {{ $day === $todayKey ? 'active' : '' }}" data-day="{{ $day }}">
                                            {{ \App\Services\WeeklySchedule::DAY_LABELS_AR[$day] }}
                                            @if($day === $todayKey)<span class="badge badge-circle badge-primary w-8px h-8px ms-1"></span>@endif
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="row g-4 mb-6" id="ts_summary">
                    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body py-4">
                        <div class="fs-2x fw-bold text-gray-900" data-sum="teachers">—</div><div class="text-muted fs-7">معلم ضمن الفلتر</div>
                    </div></div></div>
                    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body py-4">
                        <div class="fs-2x fw-bold text-warning" data-sum="unset">—</div><div class="text-muted fs-7">لم يحددوا أوقاتهم بعد</div>
                    </div></div></div>
                    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body py-4">
                        <div class="fs-2x fw-bold text-success" data-sum="suggested">—</div><div class="text-muted fs-7" data-sum-label="suggested">محاضرة ساعتين ممكنة هذا الأسبوع</div>
                    </div></div></div>
                    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body py-4">
                        <div class="fs-2x fw-bold text-danger" data-sum="lectures">—</div><div class="text-muted fs-7" data-sum-label="lectures">محاضرة قائمة هذا الأسبوع</div>
                    </div></div></div>
                </div>

                <div class="card">
                    <div class="card-body py-5" id="ts_results">
                        <div class="text-center py-10"><span class="spinner-border text-primary"></span></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Picking a free block --}}
    <div class="modal fade" id="ts_pick_modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title">موعد محاضرة متاح</h3>
                    <div class="btn btn-icon btn-sm btn-active-light-primary ms-2" data-bs-dismiss="modal" aria-label="إغلاق">
                        <i class="ki-duotone ki-cross fs-1"><span class="path1"></span><span class="path2"></span></i>
                    </div>
                </div>
                <div class="modal-body">
                    <div class="d-flex align-items-center gap-4 p-4 rounded bg-light-success mb-5">
                        <i class="bi bi-calendar2-check fs-2x text-success"></i>
                        <div>
                            <div class="fw-bold fs-5" id="ts_pick_teacher"></div>
                            <div class="fs-6"><span id="ts_pick_day"></span> — <span id="ts_pick_time"></span></div>
                            <div class="text-muted fs-8">مدة المحاضرة ساعتان، ولا تتعارض مع أي محاضرة قائمة للمعلم.</div>
                        </div>
                    </div>
                    <div class="text-muted fs-7">إنشاء مجموعة جديدة بهذا الموعد يفتح نموذج المجموعة مع تعبئة المعلم واليوم والوقت مسبقاً، ويمكنك إضافة أيام أخرى من النموذج.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">إغلاق</button>
                    @can('admin.groups.add')
                        <a href="#" class="btn btn-primary" id="ts_pick_create"><i class="bi bi-plus-lg"></i> إنشاء مجموعة بهذا الموعد</a>
                    @endcan
                </div>
            </div>
        </div>
    </div>
@stop

@section('js')
    <script src="{{ asset_ver('assets/js/teacher-scheduling.js') }}"></script>
    <script>
        (function () {
            const dataUrl = @json(route('scheduling.data'));
            const addUrlGlobal = @json(route('groups.add.global'));
            const addUrlBySubject = @json($subjects->mapWithKeys(fn ($s) => [$s->id => route('groups.add', Crypt::encrypt($s->id))]));
            const results = document.getElementById('ts_results');
            let view = 'week';
            let day = @json($todayKey);
            let data = null;

            function params() {
                return {
                    branch_id: $('#ts_branch').val(),
                    subject_id: $('#ts_subject').val(),
                    teacher_id: $('#ts_teacher').val(),
                    assume_unset: document.getElementById('ts_assume_unset').checked ? 1 : '',
                };
            }

            function visibleData() {
                if (!document.getElementById('ts_only_free').checked) return data;
                const keep = (t) => view === 'day' ? t.week[day].slots.length > 0 : t.totals.slots > 0;
                return { ...data, teachers: data.teachers.filter(keep) };
            }

            function summarize(d) {
                const inDay = view === 'day';
                const set = (k, v) => { document.querySelector(`[data-sum="${k}"]`).textContent = v; };
                set('teachers', d.teachers.length);
                set('unset', d.teachers.filter((t) => !t.has_availability).length);
                set('suggested', d.teachers.reduce((n, t) => n + (inDay ? t.week[day].suggested.length : t.totals.suggested), 0));
                set('lectures', d.teachers.reduce((n, t) => n + (inDay ? t.week[day].lectures.length : t.totals.lectures), 0));
                const dayLabel = data.days.find((x) => x.key === day)?.label;
                document.querySelector('[data-sum-label="suggested"]').textContent = inDay ? `محاضرة ساعتين ممكنة يوم ${dayLabel}` : 'محاضرة ساعتين ممكنة هذا الأسبوع';
                document.querySelector('[data-sum-label="lectures"]').textContent = inDay ? `محاضرة قائمة يوم ${dayLabel}` : 'محاضرة قائمة هذا الأسبوع';
            }

            function draw() {
                if (!data) return;
                const d = visibleData();
                summarize(d);
                if (view === 'day') TeacherScheduling.renderDay(results, d, day, { onPick });
                else TeacherScheduling.renderWeek(results, d, { onPick, highlightDay: @json($todayKey) });
            }

            async function reload() {
                results.innerHTML = '<div class="text-center py-10"><span class="spinner-border text-primary"></span></div>';
                try {
                    data = await TeacherScheduling.load(dataUrl, params());
                    draw();
                } catch (e) {
                    results.innerHTML = `<div class="alert alert-danger mb-0">${e.message}</div>`;
                }
            }

            function onPick(pick) {
                document.getElementById('ts_pick_teacher').textContent = pick.teacher.name;
                document.getElementById('ts_pick_day').textContent = pick.dayLabel;
                document.getElementById('ts_pick_time').textContent = pick.label;
                const create = document.getElementById('ts_pick_create');
                if (create) {
                    const subject = $('#ts_subject').val();
                    const base = subject && addUrlBySubject[subject] ? addUrlBySubject[subject] : addUrlGlobal;
                    const q = new URLSearchParams({ teacher_id: pick.teacher.id, 'days[]': pick.day, start_time: pick.start, end_time: pick.end });
                    create.href = `${base}?${q}`;
                }
                bootstrap.Modal.getOrCreateInstance(document.getElementById('ts_pick_modal')).show();
            }

            $('#ts_branch, #ts_subject, #ts_teacher').on('change', reload);
            document.getElementById('ts_reset').addEventListener('click', () => {
                $('#ts_branch, #ts_subject, #ts_teacher').val(null).trigger('change.select2');
                reload();
            });
            document.getElementById('ts_assume_unset').addEventListener('change', reload);
            document.getElementById('ts_only_free').addEventListener('change', draw);

            document.querySelectorAll('[data-view]').forEach((btn) => btn.addEventListener('click', () => {
                view = btn.dataset.view;
                document.querySelectorAll('[data-view]').forEach((b) => {
                    b.classList.toggle('btn-primary', b === btn);
                    b.classList.toggle('btn-light', b !== btn);
                });
                document.getElementById('ts_day_tabs').classList.toggle('d-none', view !== 'day');
                draw();
            }));

            document.querySelectorAll('#ts_day_tabs [data-day]').forEach((btn) => btn.addEventListener('click', () => {
                day = btn.dataset.day;
                document.querySelectorAll('#ts_day_tabs [data-day]').forEach((b) => b.classList.toggle('active', b === btn));
                draw();
            }));

            reload();
        })();
    </script>
@stop
