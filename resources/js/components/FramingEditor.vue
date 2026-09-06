<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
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

const src = computed(() => preview(props.episodeId).url);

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

function push(): void {
    frame.value?.contentWindow?.postMessage(
        {
            type: 'framing',
            focalX: props.focalX,
            focalY: props.focalY,
            zoom: props.zoom,
        },
        window.location.origin,
    );
}

function onMessage(event: MessageEvent): void {
    if (
        event.origin !== window.location.origin ||
        event.data?.type !== 'framing-metrics'
    ) {
        return;
    }

    metrics.value = event.data;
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
        emit('update:focalX', clamp(props.focalX - (canvasDx / x) * 100));
    }

    if (y > 0) {
        emit('update:focalY', clamp(props.focalY - (canvasDy / y) * 100));
    }

    push();
}

function onPointerUp(event: PointerEvent): void {
    dragging.value = false;
    (event.target as HTMLElement).releasePointerCapture(event.pointerId);
}

function clamp(value: number): number {
    return Math.min(100, Math.max(0, Math.round(value)));
}

function fit(): void {
    if (shell.value) {
        scale.value = shell.value.clientWidth / metrics.value.canvasWidth;
    }
}

onMounted(() => {
    window.addEventListener('message', onMessage);
    window.addEventListener('resize', fit);
    fit();
});

onBeforeUnmount(() => {
    window.removeEventListener('message', onMessage);
    window.removeEventListener('resize', fit);
});

defineExpose({ push });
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
                class="absolute inset-0 cursor-grab active:cursor-grabbing"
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
                @input="
                    emit(
                        'update:zoom',
                        Number(($event.target as HTMLInputElement).value),
                    );
                    push();
                "
            />
            <span class="w-12 text-right tabular-nums">{{
                zoom.toFixed(2)
            }}</span>
        </label>
    </div>
</template>
