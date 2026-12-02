<?php

use App\Http\Controllers\Admin\AnnouncementsController;
use Illuminate\Support\Facades\Route;

Route::get('announcements', [AnnouncementsController::class, 'getIndex'])->name('announcements.view')->middleware('permission:admin.announcements.view');
Route::get('announcements/list', [AnnouncementsController::class, 'getList'])->name('announcements.list')->middleware('permission:admin.announcements.view');
Route::get('announcements/add', [AnnouncementsController::class, 'getAdd'])->name('announcements.add')->middleware('permission:admin.announcements.add');
Route::post('announcements/add', [AnnouncementsController::class, 'postAdd'])->name('announcements.add.submit')->middleware('permission:admin.announcements.add');
Route::get('announcements/edit/{id}', [AnnouncementsController::class, 'getEdit'])->name('announcements.edit')->middleware('permission:admin.announcements.edit');
Route::post('announcements/edit/{id}', [AnnouncementsController::class, 'postEdit'])->name('announcements.edit.submit')->middleware('permission:admin.announcements.edit');
Route::post('announcements/status', [AnnouncementsController::class, 'postStatus'])->name('announcements.status')->middleware('permission:admin.announcements.status');
Route::post('announcements/delete', [AnnouncementsController::class, 'postDelete'])->name('announcements.delete')->middleware('permission:admin.announcements.delete');
