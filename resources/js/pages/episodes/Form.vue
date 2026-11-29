<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FramingEditor from '@/components/FramingEditor.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { update } from '@/routes/episodes';
import { index, show } from '@/routes/series';
import type { EpisodeDetail, ResolvedMetadata, SeriesSummary } from '@/types';

type Props = {
    episode: EpisodeDetail;
    series: SeriesSummary;
    resolved: ResolvedMetadata;
};

const props = defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: 'Séries', href: index() },
            { title: props.series.name, href: show(props.series) },
            { title: `Épisode ${props.episode.number}`, href: '#' },
        ],
    }),
});

const form = useForm({
    number: props.episode.number,
    background: null as File | null,
    focal_x: props.episode.focal_x,
    focal_y: props.episode.focal_y,
    zoom: props.episode.zoom,
    video_title: props.episode.video_title ?? '',
    video_description: props.episode.video_description ?? '',
    youtube_video_id: props.episode.youtube_video_id ?? '',
});

const backgroundInput = ref<HTMLInputElement | null>(null);
const editor = ref<InstanceType<typeof FramingEditor> | null>(null);

// YouTube Studio, not the public watch page: the column exists to get back to
// the video's own editing screen, which is where a title or description is
// actually pasted.
const youtubeUrl = computed(() =>
    props.episode.youtube_video_id
        ? `https://studio.youtube.com/video/${props.episode.youtube_video_id}/edit`
        : null,
);

function onBackgroundChange(event: Event): void {
    form.background = (event.target as HTMLInputElement).files?.[0] ?? null;
}

function submit(): void {
    form.transform((data) => ({ ...data, _method: 'patch' })).post(
        update(props.episode).url,
        {
            forceFormData: true,
            onSuccess: () => {
                form.background = null;

                if (backgroundInput.value) {
                    backgroundInput.value.value = '';
                }

                editor.value?.refresh();
            },
        },
    );
}
</script>

<template>
    <Head :title="`Épisode ${episode.number}`" />

    <div class="flex flex-col gap-6">
        <Heading
            :title="`Épisode ${episode.number}`"
            :description="series.name"
        />

        <div class="grid items-start gap-8 lg:grid-cols-2">
            <FramingEditor
                ref="editor"
                v-model:focal-x="form.focal_x"
                v-model:focal-y="form.focal_y"
                v-model:zoom="form.zoom"
                :episode-id="episode.id"
            />

            <form class="flex flex-col gap-6" @submit.prevent="submit">
                <div class="grid gap-2">
                    <Label for="number">Numéro</Label>
                    <Input id="number" v-model="form.number" />
                    <InputError :message="form.errors.number" />
                </div>

                <div class="grid gap-2">
                    <Label for="background">Image de fond</Label>
                    <input
                        id="background"
                        ref="backgroundInput"
                        type="file"
                        accept="image/*"
                        class="w-full rounded-md border border-input bg-transparent px-3 py-1.5 text-sm file:mr-3 file:inline-flex file:h-7 file:border-0 file:bg-transparent file:text-sm file:font-medium"
                        @change="onBackgroundChange"
                    />
                    <p class="text-sm text-muted-foreground">
                        Laisser vide pour conserver l’image actuelle
                    </p>
                    <InputError :message="form.errors.background" />
                </div>

                <div class="grid gap-2">
                    <Label for="video_title">Titre de la vidéo</Label>
                    <Input
                        id="video_title"
                        v-model="form.video_title"
                        :placeholder="resolved.video_title ?? ''"
                    />
                    <p class="text-sm text-muted-foreground">
                        Valeur finale, pas un gabarit : laisser vide pour
                        utiliser celui de la série
                    </p>
                    <InputError :message="form.errors.video_title" />
                </div>

                <div class="grid gap-2">
                    <Label for="video_description">
                        Description de la vidéo
                    </Label>
                    <Textarea
                        id="video_description"
                        v-model="form.video_description"
                        rows="4"
                        :placeholder="resolved.video_description ?? ''"
                    />
                    <p class="text-sm text-muted-foreground">
                        Valeur finale, pas un gabarit : laisser vide pour
                        utiliser celui de la série
                    </p>
                    <InputError :message="form.errors.video_description" />
                </div>

                <div class="grid gap-2">
                    <Label for="youtube_video_id">Vidéo YouTube</Label>
                    <Input
                        id="youtube_video_id"
                        v-model="form.youtube_video_id"
                        placeholder="https://www.youtube.com/watch?v=…"
                    />
                    <a
                        v-if="youtubeUrl"
                        :href="youtubeUrl"
                        target="_blank"
                        rel="noopener"
                        class="text-sm text-muted-foreground underline underline-offset-4"
                    >
                        Ouvrir dans YouTube Studio
                    </a>
                    <InputError :message="form.errors.youtube_video_id" />
                </div>

                <div class="flex items-center gap-4">
                    <Button type="submit" :disabled="form.processing">
                        Enregistrer
                    </Button>
                    <Button as-child variant="secondary">
                        <Link :href="show(series)">Retour à la série</Link>
                    </Button>
                </div>
            </form>
        </div>
    </div>
</template>
