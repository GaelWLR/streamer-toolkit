{{--
    Shown in the framing editor's iframe when the stored background file is
    gone. The render pipeline still fails hard on that state; the editor cannot,
    or the drag would silently do nothing. This document therefore says why, and
    still publishes framing metrics so the parent keeps sizing its frame.
--}}
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    html, body { margin: 0; padding: 0; }

    .missing {
        box-sizing: border-box;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 24px;
        width: {{ $canvasWidth }}px;
        height: {{ $canvasHeight }}px;
        padding: 64px;
        background: #18181b;
        color: #fafafa;
        font-family: system-ui, -apple-system, "Segoe UI", sans-serif;
        text-align: center;
    }

    .missing__title { margin: 0; font-size: 44px; font-weight: 600; }
    .missing__hint { margin: 0; font-size: 30px; color: #a1a1aa; }
</style>
</head>
<body>
<div class="missing">
    <p class="missing__title">L’image de fond de cet épisode est introuvable.</p>
    <p class="missing__hint">Déposez une nouvelle image pour retrouver l’aperçu.</p>
</div>
<script>
(() => {
    window.parent.postMessage({
        type: 'framing-metrics',
        naturalWidth: 0,
        naturalHeight: 0,
        canvasWidth: {{ $canvasWidth }},
        canvasHeight: {{ $canvasHeight }},
    }, window.location.origin);
})();
</script>
</body>
</html>
