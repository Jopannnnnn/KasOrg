@props(['name', 'context' => null])
@if ($errors->has($name) && ($context !== null ? old('_modal') === $context : ! old('_modal') && ! session()->has('anggota_form')))
    <p data-field-error="{{ $name }}" class="ko-field-error invalid-feedback" role="alert">{{ $errors->first($name) }}</p>
@endif
