<script>
(() => {
    const overflow = [];
    let scriptError = null;

    const fit = (el, key) => {
        const capHeight = parseFloat(el.dataset.capHeight);
        const capRatio = parseFloat(el.dataset.capRatio);
        const maxWidth = el.dataset.maxWidth ? parseFloat(el.dataset.maxWidth) : null;
        const letterSpacing = el.dataset.letterSpacing ? parseFloat(el.dataset.letterSpacing) : 0;
        const spacingWidth = letterSpacing * el.textContent.length;

        let size = capHeight / capRatio;
        el.style.fontSize = size + 'px';

        if (maxWidth !== null) {
            for (let attempt = 0; attempt < 3; attempt += 1) {
                const width = el.getBoundingClientRect().width;
                if (width <= maxWidth) {
                    break;
                }
                size = size * Math.max(maxWidth - spacingWidth, 0) / Math.max(width - spacingWidth, 1e-6);
                el.style.fontSize = size + 'px';
            }

            if (el.getBoundingClientRect().width > maxWidth) {
                overflow.push(key);
            }
        }
    };

    const run = () => {
        document.querySelectorAll('[data-fit]').forEach((el, index) => {
            const key = el.dataset.zone || String(index);

            try {
                fit(el, key);
            } catch (error) {
                scriptError = {zone: key, message: error.message};
            }
        });

        window.__thumbFitOverflow = overflow;
        window.__thumbFitError = scriptError;
        window.__thumbFitDone = true;
    };

    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(run);
    } else {
        run();
    }
})();
</script>
