{{ __('auth.mail.greeting', ['name' => $name]) }}

{{ __('auth.mail.reset_line', ['minutes' => $minutes]) }}

{!! $url !!}

{{ __('auth.mail.reset_ignore') }}
