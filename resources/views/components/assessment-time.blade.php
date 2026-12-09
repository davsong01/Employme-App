@props(['value' => null, 'dateOnly' => false, 'showTimezone' => true])
@php
    $formatted = 'Not recorded';
    if ($value instanceof \DateTimeInterface || (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}(?:$|[T ])/', $value))) {
        try {
            $date = \Carbon\Carbon::parse($value, config('app.timezone'));
            if ($value instanceof \DateTimeInterface || $date->format('Y-m-d') === substr($value, 0, 10)) {
                $formatted = $date->setTimezone(config('app.timezone'))->format($dateOnly ? 'd M Y' : ($showTimezone ? 'd M Y, H:i:s T' : 'd M Y, H:i:s'));
            }
        } catch (\Throwable $exception) {
            // Historical dates can be absent or malformed; never invent one.
        }
    }
@endphp
{{ $formatted }}
