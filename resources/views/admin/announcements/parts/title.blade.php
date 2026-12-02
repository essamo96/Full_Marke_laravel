@php
  $toneColor = ['info' => 'primary', 'success' => 'success', 'warning' => 'warning', 'danger' => 'danger'][$row->tone] ?? 'primary';
@endphp
<div class="d-flex align-items-center gap-3">
  <span class="symbol symbol-40px flex-shrink-0">
    <span class="symbol-label bg-light-{{ $toneColor }} text-{{ $toneColor }} fs-4">
      <i class="{{ $row->icon_class }}"></i>
    </span>
  </span>
  <div class="d-flex flex-column min-w-0">
    <span class="fw-bold text-gray-800 text-truncate" style="max-width: 420px;">
      @if($row->is_pinned)<i class="bi bi-pin-angle-fill text-warning me-1"></i>@endif{{ $row->title_ar }}
    </span>
    <span class="text-muted fs-7">
      @lang('app.announcement_tone_' . $row->tone)
      @if($row->show_on_register) · <i class="bi bi-person-plus-fill text-info"></i> @lang('app.announcement_show_on_register') @endif
      @if($row->starts_at || $row->ends_at)
        · <i class="bi bi-calendar-range"></i>
        {{ $row->starts_at?->format('Y-m-d') ?? '…' }} → {{ $row->ends_at?->format('Y-m-d') ?? '…' }}
      @endif
    </span>
  </div>
</div>
