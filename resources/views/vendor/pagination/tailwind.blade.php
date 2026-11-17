@if ($paginator->hasPages())
    @php
        $linkClasses = 'inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg border border-blue-200 bg-white px-3 py-2 text-sm font-semibold text-blue-700 transition hover:border-blue-400 hover:bg-blue-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600';
        $disabledClasses = 'inline-flex min-h-10 min-w-10 cursor-not-allowed items-center justify-center rounded-lg border border-slate-200 bg-slate-100 px-3 py-2 text-sm font-medium text-slate-400';
    @endphp
    <nav role="navigation" aria-label="Pagination" class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-4 lg:flex-row lg:items-center lg:justify-between">
        <p class="text-sm text-slate-600">
            Showing <span class="font-semibold text-slate-800">{{ $paginator->firstItem() }}</span>–<span class="font-semibold text-slate-800">{{ $paginator->lastItem() }}</span>
            of <span class="font-semibold text-slate-800">{{ $paginator->total() }}</span> records
        </p>
        <div class="flex flex-wrap items-center justify-between gap-2 sm:justify-end">
            @if ($paginator->onFirstPage())
                <span aria-disabled="true" class="{{ $disabledClasses }}">Previous</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $linkClasses }}">Previous</a>
            @endif

            <div class="hidden items-center gap-2 sm:flex">
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span aria-disabled="true" class="px-2 text-sm text-slate-400">{{ $element }}</span>
                    @elseif (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <span aria-current="page" aria-label="Page {{ $page }}" class="inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg border border-blue-600 bg-blue-600 px-3 py-2 text-sm font-bold text-white shadow-sm">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" aria-label="Go to page {{ $page }}" class="{{ $linkClasses }}">{{ $page }}</a>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            </div>
            <span class="text-sm font-semibold text-blue-700 sm:hidden">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $linkClasses }}">Next</a>
            @else
                <span aria-disabled="true" class="{{ $disabledClasses }}">Next</span>
            @endif
        </div>
    </nav>
@endif
