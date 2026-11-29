{{--
    Served twice: to headless Chrome for the PNG render, and to the framing
    editor's iframe under the authenticated origin, in the user's own browser
    with their session cookie in scope.

    Every value below therefore goes through {{ }} and stays escaped. Never
    switch a user-controlled value ($values, $episode, the series' colors and
    fonts) to {!! !!} here: in this file that is a stored XSS with session
    access, not a rendering detail.
--}}
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    {!! $fontFaces !!}

    :root {
        --focal-x: {{ $episode->focal_x }}%;
        --focal-y: {{ $episode->focal_y }}%;
        --zoom: {{ $episode->zoom }};
    }

    html, body { margin: 0; padding: 0; background: #000; }

    .thumb {
        position: relative;
        width: {{ $layout->width }}px;
        height: {{ $layout->height }}px;
        overflow: hidden;
        background: #000;
    }

    .thumb__bg {
        position: absolute; inset: 0;
        width: 100%; height: 100%;
        object-fit: cover;
        object-position: var(--focal-x) var(--focal-y);
        transform: scale(var(--zoom));
        transform-origin: var(--focal-x) var(--focal-y);
    }

    .shape { position: absolute; inset: 0; background: {{ $colors['primary'] }}; opacity: .94; }
    .shape--tl { clip-path: polygon(0 0, 769.7px 0, 0 504.6px); }
    .shape--br { clip-path: polygon(1280px 216.7px, 1280px 720px, 512.2px 720px); }

    .thumb__frame { position: absolute; inset: 0; border: 6px solid {{ $colors['accent'] }}; }

    .zone {
        position: absolute;
        white-space: nowrap;
        line-height: 1;
    }

    .zone--stroked {
        -webkit-text-stroke: 8px {{ $colors['outline'] }};
        paint-order: stroke fill;
    }

    .zone--logo { position: absolute; }
    .zone--logo img { display: block; width: 100%; }
</style>
</head>
<body>
<div class="thumb">
    @if ($backgroundUri)
        <img class="thumb__bg" src="{{ $backgroundUri }}" alt="">
    @endif
    <div class="shape shape--tl"></div>
    <div class="shape shape--br"></div>

    @foreach ($layout->textBoxes as $key => $box)
        <div class="zone {{ in_array($key, ['title', 'number']) ? 'zone--stroked' : '' }}"
             data-fit
             data-zone="{{ $key }}"
             data-cap-height="{{ $box->capHeight }}"
             data-cap-ratio="{{ $capRatios[$box->fontRole] }}"
             data-max-width="{{ $box->maxWidth ?? '' }}"
             data-letter-spacing="{{ $box->letterSpacing ?? '' }}"
             style="left: {{ $box->x }}px; top: {{ $box->y }}px;
                    color: {{ $colors[$box->colorRole] }};
                    letter-spacing: {{ $box->letterSpacing ?? 0 }}px;
                    font-family: '{{ $fontNames[$box->fontRole] }}';">{{ $values[$key] }}</div>
    @endforeach

    @if ($logoUri)
        <div class="zone--logo" style="left: 867px; top: 493px; width: 334px;">
            <img src="{{ $logoUri }}" alt="">
        </div>
    @endif

    <div class="thumb__frame"></div>
</div>
@include('thumbnails.partials.autofit')
@include('thumbnails.partials.framing')
</body>
</html>
