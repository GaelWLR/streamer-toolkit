<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { destroy } from '@/routes/episodes';
import { store } from '@/routes/series/episodes';
import { index, show } from '@/routes/series';
import type { Episode, Series } from '@/types';

type Props = {
    series: Series;
    episodes: Episode[];
};

const props = defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: 'Séries', href: index() },
            { title: props.series.name, href: show(props.series) },
        ],
    }),
});

const fileInput = ref<HTMLInputElement | null>(null);
const isDraggingOver = ref(false);

const form = useForm<{ backgrounds: File[] }>({
    backgrounds: [],
});

function addFiles(files: FileList | null) {
    if (!files) {
        return;
    }

    form.backgrounds = [...form.backgrounds, ...Array.from(files)];
}

function onDrop(event: DragEvent) {
    isDraggingOver.value = false;
    addFiles(event.dataTransfer?.files ?? null);
}

function onFileInputChange(event: Event) {
    addFiles((event.target as HTMLInputElement).files);
}

function removeEpisode(episode: Episode) {
    router.delete(destroy(episode).url, { preserveScroll: true });
}

function submit() {
    form.post(store(props.series).url, {
        forceFormData: true,
        onSuccess: () => {
            form.reset();

            if (fileInput.value) {
                fileInput.value.value = '';
            }
        },
    });
}
</script>

<template>
    <Head :title="series.name" />

    <div class="flex flex-col gap-6">
        <div class="flex items-center justify-between gap-4">
            <Heading :title="series.name" :description="series.title" />
            <Button as-child variant="secondary">
                <Link :href="index()">Retour aux séries</Link>
            </Button>
        </div>

        <Card>
            <CardHeader>
                <CardTitle>Ajouter des épisodes</CardTitle>
            </CardHeader>
            <CardContent>
                <form class="flex flex-col gap-4" @submit.prevent="submit">
                    <label
                        class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-md border-2 border-dashed border-input p-10 text-center transition-colors"
                        :class="
                            isDraggingOver ? 'border-primary bg-accent' : ''
                        "
                        @dragover.prevent="isDraggingOver = true"
                        @dragleave.prevent="isDraggingOver = false"
                        @drop.prevent="onDrop"
                    >
                        <span class="text-sm text-muted-foreground">
                            Glissez des images ici ou cliquez pour en choisir
                        </span>
                        <span
                            v-if="form.backgrounds.length"
                            class="text-sm font-medium"
                        >
                            {{ form.backgrounds.length }} fichier(s)
                            sélectionné(s)
                        </span>
                        <input
                            ref="fileInput"
                            type="file"
                            multiple
                            accept="image/*"
                            class="hidden"
                            @change="onFileInputChange"
                        />
                    </label>
                    <InputError :message="form.errors.backgrounds" />

                    <div class="flex items-center gap-4">
                        <Button
                            type="submit"
                            :disabled="
                                form.processing || !form.backgrounds.length
                            "
                        >
                            Importer
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>

        <div v-if="episodes.length" class="flex flex-col gap-3">
            <Card v-for="episode in episodes" :key="episode.id">
                <CardContent class="flex items-center gap-4">
                    <img
                        v-if="episode.background_url"
                        :src="episode.background_url"
                        :alt="`Épisode ${episode.number}`"
                        class="h-16 w-28 rounded-md object-cover"
                    />
                    <div v-else class="h-16 w-28 rounded-md bg-muted" />

                    <span class="font-medium"
                        >Épisode {{ episode.number }}</span
                    >

                    <div class="ml-auto flex items-center gap-2">
                        <Button
                            variant="destructive"
                            size="sm"
                            @click="removeEpisode(episode)"
                        >
                            Supprimer
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </div>

        <Card v-else>
            <CardHeader>
                <CardTitle>Aucun épisode pour le moment</CardTitle>
            </CardHeader>
        </Card>
    </div>
</template>
