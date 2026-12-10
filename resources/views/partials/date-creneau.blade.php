@if ($creneau->debut_creneau->isSameDay($creneau->fin_creneau))
    Le {{ $creneau->debut_creneau->format('d/m/Y') }}, de {{ $creneau->debut_creneau->format('H\hi') }} à {{ $creneau->fin_creneau->format('H\hi') }}
@else
    Du {{ $creneau->debut_creneau->format('d/m/Y') }} à {{ $creneau->debut_creneau->format('H\hi') }} au {{ $creneau->fin_creneau->format('d/m/Y') }} à {{ $creneau->fin_creneau->format('H\hi') }}
@endif
