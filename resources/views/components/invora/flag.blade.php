@props(['code'])
@if ($code === 'none')
    <span {{ $attributes->class('nc-flag nc-flag--none') }}><iconify-icon icon="mdi:earth"></iconify-icon></span>
@else
    <span {{ $attributes->class('nc-flag') }} role="img" aria-label="{{ \App\Support\Countries::name($code) }}"
        style="background-image:url('{{ asset('assets/images/flags/countries.webp') }}');background-position:{{ \App\Support\Countries::flagPosition($code) }}"></span>
@endif
