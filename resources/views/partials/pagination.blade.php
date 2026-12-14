@if ($paginator->hasPages())
    <nav class="pagination-site" aria-label="Pagination des résultats">
        <p class="muted pagination-site-resume">
            Résultats {{ $paginator->firstItem() ?? 0 }} à {{ $paginator->lastItem() ?? 0 }} sur {{ $paginator->total() }}
        </p>
        <ul class="pagination-site-liens">
            <li>
                @if ($paginator->onFirstPage())
                    <span class="pagination-site-controle" aria-disabled="true">Précédent</span>
                @else
                    <a class="pagination-site-controle" href="{{ $paginator->previousPageUrl() }}" rel="prev">Précédent</a>
                @endif
            </li>
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="pagination-site-ellipse" aria-hidden="true">{{ $element }}</span></li>
                @else
                    @foreach ($element as $page => $url)
                        <li>
                            @if ($page == $paginator->currentPage())
                                <span class="pagination-site-controle" aria-current="page" aria-label="Page {{ $page }}, page actuelle">{{ $page }}</span>
                            @else
                                <a class="pagination-site-controle" href="{{ $url }}" aria-label="Aller à la page {{ $page }}">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach
            <li>
                @if ($paginator->hasMorePages())
                    <a class="pagination-site-controle" href="{{ $paginator->nextPageUrl() }}" rel="next">Suivant</a>
                @else
                    <span class="pagination-site-controle" aria-disabled="true">Suivant</span>
                @endif
            </li>
        </ul>
    </nav>
@endif
