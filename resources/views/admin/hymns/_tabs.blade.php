{{-- Tabs on a hymn's admin pages. $active: 'details' | 'practice' --}}
<nav class="tabs" aria-label="Hymn sections">
    <a href="{{ route('admin.hymns.edit', $hymn) }}" @if ($active === 'details') aria-current="page" @endif>Words &amp; details</a>
    <a href="{{ route('admin.hymns.practice', $hymn) }}" @if ($active === 'practice') aria-current="page" @endif>
        Practice parts
    </a>
</nav>
