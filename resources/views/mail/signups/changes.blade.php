{{ __('signups.mail.greeting', ['name' => $name]) }}

{{ __('signups.mail.changes_line', ['organization' => $organization]) }}

{{ $note }}

{{ __('signups.mail.changes_action') }}

{!! $url !!}
