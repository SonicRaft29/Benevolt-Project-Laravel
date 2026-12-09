@if($paginator->hasPages())
<nav class="admin-actions admin-pagination" aria-label="Pagination">
    @if($paginator->onFirstPage())<span class="admin-muted">Précédent</span>@else<a href="{{ $paginator->previousPageUrl() }}" class="btn btn-outline" rel="prev">Précédent</a>@endif
    <span class="admin-muted">Page {{ $paginator->currentPage() }} sur {{ $paginator->lastPage() }}</span>
    @if($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}" class="btn btn-outline" rel="next">Suivant</a>@else<span class="admin-muted">Suivant</span>@endif
</nav>
@endif
