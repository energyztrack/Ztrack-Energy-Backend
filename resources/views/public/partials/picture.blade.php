@php
    $basePath = preg_replace('/\.[^.]+$/', '', $src);
    $avifPath = $basePath . '.avif';
    $webpPath = $basePath . '.webp';
@endphp
<picture{!! !empty($pictureClass) ? ' class="' . e($pictureClass) . '"' : '' !!}>
    @if (file_exists(public_path($avifPath)))
        <source srcset="{{ asset($avifPath) }}" type="image/avif">
    @endif
    @if (file_exists(public_path($webpPath)))
        <source srcset="{{ asset($webpPath) }}" type="image/webp">
    @endif
    <img src="{{ asset($src) }}"
         alt="{{ $alt ?? '' }}"
         @if (!empty($width)) width="{{ $width }}" @endif
         @if (!empty($height)) height="{{ $height }}" @endif
         @if (!empty($fetchpriority)) fetchpriority="{{ $fetchpriority }}" @endif
         @if (!empty($loading)) loading="{{ $loading }}" @endif
         decoding="{{ $decoding ?? 'async' }}"
         @if (!empty($class)) class="{{ $class }}" @endif>
</picture>
