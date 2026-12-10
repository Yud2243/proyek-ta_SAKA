@props(['name', 'label', 'hint' => null, 'required' => false])

<div class="min-w-0">
    <label class="form-label" for="{{ $name }}">{{ $label }} @if($required)<span class="text-indigo-700" aria-hidden="true">*</span>@endif</label>
    {{ $slot }}
    @if($hint)<p id="{{ $name }}-hint" class="mt-1.5 text-xs leading-5 text-slate-600">{{ $hint }}</p>@endif
    @error($name)<p id="{{ $name }}-error" class="mt-1.5 text-sm text-rose-700">{{ $message }}</p>@enderror
</div>
