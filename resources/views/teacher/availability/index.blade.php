@extends('layouts.teacher')

@section('title', 'My Available Times | FULL MARK ACADEMY')
@section('page_title_en', 'My Available Times')
@section('page_title_ar', 'أوقاتي المتاحة')

@php
  use App\Services\TeacherSchedulePlanner as Planner;
@endphp

@section('content')

  <div class="sched-header">
    <div>
      <h1 class="sched-title" data-en="My Available Times" data-ar="أوقاتي المتاحة">أوقاتي المتاحة</h1>
      <p class="sched-subtitle">
        حدّد الأوقات المتاحة والمشغولة خلال الأسبوع ضمن دوام الأكاديمية
        <strong>{{ Planner::label(Planner::DAY_START) }} – {{ Planner::label(Planner::DAY_END) }}</strong>.
        تظهر للإدارة مباشرة لترتيب محاضرات مدتها ساعتان دون تعارض.
      </p>
    </div>

    <div class="sched-summary">
      <div class="sched-summary__item">
        <span class="sched-summary__value" id="avSumHours">0</span>
        <span class="sched-summary__label">ساعة متاحة أسبوعياً</span>
      </div>
      <div class="sched-summary__item">
        <span class="sched-summary__value" id="avSumBlocks">0</span>
        <span class="sched-summary__label">محاضرة (ساعتان) ممكنة</span>
      </div>
      <div class="sched-summary__item">
        <span class="sched-summary__value">{{ collect($plan)->sum(fn ($d) => count($d['lectures'])) }}</span>
        <span class="sched-summary__label">محاضراتك الحالية</span>
      </div>
    </div>
  </div>

  <div class="av-card">
    <div class="av-toolbar">
      <div class="av-modes" role="radiogroup" aria-label="وضع التحديد">
        <button type="button" class="av-mode is-active" data-mode="1" role="radio" aria-checked="true">
          <span class="av-swatch av-swatch--available"></span> تحديد كـ <strong>متاح</strong>
        </button>
        <button type="button" class="av-mode" data-mode="0" role="radio" aria-checked="false">
          <span class="av-swatch av-swatch--busy"></span> تحديد كـ <strong>مشغول</strong>
        </button>
      </div>

      <div class="av-actions">
        <button type="button" class="av-btn" data-week="1"><i class="bi bi-check2-all"></i> الأسبوع كله متاح</button>
        <button type="button" class="av-btn" data-week="0"><i class="bi bi-slash-circle"></i> الأسبوع كله مشغول</button>
        <button type="button" class="av-btn" data-week="reset"><i class="bi bi-arrow-counterclockwise"></i> التراجع عن التعديلات</button>
      </div>
    </div>

    <p class="av-hint"><i class="bi bi-hand-index-thumb"></i> اضغط على خانة أو اسحب فوق عدة خانات لتلوينها حسب الوضع المختار. كل خانة = نصف ساعة.</p>

    <div class="av-scroll">
      <div class="av-grid" id="avGrid" style="--av-cells: {{ count($times) }};">
        <div class="av-corner">اليوم</div>
        @foreach($times as $i => $time)
          @if(str_ends_with($time, ':00'))
            <div class="av-hour" style="grid-column: span {{ $i + 1 < count($times) ? 2 : 1 }};">{{ Planner::label($time) }}</div>
          @elseif($i === 0)
            <div class="av-hour"></div>
          @endif
        @endforeach
        <div class="av-corner av-corner--end">الملخص</div>

        @foreach($days as $day)
          <div class="av-day" data-day="{{ $day }}">
            <span class="av-day__name">{{ $plan[$day]['label'] }}</span>
            <span class="av-day__tools">
              <button type="button" title="اليوم كله متاح" data-day-set="1" data-day="{{ $day }}"><i class="bi bi-check-lg"></i></button>
              <button type="button" title="اليوم كله مشغول" data-day-set="0" data-day="{{ $day }}"><i class="bi bi-x-lg"></i></button>
              <button type="button" title="نسخ هذا اليوم لكل الأيام" data-day-copy="{{ $day }}"><i class="bi bi-files"></i></button>
              <button type="button" title="مسح (غير محدد)" data-day-clear="{{ $day }}"><i class="bi bi-eraser"></i></button>
            </span>
          </div>
          @foreach($times as $i => $time)
            @php $cell = $plan[$day]['cells'][$i]; @endphp
            <button type="button"
                    class="av-cell"
                    data-day="{{ $day }}" data-i="{{ $i }}"
                    @if($cell['state'] === Planner::LECTURE) data-lecture="{{ $cell['group'] }}" @endif
                    title="{{ $plan[$day]['label'] }} {{ Planner::label($time) }}{{ $cell['state'] === Planner::LECTURE ? ' — محاضرة: '.$cell['group'] : '' }}"
                    aria-label="{{ $plan[$day]['label'] }} {{ Planner::label($time) }}"></button>
          @endforeach
          <div class="av-total" data-total="{{ $day }}"></div>
        @endforeach
      </div>
    </div>

    <div class="av-legend">
      <span><span class="av-swatch av-swatch--available"></span> متاح</span>
      <span><span class="av-swatch av-swatch--busy"></span> مشغول</span>
      <span><span class="av-swatch av-swatch--lecture"></span> محاضرة قائمة (لا يمكن تعديلها من هنا)</span>
      <span><span class="av-swatch av-swatch--unset"></span> غير محدد بعد</span>
    </div>
  </div>

  @if(collect($plan)->contains(fn ($d) => count($d['lectures'])))
    <h2 class="sched-section-title">محاضراتك الحالية</h2>
    <div class="av-lectures">
      @foreach($plan as $d)
        @foreach($d['lectures'] as $lecture)
          <div class="av-lecture">
            <span class="av-lecture__day">{{ $d['label'] }}</span>
            <span class="av-lecture__name">{{ $lecture['name'] }}</span>
            <span class="av-lecture__time">{{ $lecture['label'] }}</span>
            @if($lecture['not_started'])<span class="av-pill av-pill--muted">لم تبدأ بعد</span>@endif
          </div>
        @endforeach
      @endforeach
    </div>
  @endif

  <div class="av-savebar" id="avSaveBar">
    <span class="av-savebar__status" id="avStatus">
      @if($updatedAt)
        آخر حفظ: {{ \Carbon\Carbon::parse($updatedAt)->diffForHumans() }}
      @else
        لم تحفظ أوقاتك بعد — لن تظهر للإدارة كأوقات متاحة حتى تحفظها.
      @endif
    </span>
    <button type="button" class="btn btn-luxury px-4" id="avSaveBtn">
      <i class="bi bi-save me-1"></i> حفظ الأوقات
    </button>
  </div>

