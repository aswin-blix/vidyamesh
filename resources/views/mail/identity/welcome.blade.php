{{ __('auth.mail.greeting', ['name' => $name]) }}

{{ __('auth.mail.welcome_line', ['workspace' => $workspace]) }}

@if ($hours !== null)
{{ __('auth.mail.welcome_set_password', ['hours' => $hours]) }}
@else
{{ __('auth.mail.welcome_sign_in') }}
@endif

{!! $url !!}
