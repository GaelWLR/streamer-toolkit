<script>
(() => {
    const fit = (el) => {
        const capHeight = parseFloat(el.dataset.capHeight);
        const capRatio = parseFloat(el.dataset.capRatio);
        const maxWidth = el.dataset.maxWidth ? parseFloat(el.dataset.maxWidth) : null;

        let size = capHeight / capRatio;
        el.style.fontSize = size + 'px';

        if (maxWidth) {
            for (let attempt = 0; attempt < 3; attempt += 1) {
                const width = el.getBoundingClientRect().width;
                if (width <= maxWidth) {
                    break;
                }
                size = size * (maxWidth / width);
                el.style.fontSize = size + 'px';
            }
        }
    };

    const run = () => {
        document.querySelectorAll('[data-fit]').forEach(fit);
        window.__thumbFitDone = true;
    };

    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(run);
    } else {
        run();
    }
})();
</script>
