<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { preview } from '@/routes/episodes';

const props = defineProps<{
    episodeId: number;
    focalX: number;
    focalY: number;
    zoom: number;
}>();

const emit = defineEmits<{
    'update:focalX': [value: number];
    'update:focalY': [value: number];
    'update:zoom': [value: number];
}>();

const frame = ref<HTMLIFrameElement | null>(null);
const shell = ref<HTMLDivElement | null>(null);
const scale = ref(1);
const metrics = ref({
    naturalWidth: 0,
    naturalHeight: 0,
    canvasWidth: 1280,
    canvasHeight: 720,
});
const dragging = ref(false);
const nonce = ref(0);

// The focal point the preview is shown at, kept as a float. The parent only
// ever holds the rounded integer the server stores, so deriving the preview
// from it would drop every drag shorter than half a percent.
const pending = ref({ x: props.focalX, y: props.focalY });

const src = computed(() => `${preview(props.episodeId).url}?v=${nonce.value}`);

// How many canvas pixels the image overflows on each axis. A drag across the
// whole overflow moves the focal point across its whole range; with no overflow
// the axis cannot move at all.
const overflow = computed(() => {
    const { naturalWidth, naturalHeight, canvasWidth, canvasHeight } =
        metrics.value;

    if (!naturalWidth || !naturalHeight) {
        return { x: 0, y: 0 };
    }

    const cover =
        Math.max(canvasWidth / naturalWidth, canvasHeight / naturalHeight) *
        props.zoom;

    return {
        x: Math.max(0, naturalWidth * cover - canvasWidth),
        y: Math.max(0, naturalHeight * cover - canvasHeight),
    };
});

function clamp(value: number): number {
    return Math.min(100, Math.max(0, value));
}

function fit(): void {
    if (shell.value) {
        scale.value = shell.value.clientWidth / metrics.value.canvasWidth;
    }
}

function onMessage(event: MessageEvent): void {
    if (
        event.origin !== window.location.origin ||
        event.data?.type !== 'framing-metrics'
    ) {
        return;
    }

    const { naturalWidth, naturalHeight, canvasWidth, canvasHeight } =
        event.data;

    if (
        typeof naturalWidth !== 'number' ||
        typeof naturalHeight !== 'number' ||
        typeof canvasWidth !== 'number' ||
        typeof canvasHeight !== 'number'
    ) {
        return;
    }

    metrics.value = { naturalWidth, naturalHeight, canvasWidth, canvasHeight };
    fit();
    push();
}

function onPointerDown(event: PointerEvent): void {
    dragging.value = true;
    (event.target as HTMLElement).setPointerCapture(event.pointerId);
}

function onPointerMove(event: PointerEvent): void {
    if (!dragging.value) {
        return;
    }

    const { x, y } = overflow.value;
    const canvasDx = event.movementX / scale.value;
    const canvasDy = event.movementY / scale.value;

    if (x > 0) {
        pending.value.x = clamp(pending.value.x - (canvasDx / x) * 100);
        emit('update:focalX', Math.round(pending.value.x));
    }

    if (y > 0) {
        pending.value.y = clamp(pending.value.y - (canvasDy / y) * 100);
        emit('update:focalY', Math.round(pending.value.y));
    }

    push();
}

function onPointerUp(event: PointerEvent): void {
    dragging.value = false;

    const target = event.target as HTMLElement;

    if (target.hasPointerCapture(event.pointerId)) {
        target.releasePointerCapture(event.pointerId);
    }
}

function onZoomInput(event: Event): void {
    const value = Number((event.target as HTMLInputElement).value);

    emit('update:zoom', value);
    push(pending.value.x, pending.value.y, value);
}

function push(
    focalX = pending.value.x,
    focalY = pending.value.y,
    zoom = props.zoom,
): void {
    frame.value?.contentWindow?.postMessage(
        { type: 'framing', focalX, focalY, zoom },
        window.location.origin,
    );
}

function refresh(): void {
    nonce.value++;
}

watch(
    () => [props.focalX, props.focalY] as const,
    ([x, y]) => {
        if (Math.round(pending.value.x) !== x) {
            pending.value.x = x;
        }

        if (Math.round(pending.value.y) !== y) {
            pending.value.y = y;
        }
    },
);

// The column widens whenever the sidebar is collapsed, which fires no window
// resize event. A stale scale mis-sizes the iframe and, worse, makes the drag
// divide pointer pixels by the wrong factor so it stops following the cursor.
let observer: ResizeObserver | null = null;

onMounted(() => {
    window.addEventListener('message', onMessage);
    window.addEventListener('resize', fit);

    if (shell.value) {
        observer = new ResizeObserver(fit);
        observer.observe(shell.value);
    }

    fit();
});

onBeforeUnmount(() => {
    window.removeEventListener('message', onMessage);
    window.removeEventListener('resize', fit);
    observer?.disconnect();
    observer = null;
});

defineExpose({ push, refresh });
</script>

<template>
    <div class="flex flex-col gap-3">
        <div
            ref="shell"
            class="relative w-full overflow-hidden rounded-xl border bg-muted"
            :style="{ height: `${metrics.canvasHeight * scale}px` }"
        >
            <iframe
                ref="frame"
                :src="src"
                class="pointer-events-none absolute top-0 left-0 origin-top-left border-0"
                :style="{
                    width: `${metrics.canvasWidth}px`,
                    height: `${metrics.canvasHeight}px`,
                    transform: `scale(${scale})`,
                }"
                title="Aperçu de la miniature"
            />
            <div
                class="absolute inset-0 cursor-grab touch-none active:cursor-grabbing"
                aria-label="Glisser pour recadrer l’image de fond"
                @pointerdown="onPointerDown"
                @pointermove="onPointerMove"
                @pointerup="onPointerUp"
                @pointercancel="onPointerUp"
            />
        </div>

        <label class="flex items-center gap-3 text-sm">
            <span class="w-12 text-muted-foreground">Zoom</span>
            <input
                type="range"
                min="1"
                max="3"
                step="0.01"
                class="flex-1"
                :value="zoom"
                @input="onZoomInput"
            />
            <span class="w-12 text-right tabular-nums">{{
                zoom.toFixed(2)
            }}</span>
        </label>
    </div>
</template>
