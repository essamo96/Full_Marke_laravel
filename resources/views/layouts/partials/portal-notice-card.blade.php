{{-- One circular card. Expects: $item (Announcement), $i (index), $policy (bool). --}}
@php
  $cat = [
    'notice' => ['تنبيه', 'Notice'],
    'announcement' => ['إعلان', 'Announcement'],
    'policy' => ['سياسة', 'Policy'],
  ][$item->category] ?? ['تنبيه', 'Notice'];
  $titleEn = $item->title_en ?: $item->title_ar;
  $bodyEn = $item->body_en ?: $item->body_ar;
@endphp
<{{ $policy ? 'li' : 'article' }} class="an-card an-tone-{{ $item->tone }} {{ $policy ? 'an-card--policy' : '' }}"
     style="--i: {{ $i }}" data-seen-key="{{ $item->seen_key }}" @if($item->is_pinned) data-pinned @endif>
  <span class="an-card__icon"><i class="{{ $item->icon_class }}" aria-hidden="true"></i></span>
  <div class="an-card__main">
    <div class="an-card__meta">
      <span class="an-chip" data-en="{{ $cat[1] }}" data-ar="{{ $cat[0] }}">{{ $cat[0] }}</span>
      @if($item->is_pinned)<i class="fa-solid fa-thumbtack an-pin" title="مثبّت" aria-label="مثبّت"></i>@endif
      <span class="an-new" data-new-chip hidden data-en="New" data-ar="جديد">جديد</span>
      @unless($policy)
        @php($justNow = $item->created_at && abs($item->created_at->diffInSeconds(now())) < 60)
        <time datetime="{{ $item->created_at?->toIso8601String() }}"
              data-en="{{ $justNow ? 'Just now' : $item->created_at?->locale('en')->diffForHumans() }}"
              data-ar="{{ $justNow ? 'الآن' : $item->created_at?->locale('ar')->diffForHumans() }}">{{ $justNow ? 'الآن' : $item->created_at?->locale('ar')->diffForHumans() }}</time>
      @endunless
    </div>
    <h3 class="an-card__title" data-en="{{ $titleEn }}" data-ar="{{ $item->title_ar }}">{{ $item->title_ar }}</h3>
    @if($item->body_ar)
      <p class="an-card__text" data-en="{{ $bodyEn }}" data-ar="{{ $item->body_ar }}">{{ $item->body_ar }}</p>
    @endif
  </div>
</{{ $policy ? 'li' : 'article' }}>
