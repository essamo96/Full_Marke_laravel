@extends('admin.layout.mainLayouts.master')
@section('title')
    @lang('app.' . $active_menu) - {{ $info ? __('app.edit') : __('app.add') }}
@stop

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">
        <a href="{{ route($active_menu . '.view') }}" class="text-muted text-hover-primary">@lang('app.' . $active_menu)</a>
    </li>
    <li class="breadcrumb-item">
        <span class="bullet bg-gray-400 w-5px h-2px"></span>
    </li>
    <li class="breadcrumb-item text-muted">{{ $info ? __('app.edit') : __('app.add') }}</li>
@endsection

@php
    $val = fn ($field, $default = null) => old($field, $info ? $info->{$field} : $default);
    $dt = fn ($field) => old($field, $info && $info->{$field} ? $info->{$field}->format('Y-m-d\TH:i') : '');
    $checked = fn ($field, $default = false) => old('_submitted') ? (bool) old($field) : ($info ? (bool) $info->{$field} : $default);
    $iconSuggestions = ['fa-bullhorn', 'fa-circle-info', 'fa-triangle-exclamation', 'fa-ban', 'fa-scale-balanced',
        'fa-video-slash', 'fa-wifi', 'fa-shield-halved', 'fa-money-bill-wave', 'fa-calendar-days', 'fa-graduation-cap',
        'fa-clock', 'fa-gavel', 'fa-lock', 'fa-star'];
    $toneColors = ['info' => 'primary', 'success' => 'success', 'warning' => 'warning', 'danger' => 'danger'];
@endphp

