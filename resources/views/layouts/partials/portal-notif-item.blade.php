{{-- One row of the header notification panel (student + teacher).
     Expects: $notification (DatabaseNotification), $href, $itemClass. --}}
@php
  [$notifIcon, $notifHue] = [
    'NewExamPublishedNotification'        => ['fa-file-pen', 'hue-orange'],
    'ExamStartingNowNotification'         => ['fa-stopwatch', 'hue-red'],
    'StudentPaymentConfirmedNotification' => ['fa-circle-check', 'hue-emerald'],
    'StudentFeeDuesNotification'          => ['fa-file-invoice-dollar', 'hue-amber'],
    'NewGroupNoteNotification'            => ['fa-note-sticky', 'hue-violet'],
    'NewStudentRegisteredNotification'    => ['fa-user-plus', 'hue-blue'],
    'NewPaymentSubmittedNotification'     => ['fa-money-bill-wave', 'hue-teal'],
    'NewContactMessageNotification'       => ['fa-envelope', 'hue-cyan'],
    'StudentForceLogoutNotification'      => ['fa-right-from-bracket', 'hue-red'],
    'StudentNewPasswordNotification'      => ['fa-key', 'hue-indigo'],
    'StudentProfileChangeReviewedNotification' => ['fa-id-card', 'hue-teal'],
  ][class_basename((string) $notification->type)] ?? ['fa-bell', 'hue-blue'];
  $notifMessage = $notification->data['message'] ?? '';
@endphp
<a href="{{ $href }}" class="portal-notif-item {{ $itemClass }} {{ $notifHue }}" data-id="{{ $notification->id }}">
  <span class="portal-notif-icon"><i class="fa-solid {{ $notifIcon }}" aria-hidden="true"></i></span>
  <span class="portal-notif-body">
    <span class="portal-notif-text" title="{{ $notifMessage }}">{{ $notifMessage }}</span>
    <span class="portal-notif-time"><i class="fa-regular fa-clock" aria-hidden="true"></i> {{ $notification->created_at?->diffForHumans() }}</span>
  </span>
</a>
