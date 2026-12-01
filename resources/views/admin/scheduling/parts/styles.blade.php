{{-- Styles of the teacher scheduling grids (public/assets/js/teacher-scheduling.js). --}}
<style>
    :root {
        --ts-green: #17c653;
        --ts-green-soft: rgba(23, 198, 83, .22);
        --ts-red: #f8285a;
        --ts-red-soft: rgba(248, 40, 90, .16);
        --ts-unset: var(--bs-gray-200);
    }
    .ts-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; padding-bottom: 4px; }
    .ts-board { min-width: 920px; display: flex; flex-direction: column; gap: 4px; }
    .ts-row { display: grid; grid-template-columns: 150px 1fr 190px; gap: 8px; align-items: stretch; }
    .ts-row.is-today .ts-label { box-shadow: inset 3px 0 0 var(--bs-primary); }
    .ts-label {
        display: flex; flex-direction: column; justify-content: center; gap: 1px;
        padding: 4px 10px; border-radius: 8px; background: var(--bs-gray-100); font-size: .85rem; min-width: 0;
    }
    .ts-label--teacher { flex-direction: row; align-items: center; gap: 8px; justify-content: flex-start; }
    .ts-track { display: grid; grid-template-columns: repeat(var(--ts-cells), minmax(0, 1fr)); grid-auto-rows: 38px; gap: 2px; position: relative; }
    .ts-row--head .ts-track { grid-auto-rows: auto; }
    .ts-hour { font-size: .7rem; color: var(--bs-gray-600); white-space: nowrap; border-inline-start: 1px solid var(--bs-gray-300); padding-inline-start: 4px; }
    .ts-side { display: flex; flex-wrap: wrap; gap: 4px; align-items: center; align-content: center; }

    .ts-cell { grid-row: 1; border-radius: 4px; background: var(--ts-unset); }
    .ts-cell.ts-available { background: var(--ts-green-soft); }
    .ts-cell.ts-busy { background: repeating-linear-gradient(135deg, var(--ts-red-soft) 0 5px, transparent 5px 10px); outline: 1px solid var(--ts-red-soft); outline-offset: -1px; }
    .ts-cell.ts-lecture { background: var(--ts-red); }
    .ts-cell.ts-can-start { cursor: pointer; }
    .ts-cell.ts-preview { background: var(--ts-green); box-shadow: 0 0 0 2px var(--ts-green) inset; }

    .ts-lecture, .ts-suggest {
        grid-row: 1; z-index: 1; border-radius: 6px; display: flex; align-items: center; justify-content: center; gap: 4px;
        font-size: .72rem; font-weight: 700; color: #fff; overflow: hidden; white-space: nowrap; padding: 0 6px; min-width: 0;
    }
    .ts-lecture { background: var(--ts-red); box-shadow: 0 2px 6px rgba(248, 40, 90, .35); }
    .ts-lecture span, .ts-suggest span { overflow: hidden; text-overflow: ellipsis; }
    .ts-lecture.is-clash { background: repeating-linear-gradient(135deg, var(--ts-red) 0 8px, #a3002f 8px 16px); }
    .ts-suggest { border: 0; background: var(--ts-green); cursor: pointer; box-shadow: 0 2px 6px rgba(23, 198, 83, .35); transition: transform .12s ease, box-shadow .12s ease; margin: 3px 2px; }
    .ts-suggest:hover, .ts-suggest:focus-visible { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(23, 198, 83, .5); outline: none; }

    .ts-chip {
        border: 1px solid var(--ts-green); background: var(--ts-green-soft); color: var(--bs-gray-900);
        font-size: .7rem; font-weight: 600; border-radius: 999px; padding: 2px 8px; white-space: nowrap;
    }
    .ts-chip:hover { background: var(--ts-green); color: #fff; }
    .ts-none { font-size: .72rem; color: var(--bs-gray-500); }

    .ts-row--heat .ts-track { grid-auto-rows: 30px; }
    .ts-heat {
        grid-row: 1; border-radius: 4px; display: flex; align-items: center; justify-content: center;
        font-size: .72rem; font-weight: 700; color: var(--bs-gray-900);
        background: rgba(23, 198, 83, var(--a));
    }
    .ts-heat.is-best { outline: 2px solid var(--ts-green); outline-offset: -2px; }

    .ts-legend { display: flex; flex-wrap: wrap; gap: 14px; font-size: .78rem; color: var(--bs-gray-700); margin-bottom: 14px; }
    .ts-legend > span { display: inline-flex; align-items: center; gap: 6px; }
    .ts-sw { display: inline-block; width: 14px; height: 14px; border-radius: 4px; }
    .ts-sw.ts-available { background: var(--ts-green-soft); }
    .ts-sw.ts-sw-suggest { background: var(--ts-green); }
    .ts-sw.ts-lecture-sw { background: var(--ts-red); }
    .ts-sw.ts-busy { background: repeating-linear-gradient(135deg, var(--ts-red-soft) 0 3px, transparent 3px 6px); outline: 1px solid var(--ts-red-soft); }
    .ts-sw.ts-unset { background: var(--ts-unset); }

    .ts-stat { font-size: .75rem; border-radius: 8px; padding: 4px 10px; }
    .ts-stat--green { background: var(--ts-green-soft); color: var(--bs-gray-900); }
    .ts-stat--red { background: var(--ts-red-soft); color: var(--bs-gray-900); }
    .ts-empty { text-align: center; padding: 48px 12px; color: var(--bs-gray-600); display: flex; flex-direction: column; align-items: center; }

    /* Side panel of the group form: above Metronic's fixed app header (z-index 1050),
       which otherwise covers the panel's title and close button. */
    #ts_panel { z-index: 1060; }
    body:has(#ts_panel.show, #ts_panel.showing) .offcanvas-backdrop { z-index: 1055; }

    /* Side panel of the group form: narrower rows. */
    .ts-compact .ts-board { min-width: 0; }
    .ts-compact .ts-row { grid-template-columns: 84px 1fr; }
    .ts-compact .ts-side { display: none; }
    .ts-compact .ts-legend { font-size: .72rem; gap: 8px; }
    .ts-compact .ts-teacher > .card-header { display: none; }
    .ts-compact .ts-teacher { border: 0 !important; box-shadow: none; }
    .ts-compact .ts-teacher > .card-body { padding: 0 !important; }
    .ts-compact .ts-suggest i { display: none; }
    .ts-compact .ts-hour { font-size: .6rem; }
</style>
