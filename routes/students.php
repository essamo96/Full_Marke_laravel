<?php

use App\Http\Controllers\Admin\StudentAccessLogsController;
use App\Http\Controllers\Admin\StudentProfileUpdatesController;
use App\Http\Controllers\Admin\StudentsController;
use App\Http\Controllers\Admin\TelegramSecurityController;
use Illuminate\Support\Facades\Route;

Route::get('students', [StudentsController::class, 'getIndex'])->name('students.view')->middleware('permission:admin.students.view');
Route::get('students/list', [StudentsController::class, 'getList'])->name('students.list')->middleware('permission:admin.students.view');
Route::get('students/add', [StudentsController::class, 'getAdd'])->name('students.add')->middleware('permission:admin.students.add');
Route::post('students/add', [StudentsController::class, 'postAdd'])->name('students.add.submit')->middleware('permission:admin.students.add');
Route::get('students/edit/{id}', [StudentsController::class, 'getEdit'])->name('students.edit')->middleware('permission:admin.students.edit');
Route::post('students/edit/{id}', [StudentsController::class, 'postEdit'])->name('students.edit.submit')->middleware('permission:admin.students.edit');
Route::post('students/change-password', [StudentsController::class, 'postChangePassword'])->name('students.change_password')->middleware('permission:admin.students.change_password');
Route::get('students/show/{id}', [StudentsController::class, 'getView'])->name('students.show')->middleware('permission:admin.students.view');
Route::get('students/results/{id}', [StudentsController::class, 'getResults'])->name('students.results')->middleware('permission:admin.students.results');
Route::post('students/status', [StudentsController::class, 'postStatus'])->name('students.status')->middleware('permission:admin.students.status');
Route::post('students/delete', [StudentsController::class, 'postDelete'])->name('students.delete')->middleware('permission:admin.students.delete');
// Deleted (archived) students: restore or delete permanently.
Route::get('students/deleted', [StudentsController::class, 'getDeleted'])->name('students.deleted')->middleware('permission:admin.students_deleted.view|admin.students.delete');
Route::get('students/deleted/list', [StudentsController::class, 'getDeletedList'])->name('students.deleted.list')->middleware('permission:admin.students_deleted.view|admin.students.delete');
Route::post('students/restore', [StudentsController::class, 'postRestore'])->name('students.restore')->middleware('permission:admin.students.delete');
Route::post('students/force-delete', [StudentsController::class, 'postForceDelete'])->name('students.force-delete')->middleware('permission:admin.students.delete');
Route::get('students/export', [StudentsController::class, 'exportExcel'])->name('students.export')->middleware('permission:admin.students.view');
Route::get('students/{id}/invoices', [StudentsController::class, 'getInvoices'])->name('students.invoices')->middleware('permission:admin.students.view');

Route::get('students/telegram-security', [TelegramSecurityController::class, 'index'])->name('students.telegram-security')->middleware('permission:admin.students_telegram_security.view');
Route::get('students/telegram-security/{id}', [TelegramSecurityController::class, 'show'])->name('students.telegram-security.show')->middleware('permission:admin.students_telegram_security.view');
Route::post('students/telegram-security/mark-reviewed', [TelegramSecurityController::class, 'markReviewed'])->name('students.telegram-security.mark-reviewed')->middleware('permission:admin.students_telegram_security.edit');
Route::post('students/telegram-security/reset-risk', [TelegramSecurityController::class, 'resetRisk'])->name('students.telegram-security.reset-risk')->middleware('permission:admin.students_telegram_security.edit');
Route::get('students/profile-updates', [StudentProfileUpdatesController::class, 'index'])->name('students.profile-updates')->middleware('permission:admin.students_profile_updates.view');
Route::get('students/profile-updates/pulse', [StudentProfileUpdatesController::class, 'pulse'])->name('students.profile-updates.pulse')->middleware('permission:admin.students_profile_updates.view');
Route::post('students/profile-updates/{change}/approve', [StudentProfileUpdatesController::class, 'approve'])->name('students.profile-updates.approve')->middleware('permission:admin.students_profile_updates.view');
Route::post('students/profile-updates/{change}/reject', [StudentProfileUpdatesController::class, 'reject'])->name('students.profile-updates.reject')->middleware('permission:admin.students_profile_updates.view');
Route::get('students/access-denials', [StudentAccessLogsController::class, 'denials'])->name('students.access-denials')->middleware('permission:admin.students_access_denials.view');
Route::get('students/video-access-logs', [StudentAccessLogsController::class, 'videoLogs'])->name('students.video-access-logs')->middleware('permission:admin.students_video_logs.view');

Route::get('students-active-devices', [StudentsController::class, 'getActiveDevices'])->name('students.active-devices')->middleware('permission:admin.students_active_devices.view');
Route::get('students-active-devices/list', [StudentsController::class, 'getActiveDevicesList'])->name('students.active-devices.list')->middleware('permission:admin.students_active_devices.view');
Route::post('students-active-devices/clear-ip', [StudentsController::class, 'postClearIp'])->name('students.active-devices.clear-ip')->middleware('permission:admin.students_active_devices.edit|admin.students.edit');
Route::post('students-active-devices/reset-device', [StudentsController::class, 'postClearIp'])->name('students.active-devices.reset-device')->middleware('permission:admin.students_active_devices.edit|admin.students.edit');
Route::post('api/admin/users/{id}/reset-device', [StudentsController::class, 'postClearIp'])->name('api.admin.users.reset-device')->middleware('permission:admin.students_active_devices.edit|admin.students.edit');
Route::post('students-active-devices/max-devices', [StudentsController::class, 'postUpdateMaxDevices'])->name('students.active-devices.max-devices')->middleware('permission:admin.students_active_devices.edit|admin.students.edit');
Route::post('students-active-devices/lock-setting', [StudentsController::class, 'postDeviceLockSetting'])->name('students.active-devices.lock-setting')->middleware('permission:admin.students_active_devices.edit|admin.students.edit');
Route::post('students-active-devices/student-lock', [StudentsController::class, 'postStudentDeviceLock'])->name('students.active-devices.student-lock')->middleware('permission:admin.students_active_devices.edit|admin.students.edit');
Route::post('students-active-devices/reset-replacements', [StudentsController::class, 'postResetReplacements'])->name('students.active-devices.reset-replacements')->middleware('permission:admin.students_active_devices.edit|admin.students.edit');
