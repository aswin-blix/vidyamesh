{{ __('auth.mail.greeting', ['name' => $name]) }}

{{ __('auth.mail.invitation_line', ['school' => $school]) }}

@if ($hours !== null)
{{ __('auth.mail.welcome_set_password', ['hours' => $hours]) }}
@else
{{ __('auth.mail.welcome_sign_in') }}
@endif

{!! $url !!}
