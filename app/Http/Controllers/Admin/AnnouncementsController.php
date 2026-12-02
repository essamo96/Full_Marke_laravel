<?php

namespace App\Http\Controllers\Admin;

use App\Models\Announcement;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

/**
 * Circulars & usage policies shown in the student/teacher portals and on the
 * student registration page.
 */
class AnnouncementsController extends AdminController
{
    protected string $path = 'announcements';

    public function __construct()
    {
        parent::__construct();
        parent::$data['active_menu'] = $this->path;
    }

    public function getIndex()
    {
        return view('admin.'.$this->path.'.view', parent::$data);
    }

    public function getList(Request $request)
    {
        $query = Announcement::query();

        if ($request->filled('name')) {
            $term = '%'.$request->get('name').'%';
            $query->where(fn ($q) => $q->where('title_ar', 'like', $term)->orWhere('title_en', 'like', $term));
        }
        foreach (['status', 'category', 'audience'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->get($filter));
            }
        }

        return DataTables::of($query->orderByDesc('is_pinned')->orderBy('sort')->orderByDesc('id'))
            ->addColumn('title', fn ($row) => view('admin.'.$this->path.'.parts.title', ['row' => $row])->render())
            ->addColumn('category_label', fn ($row) => view('admin.'.$this->path.'.parts.category', ['row' => $row])->render())
            ->addColumn('audience_label', fn ($row) => __('app.announcement_audience_'.$row->audience))
            ->editColumn('status', fn ($row) => view('admin.'.$this->path.'.parts.status', [
                'id' => $row->id, 'status' => $row->status, 'active_menu' => $this->path,
            ])->render())
            ->addColumn('actions', fn ($row) => view('admin.'.$this->path.'.parts.actions', [
                'id' => $row->id, 'active_menu' => $this->path,
            ])->render())
            ->rawColumns(['title', 'category_label', 'status', 'actions'])
            ->addIndexColumn()
            ->make(true);
    }

    public function getAdd()
    {
        parent::$data['info'] = null;

        return view('admin.'.$this->path.'.add', parent::$data);
    }

    public function postAdd(Request $request)
    {
        Announcement::create($this->validated($request));

        $request->session()->flash('success', __('app.insert_success'));

        return redirect(route($this->path.'.view'));
    }

    public function getEdit(Request $request, $id)
    {
        $record = $this->findOrRedirect($request, $id);
        if (! $record instanceof Announcement) {
            return $record;
        }

        parent::$data['info'] = $record;

        return view('admin.'.$this->path.'.add', parent::$data);
    }

    public function postEdit(Request $request, $id)
    {
        $record = $this->findOrRedirect($request, $id);
        if (! $record instanceof Announcement) {
            return $record;
        }

        $record->update($this->validated($request));

        $request->session()->flash('success', __('app.update_success'));

        return redirect(route($this->path.'.view'));
    }

    public function postStatus(Request $request)
    {
        $record = $this->findForAjax($request->get('id'));
        if (! $record) {
            return response()->json(['status' => 'error', 'message' => __('app.execution_error')]);
        }

        $record->update(['status' => ! $record->status]);

        return response()->json([
            'status' => 'success',
            'message' => $record->status ? __('app.activation_success') : __('app.disable_success'),
            'type' => $record->status ? 'yes' : 'no',
        ]);
    }

    public function postDelete(Request $request)
    {
        $record = $this->findForAjax($request->input('id'));
        if (! $record) {
            return response()->json(['status' => 'error', 'message' => __('app.not_found')]);
        }

        $record->delete();

        return response()->json(['status' => 'success', 'message' => __('app.delete_success')]);
    }

    /* ── Helpers ─────────────────────────────────────────────────────────── */

    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'title_ar' => 'required|string|max:255',
            'title_en' => 'nullable|string|max:255',
            'body_ar' => 'nullable|string|max:5000',
            'body_en' => 'nullable|string|max:5000',
            'category' => ['required', Rule::in(Announcement::CATEGORIES)],
            'tone' => ['required', Rule::in(Announcement::TONES)],
            'audience' => ['required', Rule::in(Announcement::AUDIENCES)],
            'icon' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9\- ]+$/'],
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'sort' => 'nullable|integer|min:0|max:9999',
        ]);

        $data['sort'] = (int) ($data['sort'] ?? 0);
        $data['status'] = $request->boolean('status');
        $data['is_pinned'] = $request->boolean('is_pinned');
        $data['show_on_register'] = $request->boolean('show_on_register');

        return $data;
    }

    protected function findOrRedirect(Request $request, $id)
    {
        try {
            return Announcement::findOrFail(Crypt::decrypt($id));
        } catch (DecryptException|\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $request->session()->flash('danger', __('app.not_found'));

            return redirect(route($this->path.'.view'));
        }
    }

    protected function findForAjax($encrypted): ?Announcement
    {
        try {
            return Announcement::find(Crypt::decrypt($encrypted));
        } catch (DecryptException $e) {
            return null;
        }
    }
}
