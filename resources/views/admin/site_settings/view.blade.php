@extends('admin.layout.mainLayouts.master')

@section('title')
    @lang('app.' . $active_menu)
@stop

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">
        <a href="{{ route($active_menu . '.view') }}" class="text-muted text-hover-primary">@lang('app.' . $active_menu)</a>
    </li>
    <li class="breadcrumb-item">
        <span class="bullet bg-gray-400 w-5px h-2px"></span>
    </li>
    <li class="breadcrumb-item text-muted">@lang('app.view')</li>
@endsection

@section('page-content')
<div class="card">
    <div class="card-body py-4">
        @include('admin.layout.masterLayouts.error')

        <form action="{{ route('site_settings.update') }}" method="POST" enctype="multipart/form-data">
            @csrf

            <!-- Tabs Navigation -->
            <ul class="nav nav-tabs nav-line-tabs mb-5 fs-6">
                <li class="nav-item">
                    <a class="nav-link active text-dark fw-bold" data-bs-toggle="tab" href="#kt_tab_pane_basic">
                        <i class="fa-solid fa-cogs fs-4 me-2"></i> {{ \App\Helpers\translate('Basic Data') }}
                    </a>
                </li>
                @foreach (['ar' => 'العربية', 'en' => 'English'] as $locale => $name)
                    <li class="nav-item">
                        <a class="nav-link text-dark fw-bold" data-bs-toggle="tab" href="#kt_tab_pane_{{ $locale }}">
                            <i class="fa-solid fa-globe fs-4 me-2"></i> {{ $name }}
                        </a>
                    </li>
                @endforeach
            </ul>

            <div class="tab-content" id="myTabContent">
                <!-- Basic Data Tab -->
                <div class="tab-pane fade show active" id="kt_tab_pane_basic" role="tabpanel">
                    @php
                        $options = $info && $info->options ? (is_array($info->options) ? $info->options : json_decode($info->options, true)) : [];
                    @endphp

                    <div class="row mb-5">
                        <div class="col-12 mb-3">
                            <h4 class="text-primary">{{ \App\Helpers\translate('Contact Info') }}</h4>
                            <hr>
                        </div>
                        <div class="col-md-6 fv-row mb-3">
                            <label class="fs-5 fw-semibold mb-2">{{ \App\Helpers\translate('site_email') }}</label>
                            <input type="email" class="form-control form-control-solid" name="site_email" value="{{ old('site_email', $info->site_email ?? '') }}">
                        </div>
                        <div class="col-md-6 fv-row mb-3">
                            <label class="fs-5 fw-semibold mb-2">{{ \App\Helpers\translate('site_phone') }}</label>
                            <input type="text" class="form-control form-control-solid" name="site_phone" value="{{ old('site_phone', $info->site_phone ?? '') }}">
                        </div>
                    </div>

                    <div class="row mb-5">
                        <div class="col-12 mb-3">
                            <h4 class="text-primary">{{ \App\Helpers\translate('Statistics') }}</h4>
                            <hr>
                        </div>
                        <div class="col-md-4 fv-row">
                            <label class="fs-5 fw-semibold mb-2">{{ \App\Helpers\translate('Completed Courses Count') }}</label>
                            <input type="number" min="0" class="form-control form-control-solid" name="completed_courses_count" value="{{ old('completed_courses_count', $info->completed_courses_count ?? 320) }}">
                        </div>
                        <div class="col-md-4 fv-row">
                            <label class="fs-5 fw-semibold mb-2">{{ \App\Helpers\translate('Registered Students Count') }}</label>
                            <input type="number" min="0" class="form-control form-control-solid" name="registered_students_count" value="{{ old('registered_students_count', $info->registered_students_count ?? 8700) }}">
                        </div>
                        <div class="col-md-4 fv-row">
                            <label class="fs-5 fw-semibold mb-2">{{ \App\Helpers\translate('Training Hours Count') }}</label>
                            <input type="number" min="0" class="form-control form-control-solid" name="training_hours_count" value="{{ old('training_hours_count', $info->training_hours_count ?? 1500) }}">
                        </div>
                    </div>

                    <div class="row mb-5">
                        <div class="col-12 mb-3">
                            <h4 class="text-primary">{{ \App\Helpers\translate('General Options') }}</h4>
                            <hr>
                        </div>
                        <div class="col-md-3 fv-row mb-3">
                            <label class="form-check form-switch form-check-custom form-check-solid">
                                <input class="form-check-input" name="maintenance_mode" type="checkbox" value="1" {{ old('maintenance_mode', $info->maintenance_mode ?? 0) ? 'checked' : '' }}>
                                <span class="form-check-label fw-semibold text-muted">{{ \App\Helpers\translate('maintenance_mode') }}</span>
                            </label>
                        </div>
                        <div class="col-md-3 fv-row mb-3">
                            <label class="form-check form-switch form-check-custom form-check-solid">
                                <input class="form-check-input" name="show_translation_button" type="checkbox" value="1" {{ old('show_translation_button', $info->show_translation_button ?? 1) ? 'checked' : '' }}>
                                <span class="form-check-label fw-semibold text-muted">{{ \App\Helpers\translate('show_translation_button') }}</span>
                            </label>
                        </div>
                        <div class="col-md-3 fv-row mb-3">
                            <label class="form-check form-switch form-check-custom form-check-solid">
                                <input class="form-check-input" name="show_contact_form" type="checkbox" value="1" {{ old('show_contact_form', $options['show_contact_form'] ?? 1) ? 'checked' : '' }}>
                                <span class="form-check-label fw-semibold text-muted">{{ \App\Helpers\translate('Show Contact Form') }}</span>
                            </label>
                        </div>
                        <div class="col-md-3 fv-row mb-3">
                            <label class="fs-5 fw-semibold mb-2">{{ \App\Helpers\translate('Currency') }}</label>
                            <input type="text" class="form-control form-control-solid" name="currency" value="{{ old('currency', $info->options['currency'] ?? 'JOD') }}" placeholder="e.g. JOD, USD">
                        </div>
                        <div class="col-md-6 fv-row mb-3">
                            <label class="fs-5 fw-semibold mb-2" for="support_whatsapp">رقم واتساب الدعم الفني</label>
                            <input type="text" id="support_whatsapp" dir="ltr" inputmode="tel"
                                   class="form-control form-control-solid @error('support_whatsapp') is-invalid @enderror"
                                   name="support_whatsapp"
                                   value="{{ old('support_whatsapp', $info->options['support_whatsapp'] ?? '') }}"
                                   placeholder="+{{ preg_replace('/\D+/', '', (string) config('portal.support_whatsapp')) }}">
                            @error('support_whatsapp')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-text">بالصيغة الدولية مع رمز الدولة. يُستخدم في زر الواتساب في بوابة الطالب وصفحة التواصل والبريد. اتركه فارغاً لاستخدام الرقم الافتراضي.</div>
                        </div>
                    </div>

                    <div class="row mb-5">
                        <div class="col-12 mb-3">
                            <h4 class="text-primary">بوت تيليجرام</h4>
                            <hr>
                        </div>
                        <div class="col-md-6 fv-row mb-3">
                            <label class="fs-5 fw-semibold mb-2" for="telegram_video_open_mode">طريقة فتح الفيديو</label>
                            @php
                                $tgMode = old('telegram_video_open_mode', $options['telegram_video_open_mode'] ?? config('telegram.video_open_mode', 'mini_app'));
                            @endphp
                            <select id="telegram_video_open_mode" name="telegram_video_open_mode" class="form-select form-select-solid">
                                <option value="mini_app" @selected($tgMode === 'mini_app')>التطبيق المصغّر داخل تيليجرام</option>
                                <option value="external_browser" @selected($tgMode === 'external_browser')>المتصفح الخارجي (رابط موقّت + قفل الجهاز)</option>
                                <option value="chat" @selected($tgMode === 'chat')>إرسال الفيديو داخل المحادثة (MP4)</option>
                                <option value="choice" @selected($tgMode === 'choice')>يختار الطالب عند الفتح</option>
                            </select>
                            <div class="form-text">وضع المحادثة يحتاج فيديو مرفوعاً كملف MP4. الفيديو المشفّر يفتح من المصغّر أو المتصفح.</div>
                        </div>
                        <div class="col-md-3 fv-row mb-3">
                            <label class="form-check form-switch form-check-custom form-check-solid">
                                <input class="form-check-input" name="telegram_protect_content" type="checkbox" value="1" {{ old('telegram_protect_content', $options['telegram_protect_content'] ?? config('telegram.protect_content', true)) ? 'checked' : '' }}>
                                <span class="form-check-label fw-semibold text-muted">منع التوجيه والحفظ من المحادثة</span>
                            </label>
                            <div class="form-text">يمرَّر <code>protect_content</code> لرسائل البوت والفيديو.</div>
                        </div>
                        <div class="col-md-3 fv-row mb-3">
                            <label class="form-check form-switch form-check-custom form-check-solid">
                                <input class="form-check-input" name="telegram_allow_download" type="checkbox" value="1" {{ old('telegram_allow_download', $options['telegram_allow_download'] ?? config('telegram.allow_download', false)) ? 'checked' : '' }}>
                                <span class="form-check-label fw-semibold text-muted">السماح بالتحميل من تيليجرام</span>
                            </label>
                            <div class="form-text">لا يمنع تصوير الشاشة أو أدوات النظام. يعمل مع خيار التحميل على المرفق نفسه.</div>
                        </div>
                    </div>
                </div>

                <!-- Language Tabs -->
                @foreach (['ar', 'en'] as $locale)
                    @php
                        $translation = $info ? $info->translations->where('locale', $locale)->first() : null;
                    @endphp
                    <div class="tab-pane fade" id="kt_tab_pane_{{ $locale }}" role="tabpanel">
                        <div class="row mb-5">
                            <div class="col-md-12 fv-row mb-5">
                                <label class="fs-5 fw-semibold mb-2">{{ \App\Helpers\translate('seo_title') }} ({{ strtoupper($locale) }})</label>
                                <input type="text" class="form-control form-control-solid" name="{{ $locale }}[seo_title]" value="{{ old("{$locale}.seo_title", $translation->seo_title ?? '') }}">
                            </div>

                            <div class="col-md-12 fv-row mb-5">
                                <label class="fs-5 fw-semibold mb-2">{{ \App\Helpers\translate('seo_description') }} ({{ strtoupper($locale) }})</label>
                                <textarea class="form-control form-control-solid" name="{{ $locale }}[seo_description]" rows="3">{{ old("{$locale}.seo_description", $translation->seo_description ?? '') }}</textarea>
                            </div>

                            <div class="col-md-12 fv-row mb-5">
                                <label class="fs-5 fw-semibold mb-2">{{ \App\Helpers\translate('site_address') }} ({{ strtoupper($locale) }})</label>
                                <input type="text" class="form-control form-control-solid" name="{{ $locale }}[site_address]" value="{{ old("{$locale}.site_address", $translation->site_address ?? '') }}">
                            </div>

                            <div class="col-12 mb-3 mt-5">
                                <h4 class="text-primary">{{ \App\Helpers\translate('maintenance_settings') }} ({{ strtoupper($locale) }})</h4>
                                <hr>
                            </div>

                            <div class="col-md-12 fv-row mb-5">
                                <label class="fs-5 fw-semibold mb-2">{{ \App\Helpers\translate('maintenance_title') }}</label>
                                <input type="text" class="form-control form-control-solid" name="{{ $locale }}[maintenance_title]" value="{{ old("{$locale}.maintenance_title", $translation->maintenance_title ?? '') }}">
                            </div>

                            <div class="col-12 fv-row mb-5">
                                <label class="fs-6 fw-semibold mb-2">{{ \App\Helpers\translate('maintenance_message') }}</label>
                                @include('admin.includes.tinymce-editor', [
                                    'name' => "{$locale}[maintenance_message]",
                                    'value' => old("{$locale}.maintenance_message", $translation->maintenance_message ?? ''),
                                    'height' => 300
                                ])
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="text-center pt-5">
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-save me-2"></i> {{ \App\Helpers\translate('save') }}
                </button>
            </div>
        </form>
    </div>
</div>
@stop
