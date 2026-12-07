@props(['categories'])

@if ($categories->isNotEmpty())
    <ul {{ $attributes->merge(['class' => 'flex flex-wrap gap-1.5']) }}>
        @foreach ($categories as $category)
            <li class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $category->isImmediateDanger() ? 'bg-rose-50 text-rose-800 ring-rose-600/20' : 'bg-slate-100 text-slate-700 ring-slate-500/20' }}">
                {{ $category->label() }}
            </li>
        @endforeach
    </ul>
@endif