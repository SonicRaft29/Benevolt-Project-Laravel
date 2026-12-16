{{ $subject }}

{{ $greeting ?: 'Bonjour,' }}

@foreach ($introLines as $line)
{{ $line }}

@endforeach
@if ($actionText && $actionUrl)
{{ $actionText }}
{{ $actionUrl }}

@endif
@foreach ($outroLines as $line)
{{ $line }}

@endforeach
{{ $salutation ?: 'L’équipe Benevolt' }}
