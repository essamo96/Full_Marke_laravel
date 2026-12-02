@php
  $catColor = ['policy' => 'danger', 'notice' => 'warning', 'announcement' => 'info'][$row->category] ?? 'secondary';
@endphp
<span class="badge badge-light-{{ $catColor }} fs-7 fw-bold">@lang('app.announcement_category_' . $row->category)</span>