@section('page-content')
    <form action="" method="POST" id="announcementForm">
        @csrf
        <input type="hidden" name="_submitted" value="1">
        @include('admin.layout.masterLayouts.error')

        <div class="row g-6">
            {{-- ── Form ── --}}
            <div class="col-xl-8">
                <div class="card mb-6">
                    <div class="card-header"><h3 class="card-title fw-bold"><i class="bi bi-card-text fs-2 me-2 text-primary"></i>المحتوى</h3></div>
                    <div class="card-body">
                        <div class="row g-5">
                            <div class="col-md-6">
                                <label class="required fs-6 fw-semibold mb-2">@lang('app.announcement_title_ar')</label>
                                <input type="text" class="form-control form-control-solid" name="title_ar" id="f_title_ar" maxlength="255" required value="{{ $val('title_ar') }}">
                            </div>
                            <div class="col-md-6">
                                <label class="fs-6 fw-semibold mb-2">@lang('app.announcement_title_en')</label>
                                <input type="text" class="form-control form-control-solid" name="title_en" dir="ltr" maxlength="255" value="{{ $val('title_en') }}">
                            </div>
                            <div class="col-md-6">
                                <label class="fs-6 fw-semibold mb-2">@lang('app.announcement_body_ar')</label>
                                <textarea class="form-control form-control-solid" name="body_ar" id="f_body_ar" rows="4" maxlength="5000">{{ $val('body_ar') }}</textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="fs-6 fw-semibold mb-2">@lang('app.announcement_body_en')</label>
                                <textarea class="form-control form-control-solid" name="body_en" dir="ltr" rows="4" maxlength="5000">{{ $val('body_en') }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card mb-6">
                    <div class="card-header"><h3 class="card-title fw-bold"><i class="bi bi-sliders fs-2 me-2 text-primary"></i>التصنيف والعرض</h3></div>
                    <div class="card-body">
                        <div class="row g-5">
                            <div class="col-md-4">
                                <label class="required fs-6 fw-semibold mb-2">@lang('app.announcement_category')</label>
                                <select name="category" id="f_category" class="form-select form-select-solid">
                                    @foreach (\App\Models\Announcement::CATEGORIES as $c)
                                        <option value="{{ $c }}" @selected($val('category', 'notice') === $c)>@lang('app.announcement_category_' . $c)</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="required fs-6 fw-semibold mb-2">@lang('app.announcement_audience')</label>
                                <select name="audience" class="form-select form-select-solid">
                                    @foreach (\App\Models\Announcement::AUDIENCES as $a)
                                        <option value="{{ $a }}" @selected($val('audience', 'students') === $a)>@lang('app.announcement_audience_' . $a)</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="fs-6 fw-semibold mb-2">{{ \App\Helpers\translate('sort') }}</label>
                                <input type="number" min="0" max="9999" class="form-control form-control-solid" name="sort" value="{{ $val('sort', 0) }}">
                            </div>

                            <div class="col-12">
                                <label class="required fs-6 fw-semibold mb-3 d-block">@lang('app.announcement_tone')</label>
                                <div class="d-flex flex-wrap gap-3">
                                    @foreach (\App\Models\Announcement::TONES as $t)
                                        <label class="btn btn-outline btn-outline-dashed btn-active-light-{{ $toneColors[$t] }} d-flex align-items-center gap-2 px-4 py-3 {{ $val('tone', 'info') === $t ? 'active' : '' }}" data-tone-option>
                                            <input class="form-check-input" type="radio" name="tone" value="{{ $t }}" @checked($val('tone', 'info') === $t)>
                                            <i class="fa-solid {{ \App\Models\Announcement::TONE_ICONS[$t] }} text-{{ $toneColors[$t] }} fs-4"></i>
                                            <span class="fw-bold">@lang('app.announcement_tone_' . $t)</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>

                            <div class="col-12">
                                <label class="fs-6 fw-semibold mb-2">@lang('app.announcement_icon')</label>
                                <input type="text" class="form-control form-control-solid" name="icon" id="f_icon" dir="ltr" maxlength="60" placeholder="fa-bullhorn" value="{{ $val('icon') }}">
                                <div class="form-text">@lang('app.announcement_icon_hint')</div>
                                <div class="d-flex flex-wrap gap-2 mt-3">
                                    @foreach ($iconSuggestions as $ic)
                                        <button type="button" class="btn btn-icon btn-sm btn-light-primary" data-pick-icon="{{ $ic }}" title="{{ $ic }}"><i class="fa-solid {{ $ic }}"></i></button>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card mb-6">
                    <div class="card-header"><h3 class="card-title fw-bold"><i class="bi bi-calendar-range fs-2 me-2 text-primary"></i>مدة الظهور والخيارات</h3></div>
                    <div class="card-body">
                        <div class="row g-5">
                            <div class="col-md-6">
                                <label class="fs-6 fw-semibold mb-2">@lang('app.announcement_starts_at')</label>
                                <input type="datetime-local" class="form-control form-control-solid" name="starts_at" value="{{ $dt('starts_at') }}">
                            </div>
                            <div class="col-md-6">
                                <label class="fs-6 fw-semibold mb-2">@lang('app.announcement_ends_at')</label>
                                <input type="datetime-local" class="form-control form-control-solid" name="ends_at" value="{{ $dt('ends_at') }}">
                            </div>
                            <div class="col-12"><div class="form-text mt-n3">@lang('app.announcement_window_hint')</div></div>

                            <div class="col-md-4">
                                <label class="form-check form-switch form-check-custom form-check-solid">
                                    <input class="form-check-input" type="checkbox" name="status" value="1" @checked($checked('status', true))>
                                    <span class="form-check-label fw-semibold">{{ \App\Helpers\translate('status') }}</span>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="form-check form-switch form-check-custom form-check-solid">
                                    <input class="form-check-input" type="checkbox" name="is_pinned" value="1" @checked($checked('is_pinned'))>
                                    <span class="form-check-label fw-semibold">@lang('app.announcement_is_pinned')</span>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="form-check form-switch form-check-custom form-check-solid">
                                    <input class="form-check-input" type="checkbox" name="show_on_register" value="1" @checked($checked('show_on_register'))>
                                    <span class="form-check-label fw-semibold">@lang('app.announcement_show_on_register')</span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-3">
                    <a href="{{ route($active_menu . '.view') }}" class="btn btn-light">{{ \App\Helpers\translate('cancel') }}</a>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check2-circle fs-4"></i> {{ \App\Helpers\translate('save') }}</button>
                </div>
            </div>

            {{-- ── Live preview ── --}}
            <div class="col-xl-4">
                <div class="card position-sticky" style="top: 100px;">
                    <div class="card-header"><h3 class="card-title fw-bold"><i class="bi bi-eye fs-2 me-2 text-primary"></i>@lang('app.announcement_preview')</h3></div>
                    <div class="card-body">
                        <div class="d-flex gap-4 p-5 rounded-3 border border-dashed" id="annPreview">
                            <span class="symbol symbol-50px flex-shrink-0">
                                <span class="symbol-label fs-2" id="annPreviewIconWrap"><i id="annPreviewIcon"></i></span>
                            </span>
                            <div class="min-w-0">
                                <span class="badge mb-2" id="annPreviewCat"></span>
                                <div class="fw-bold fs-5 text-gray-900 mb-1" id="annPreviewTitle"></div>
                                <div class="text-gray-600 fs-7" id="annPreviewBody" style="white-space: pre-line;"></div>
                            </div>
                        </div>
                        <div class="text-muted fs-7 mt-4"><i class="bi bi-info-circle"></i> هكذا تظهر البطاقة للطالب داخل نافذة «التعميمات والسياسات».</div>
                    </div>
                </div>
            </div>
        </div>
    </form>
@stop

@section('js')
<script>
(function () {
    var toneIcons = @json(\App\Models\Announcement::TONE_ICONS);
    var toneColors = @json($toneColors);
    var catLabels = {
        policy: @json(__('app.announcement_category_policy')),
        notice: @json(__('app.announcement_category_notice')),
        announcement: @json(__('app.announcement_category_announcement'))
    };
    var catColors = { policy: 'danger', notice: 'warning', announcement: 'info' };
    var $ = function (s) { return document.querySelector(s); };

    function iconClass(raw, tone) {
        raw = (raw || '').trim();
        if (!raw) return 'fa-solid ' + (toneIcons[tone] || 'fa-bullhorn');
        if (raw.indexOf(' ') > -1) return raw;
        return 'fa-solid ' + (raw.indexOf('fa-') === 0 ? raw : 'fa-' + raw);
    }

    function render() {
        var tone = (document.querySelector('input[name="tone"]:checked') || {}).value || 'info';
        var cat = $('#f_category').value;
        var color = toneColors[tone] || 'primary';
        $('#annPreviewIcon').className = iconClass($('#f_icon').value, tone);
        $('#annPreviewIconWrap').className = 'symbol-label fs-2 bg-light-' + color + ' text-' + color;
        $('#annPreview').className = 'd-flex gap-4 p-5 rounded-3 border border-dashed border-' + color;
        $('#annPreviewCat').className = 'badge mb-2 badge-light-' + (catColors[cat] || 'secondary');
        $('#annPreviewCat').textContent = catLabels[cat] || '';
        $('#annPreviewTitle').textContent = $('#f_title_ar').value || 'عنوان التعميم';
        $('#annPreviewBody').textContent = $('#f_body_ar').value;
    }

    document.querySelectorAll('[data-pick-icon]').forEach(function (btn) {
        btn.addEventListener('click', function () { $('#f_icon').value = btn.dataset.pickIcon; render(); });
    });
    document.querySelectorAll('[data-tone-option] input').forEach(function (radio) {
        radio.addEventListener('change', function () {
            document.querySelectorAll('[data-tone-option]').forEach(function (l) { l.classList.toggle('active', l.contains(radio) && radio.checked); });
            render();
        });
    });
    ['#f_title_ar', '#f_body_ar', '#f_icon', '#f_category'].forEach(function (s) {
        $(s).addEventListener('input', render);
        $(s).addEventListener('change', render);
    });
    render();
})();
</script>
@stop
