@props(['action', 'label', 'ask', 'yes' => __('Yes'), 'name' => $label])
{{-- One button that takes a second, worded tap: the consequence is stated
     exactly when it matters. What else the request carries goes in the slot. --}}
<form method="POST" action="{{ $action }}" x-data="{ confirm: false }" {{ $attributes }}>
    @csrf
    {{ $slot }}
    <button type="button" class="btn btn-ghost btn-sm" aria-label="{{ $name }}" x-show="!confirm" @click="confirm = true">{{ $label }}</button>
    <span x-show="confirm" x-cloak class="flex flex-wrap items-center gap-2 text-sm text-secondary">
        <span class="w-full sm:w-auto">{{ $ask }}</span>
        <button type="submit" class="btn btn-primary btn-sm">{{ $yes }}</button>
        <button type="button" class="btn btn-ghost btn-sm" @click="confirm = false">{{ __('Cancel') }}</button>
    </span>
</form>
