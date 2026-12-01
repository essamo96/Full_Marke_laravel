<?php

use App\Http\Controllers\Admin\SchedulingController;
use Illuminate\Support\Facades\Route;

Route::get('scheduling', [SchedulingController::class, 'getIndex'])->name('scheduling.view')->middleware('permission:admin.scheduling.view');
// Also read by the side panel of the group add/edit form.
Route::get('scheduling/data', [SchedulingController::class, 'getData'])->name('scheduling.data')->middleware('permission:admin.scheduling.view|admin.groups.add|admin.groups.edit');