@endsection

@push('styles')
  @include('partials.schedule.page-styles')
  <style>
    .av-card {
      background: var(--card-bg);
      border: 1px solid var(--separator-color);
      border-radius: 18px;
      padding: 18px;
    }
    .av-toolbar { display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; align-items: center; }
    .av-modes { display: inline-flex; padding: 4px; border-radius: 12px; background: var(--bg-secondary); border: 1px solid var(--separator-color); }
    .av-mode {
      border: 0; background: transparent; color: var(--text-secondary);
      padding: 8px 14px; border-radius: 9px; font-size: .85rem; display: inline-flex; align-items: center; gap: 8px;
    }
    .av-mode.is-active { background: var(--card-bg); color: var(--text-primary); box-shadow: var(--shadow-sm); }
    .av-actions { display: flex; flex-wrap: wrap; gap: 8px; }
    .av-btn {
      border: 1px solid var(--separator-color); background: var(--bg-secondary); color: var(--text-primary);
      padding: 7px 12px; border-radius: 10px; font-size: .8rem;
    }
    .av-btn:hover { border-color: var(--accent-color); }
    .av-hint { margin: 14px 0 10px; font-size: .8rem; color: var(--text-muted); }

    .av-scroll { overflow-x: auto; padding-bottom: 6px; -webkit-overflow-scrolling: touch; }
    .av-grid {
      display: grid;
      grid-template-columns: 128px repeat(var(--av-cells), minmax(30px, 1fr)) 150px;
      gap: 3px;
      min-width: 900px;
      user-select: none;
      touch-action: none;
    }
    .av-corner, .av-hour { font-size: .7rem; color: var(--text-muted); padding: 4px 2px; text-align: center; white-space: nowrap; }
    .av-hour { text-align: start; border-inline-start: 1px solid var(--separator-color); padding-inline-start: 4px; }
    .av-day {
      display: flex; align-items: center; justify-content: space-between; gap: 6px;
      padding: 0 8px; border-radius: 10px; background: var(--bg-secondary); min-height: 44px;
    }
    .av-day__name { font-weight: 700; font-size: .85rem; color: var(--text-primary); }
    .av-day__tools { display: inline-flex; gap: 2px; opacity: .55; transition: opacity .15s; }
    .av-day:hover .av-day__tools, .av-day:focus-within .av-day__tools { opacity: 1; }
    .av-day__tools button { border: 0; background: transparent; color: var(--text-secondary); padding: 2px 3px; font-size: .78rem; line-height: 1; }
    .av-day__tools button:hover { color: var(--accent-color); }

    .av-cell {
      border: 0; border-radius: 6px; min-height: 44px; cursor: pointer; padding: 0;
      background: var(--av-unset); transition: transform .08s ease, filter .15s ease;
    }
    .av-cell:hover { filter: brightness(1.15); }
    .av-cell:focus-visible { outline: 2px solid var(--accent-color); outline-offset: 1px; }
    .av-cell[data-state="available"] { background: var(--av-available); }
    .av-cell[data-state="busy"] { background: var(--av-busy); }
    .av-cell[data-lecture] {
      cursor: not-allowed;
      background: repeating-linear-gradient(135deg, var(--av-lecture) 0 6px, color-mix(in srgb, var(--av-lecture) 75%, #000) 6px 12px);
    }

    .av-total { font-size: .72rem; color: var(--text-secondary); display: flex; flex-direction: column; justify-content: center; padding-inline-start: 6px; line-height: 1.35; }
    .av-total strong { color: var(--text-primary); }

    :root {
      --av-available: #10b981;
      --av-busy: #ef4444;
      --av-lecture: #b91c1c;
      --av-unset: color-mix(in srgb, var(--text-muted) 22%, transparent);
    }

    .av-legend { display: flex; flex-wrap: wrap; gap: 16px; margin-top: 14px; font-size: .78rem; color: var(--text-secondary); }
    .av-legend > span { display: inline-flex; align-items: center; gap: 6px; }
    .av-swatch { display: inline-block; width: 14px; height: 14px; border-radius: 4px; flex-shrink: 0; }
    .av-swatch--available { background: var(--av-available); }
    .av-swatch--busy { background: var(--av-busy); }
    .av-swatch--lecture { background: repeating-linear-gradient(135deg, var(--av-lecture) 0 3px, color-mix(in srgb, var(--av-lecture) 70%, #000) 3px 6px); }
    .av-swatch--unset { background: var(--av-unset); }

    .av-lectures { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 10px; }
    .av-lecture {
      display: flex; flex-wrap: wrap; align-items: center; gap: 8px;
      padding: 12px 14px; border-radius: 14px; background: var(--card-bg); border: 1px solid var(--separator-color);
      border-inline-start: 4px solid var(--av-lecture);
    }
    .av-lecture__day { font-weight: 800; color: var(--text-primary); font-size: .85rem; }
    .av-lecture__name { color: var(--text-secondary); font-size: .82rem; flex: 1; }
    .av-lecture__time { color: var(--text-muted); font-size: .78rem; }
    .av-pill { font-size: .68rem; border-radius: 999px; padding: 2px 8px; }
    .av-pill--muted { background: color-mix(in srgb, #f59e0b 20%, transparent); color: #f59e0b; }

    .av-savebar {
      position: sticky; bottom: 12px; z-index: 5; margin-top: 18px;
      display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;
      padding: 12px 16px; border-radius: 16px;
      background: var(--glass-bg); backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
      border: 1px solid var(--separator-color); box-shadow: var(--shadow-md);
    }
    .av-savebar__status { font-size: .82rem; color: var(--text-secondary); }
    .av-savebar.is-dirty { border-color: #f59e0b; }
    .av-savebar.is-dirty .av-savebar__status { color: #f59e0b; }
  </style>
@endpush

@push('scripts')
<script>
  (function () {
    const DAYS = @json($days);
    const CELLS = {{ count($times) }};
    const LECTURE_CELLS = {{ Planner::lectureCells() }};
    const initial = @json($grid);
    let grid = JSON.parse(JSON.stringify(initial));
    let mode = true;
    let dirty = false;
    let painting = false;

    const cellsOf = (day) => document.querySelectorAll(`.av-cell[data-day="${day}"]`);
    const isLecture = (el) => el.hasAttribute('data-lecture');

    function free(day) {
      return Array.from(cellsOf(day)).map((el, i) => !isLecture(el) && grid[day][i] === true);
    }

    // Same packing as TeacherSchedulePlanner::suggestedSlots — how many
    // back-to-back 2-hour lectures still fit.
    function blocks(f) {
      let n = 0, i = 0;
      while (i <= f.length - LECTURE_CELLS) {
        if (f.slice(i, i + LECTURE_CELLS).every(Boolean)) { n++; i += LECTURE_CELLS; } else { i++; }
      }
      return n;
    }

    function render() {
      let hours = 0, total = 0;
      DAYS.forEach((day) => {
        const isSet = grid[day].some((v) => v !== null);
        cellsOf(day).forEach((el, i) => {
          const v = grid[day][i];
          el.dataset.state = v === null ? 'unset' : (v ? 'available' : 'busy');
        });
        const f = free(day);
        const freeHours = f.filter(Boolean).length / 2;
        const b = blocks(f);
        hours += freeHours; total += b;
        document.querySelector(`[data-total="${day}"]`).innerHTML = isSet
          ? `<span><strong>${freeHours}</strong> ساعة متاحة</span><span><strong>${b}</strong> محاضرة ممكنة</span>`
          : '<span>غير محدد</span>';
      });
      document.getElementById('avSumHours').textContent = hours;
      document.getElementById('avSumBlocks').textContent = total;
    }

    function setDirty(v) {
      dirty = v;
      document.getElementById('avSaveBar').classList.toggle('is-dirty', v);
      if (v) document.getElementById('avStatus').textContent = 'لديك تعديلات غير محفوظة';
    }

    function paint(el) {
      if (!el || !el.classList.contains('av-cell') || isLecture(el)) return;
      const day = el.dataset.day, i = +el.dataset.i;
      // First touch on a day that was never filled in: the rest of the day becomes busy.
      if (grid[day].every((v) => v === null)) grid[day] = grid[day].map(() => false);
      if (grid[day][i] === mode) return;
      grid[day][i] = mode;
      setDirty(true);
      render();
    }

    const gridEl = document.getElementById('avGrid');
    gridEl.addEventListener('pointerdown', (e) => {
      const el = e.target.closest('.av-cell');
      if (!el) return;
      e.preventDefault();
      painting = true;
      paint(el);
    });
    gridEl.addEventListener('pointermove', (e) => {
      if (!painting) return;
      paint(document.elementFromPoint(e.clientX, e.clientY)?.closest('.av-cell'));
    });
    window.addEventListener('pointerup', () => { painting = false; });
    gridEl.addEventListener('keydown', (e) => {
      if ((e.key === 'Enter' || e.key === ' ') && e.target.classList.contains('av-cell')) { e.preventDefault(); paint(e.target); }
    });

    document.querySelectorAll('.av-mode').forEach((btn) => btn.addEventListener('click', () => {
      mode = btn.dataset.mode === '1';
      document.querySelectorAll('.av-mode').forEach((b) => {
        b.classList.toggle('is-active', b === btn);
        b.setAttribute('aria-checked', b === btn ? 'true' : 'false');
      });
    }));

    document.addEventListener('click', (e) => {
      const set = e.target.closest('[data-day-set]');
      const copy = e.target.closest('[data-day-copy]');
      const clear = e.target.closest('[data-day-clear]');
      const week = e.target.closest('[data-week]');
      if (set) { grid[set.dataset.day] = Array(CELLS).fill(set.dataset.daySet === '1'); }
      else if (copy) {
        const src = grid[copy.dataset.dayCopy];
        if (src.every((v) => v === null)) return;
        DAYS.forEach((d) => { grid[d] = src.slice(); });
      }
      else if (clear) { grid[clear.dataset.dayClear] = Array(CELLS).fill(null); }
      else if (week) {
        if (week.dataset.week === 'reset') { grid = JSON.parse(JSON.stringify(initial)); render(); setDirty(false); return; }
        DAYS.forEach((d) => { grid[d] = Array(CELLS).fill(week.dataset.week === '1'); });
      }
      else return;
      setDirty(true);
      render();
    });

    window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

    document.getElementById('avSaveBtn').addEventListener('click', async function () {
      const btn = this;
      // Days still entirely "not filled in" are left out and stay unset.
      const payload = {};
      DAYS.forEach((d) => { if (grid[d].some((v) => v !== null)) payload[d] = grid[d].map((v) => v === true); });

      btn.disabled = true;
      try {
        const res = await fetch(@json(route('teacher.availability.update')), {
          method: 'POST',
          headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept': 'application/json',
            'Content-Type': 'application/json',
          },
          body: JSON.stringify({ grid: JSON.stringify(payload) }),
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(json.message || 'تعذر الحفظ');
        DAYS.forEach((d) => { if (!payload[d]) grid[d] = Array(CELLS).fill(null); else grid[d] = payload[d]; });
        Object.keys(initial).forEach((d) => { initial[d] = grid[d].slice(); });
        setDirty(false);
        render();
        document.getElementById('avStatus').textContent = json.message || 'تم الحفظ';
      } catch (err) {
        document.getElementById('avStatus').textContent = err.message;
      } finally {
        btn.disabled = false;
      }
    });

    render();
  })();
</script>
@endpush
