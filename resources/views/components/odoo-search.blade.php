@props([
    'id',
    'name' => null,
    'value' => '',
    'placeholder' => 'Search...',
    'submitOnClear' => false,
    'tags' => false,
])
<div class="odoo-search" data-odoo-search @if ($tags) data-search-tags="1" @endif @if ($submitOnClear) data-search-submit-on-clear="1" @endif {{ $attributes }}>
    <button type="button" class="odoo-search-trigger" data-search-open aria-label="Open search" aria-expanded="{{ $value !== '' ? 'true' : 'false' }}" title="Search">
        <x-icon name="search" size="16" />
    </button>
    @if ($tags && $name)
        <input type="hidden" name="{{ $name }}" data-search-value value="{{ $value }}">
    @endif
    <input id="{{ $id }}" @if ($name && ! $tags) name="{{ $name }}" @endif type="text" class="odoo-search-input" data-search-input @if (! $tags) value="{{ $value }}" @endif placeholder="{{ $placeholder }}" autocomplete="off" @if ($value !== '') autofocus @endif>
    <button type="button" class="odoo-search-clear" data-search-clear aria-label="Close search" title="Clear search" @if ($value === '') hidden @endif>
        <x-icon name="close" size="16" />
    </button>
    @if ($tags)
        <div class="odoo-search-chips" data-search-chips></div>
    @endif
</div>
