<script>
(() => {
    const root = document.documentElement;

    window.addEventListener('message', (event) => {
        if (event.origin !== window.location.origin) {
            return;
        }

        const data = event.data;

        if (!data || data.type !== 'framing') {
            return;
        }

        if (typeof data.focalX !== 'number' || typeof data.focalY !== 'number' || typeof data.zoom !== 'number') {
            return;
        }

        root.style.setProperty('--focal-x', data.focalX + '%');
        root.style.setProperty('--focal-y', data.focalY + '%');
        root.style.setProperty('--zoom', String(data.zoom));
    });

    const image = document.querySelector('.thumb__bg');

    // The parent owns the pointer, but only this document knows the image's
    // natural size, and the pixels a drag travels map to different percentages
    // depending on how far the image overflows the canvas.
    const publishMetrics = () => {
        window.parent.postMessage({
            type: 'framing-metrics',
            naturalWidth: image ? image.naturalWidth : 0,
            naturalHeight: image ? image.naturalHeight : 0,
            canvasWidth: {{ $layout->width }},
            canvasHeight: {{ $layout->height }},
        }, window.location.origin);
    };

    if (!image) {
        publishMetrics();
    } else if (image.complete) {
        publishMetrics();
    } else {
        image.addEventListener('load', publishMetrics);
        image.addEventListener('error', publishMetrics);
    }
})();
</script>
