<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\TeacherRequest;
use App\Models\Branch;
use App\Models\Group;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Yajra\DataTables\Facades\DataTables;

class TeachersController extends AdminController
{
    protected $path;

    public function __construct()
    {
        parent::__construct();
        self::$data['active_menu'] = 'teachers';
        $this->path = 'teachers';
    }

    public function getIndex()
    {
        return view('admin.teachers.view', self::$data + [
            'groups' => Group::with('subject')->orderBy('name')->get(),
            'subjects' => Subject::orderBy('sort_order')->get()]);
    }

    public function getList(Request $request)
    {
        $search = $request->get('generalSearch') ?? $request->get('search_value');
        $status = $request->get('status');

        $query = Teacher::withCount('subjects')->latest();

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        if ($request->filled('group_id')) {
            $query->whereHas('groups', fn ($q) => $q->where('groups.id', $request->get('group_id')));
        }

        if ($request->filled('subject_id')) {
            $query->whereHas('subjects', fn ($q) => $q->where('subjects.id', $request->get('subject_id')));
        }

        $datatable = DataTables::of($query);
        
        $datatable->addColumn('photo', function ($row) {
            return view('admin.teachers.parts.photo', ['teacher' => $row])->render();
        });

        $datatable->editColumn('status', function ($row) {
            return view('admin.teachers.parts.status', ['teacher' => $row])->render();
        });

        $datatable->addColumn('actions', function ($row) {
            return view('admin.teachers.parts.actions', ['teacher' => $row])->render();
        });

        $datatable->escapeColumns(['*']);
        return $datatable->addIndexColumn()->make(true);
    }

    public function getAdd()
    {
        return view('admin.teachers.add', self::$data + [
            'info' => null,
            'subjects' => Subject::active()->orderBy('sort_order')->get(),
            'branches' => Branch::active()->orderBy('name_ar')->get()]);
    }

    public function postAdd(TeacherRequest $request)
    {
        $teacher = Teacher::create($request->safe()->except(['subject_ids', 'branch_ids', 'password', 'specialty', 'bio']) + [
            'password' => Hash::make($request->password),
            'status' => $request->boolean('status', true)]);

        $teacher->subjects()->sync($request->input('subject_ids', []));
        $teacher->branches()->sync($request->input('branch_ids', []));

        return redirect()->route('teachers.view')->with('success', __('app.insert_success'));
    }

    public function getEdit(Request $request, $id)
    {
        try {
            $teacher = Teacher::with('subjects', 'branches')->findOrFail(Crypt::decrypt($id));
        } catch (\Exception $e) {
            return redirect()->route('teachers.view')->with('danger', __('app.not_found'));
        }

        return view('admin.teachers.add', self::$data + [
            'info' => $teacher,
            'subjects' => Subject::active()->orderBy('sort_order')->get(),
            'branches' => Branch::active()->orderBy('name_ar')->get()]);
    }

    public function postEdit(TeacherRequest $request, $id)
    {
        try {
            $teacher = Teacher::findOrFail(Crypt::decrypt($id));
        } catch (\Exception $e) {
            return redirect()->route('teachers.view')->with('danger', __('app.not_found'));
        }

        $data = $request->safe()->except(['photo', 'subject_ids', 'branch_ids', 'password', 'specialty', 'bio']) + [
            'status' => $request->boolean('status', true)];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $data['photo'] = $request->filled('photo') ? $request->get('photo') : $teacher->photo;

        $teacher->update($data);
        $teacher->subjects()->sync($request->input('subject_ids', []));
        $teacher->branches()->sync($request->input('branch_ids', []));

        return redirect()->route('teachers.view')->with('success', __('app.update_success'));
    }

    public function postStatus(Request $request)
    {
        try {
            $teacher = Teacher::findOrFail(Crypt::decrypt($request->id));
            $teacher->update(['status' => ! $teacher->status]);

            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            return response()->json(['success' => false], 422);
        }
    }

    public function postDelete(Request $request)
    {
        try {
            $teacher = Teacher::findOrFail(Crypt::decrypt($request->id));

            if ($teacher->groups()->exists()) {
                return response()->json(['success' => false, 'message' => __('app.execution_error')], 422);
            }

            $teacher->delete();

            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            return response()->json(['success' => false], 422);
        }
    }

    public function postChangePassword(Request $request)
    {
        $request->validate([
            'id' => 'required',
            'password' => 'required|string|min:8|confirmed',
        ]);

        try {
            $teacher = Teacher::findOrFail(Crypt::decrypt($request->id));
            $teacher->update([
                'password' => Hash::make($request->password)
            ]);

            return response()->json(['success' => true, 'message' => __('app.update_success')]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => __('app.execution_error')], 422);
        }
    }
}
