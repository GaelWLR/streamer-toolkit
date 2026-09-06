<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import {
    destroy,
    edit as editEpisode,
    store as storeEpisode,
    upload,
} from '@/routes/episodes';
import { edit, index, show } from '@/routes/series';
import {
    download as downloadSeriesRenders,
    status as fetchRenderStatus,
    store as storeRenders,
} from '@/routes/series/renders';
import type { Episode, EpisodeStatus, RenderStatus, Series } from '@/types';

const STATUS_LABELS: Record<RenderStatus, string> = {
    pending: 'En cours',
    done: 'Généré',
    failed: 'Échec',
    stale: 'À régénérer',
    stalled: 'Interrompu',
    missing: 'À générer',
};

const STATUS_VARIANTS: Record<
    RenderStatus,
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    pending: 'secondary',
    done: 'default',
    failed: 'destructive',
    stale: 'outline',
    stalled: 'destructive',
    missing: 'outline',
};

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

function addEpisode() {
    router.post(storeEpisode(props.series).url);
}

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
    router.delete(destroy(episode).url, {
        preserveScroll: true,
        onSuccess: () => poll(),
    });
}

function submit() {
    form.post(upload(props.series).url, {
        forceFormData: true,
        onSuccess: () => {
            form.reset();

            if (fileInput.value) {
                fileInput.value.value = '';
            }

            poll();
        },
    });
}

const statuses = ref<EpisodeStatus[] | null>(null);
const statusError = ref<string | null>(null);
const generating = ref(false);
let pollTimer: ReturnType<typeof setTimeout> | null = null;

const staleCount = computed(
    () =>
        statuses.value?.filter(
            (episodeStatus) => episodeStatus.status !== 'done',
        ).length ?? 0,
);

const hasPending = computed(
    () =>
        statuses.value?.some(
            (episodeStatus) => episodeStatus.status === 'pending',
        ) ?? false,
);

const hasAnyDownload = computed(
    () =>
        statuses.value?.some((episodeStatus) => episodeStatus.download_url) ??
        false,
);

function statusFor(episode: Episode): EpisodeStatus | undefined {
    return statuses.value?.find(
        (episodeStatus) => episodeStatus.id === episode.id,
    );
}

async function fetchStatuses() {
    const response = await fetch(fetchRenderStatus(props.series).url, {
        headers: { Accept: 'application/json' },
    });

    if (!response.ok) {
        throw new Error(`Statut ${response.status}`);
    }

    const data = await response.json();
    statuses.value = data.episodes;
    statusError.value = null;
}

function poll() {
    fetchStatuses()
        .catch((error: unknown) => {
            statusError.value =
                error instanceof Error ? error.message : String(error);
        })
        .finally(() => {
            if (pollTimer) {
                clearTimeout(pollTimer);
                pollTimer = null;
            }

            if (hasPending.value && !statusError.value) {
                pollTimer = setTimeout(poll, 2000);
            }
        });
}

function generate(force = false) {
    if (!force && hasPending.value) {
        return;
    }

    generating.value = true;
    router.post(
        storeRenders(props.series).url,
        { force },
        {
            preserveScroll: true,
            onFinish: () => {
                generating.value = false;
                poll();
            },
        },
    );
}

onMounted(() => {
    poll();
});

onBeforeUnmount(() => {
    if (pollTimer) {
        clearTimeout(pollTimer);
    }
});
</script>

<template>
    <Head :title="series.name" />

    <div class="flex flex-col gap-6">
        <div class="flex items-center justify-between gap-4">
            <Heading :title="series.name" :description="series.title" />
            <div class="flex items-center gap-2">
                <Button as-child>
                    <Link :href="edit(series)">Modifier la série</Link>
                </Button>
                <Button as-child variant="secondary">
                    <Link :href="index()">Retour aux séries</Link>
                </Button>
            </div>
        </div>

        <Alert v-if="statusError" variant="destructive">
            <AlertTitle>État des miniatures indisponible</AlertTitle>
            <AlertDescription>
                <span>
                    Impossible de récupérer l’état des miniatures ({{
                        statusError
                    }}). Les badges affichés peuvent être périmés.
                </span>
                <Button size="sm" variant="secondary" @click="poll()">
                    Réessayer
                </Button>
            </AlertDescription>
        </Alert>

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
                        <Button
                            type="button"
                            variant="secondary"
                            @click="addEpisode"
                        >
                            Ajouter un épisode
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>

        <div v-if="episodes.length" class="flex flex-col gap-3">
            <div class="flex items-center justify-between gap-4">
                <p class="text-sm text-muted-foreground">
                    {{ staleCount }}
                    {{ staleCount > 1 ? 'miniatures' : 'miniature' }} à mettre à
                    jour
                </p>
                <div class="flex flex-col items-end gap-1">
                    <div class="flex items-center gap-2">
                        <Button
                            v-if="hasAnyDownload"
                            as-child
                            variant="secondary"
                        >
                            <a :href="downloadSeriesRenders(series).url">
                                Tout télécharger
                            </a>
                        </Button>
                        <Button
                            variant="secondary"
                            :disabled="generating"
                            @click="generate(true)"
                        >
                            Tout régénérer
                        </Button>
                        <Button
                            :disabled="generating || hasPending"
                            @click="generate()"
                        >
                            <Spinner
                                v-if="generating || hasPending"
                                class="size-4"
                            />
                            Générer
                        </Button>
                    </div>
                    <p
                        v-if="hasAnyDownload && staleCount > 0"
                        class="text-xs text-muted-foreground"
                    >
                        {{ staleCount }}
                        {{
                            staleCount > 1
                                ? 'miniatures ne seront pas incluses'
                                : 'miniature ne sera pas incluse'
                        }}
                        dans le zip (voir le manifeste inclus)
                    </p>
                </div>
            </div>

            <Card v-for="episode in episodes" :key="episode.id">
                <CardContent class="flex items-center gap-4">
                    <Link
                        :href="editEpisode(episode)"
                        class="flex flex-1 items-center gap-4"
                    >
                        <img
                            v-if="episode.background_url"
                            :src="episode.background_url"
                            :alt="`Épisode ${episode.number}`"
                            class="h-16 w-28 rounded-md object-cover"
                        />
                        <div v-else class="h-16 w-28 rounded-md bg-muted" />

                        <div class="flex flex-col gap-1">
                            <span class="font-medium"
                                >Épisode {{ episode.number }}</span
                            >
                            <span
                                v-if="statusFor(episode)?.error"
                                class="text-sm text-destructive"
                            >
                                {{ statusFor(episode)?.error }}
                            </span>
                        </div>
                    </Link>

                    <div class="flex items-center gap-2">
                        <Badge
                            v-if="statusFor(episode)"
                            :variant="
                                STATUS_VARIANTS[statusFor(episode)!.status]
                            "
                        >
                            <Spinner
                                v-if="statusFor(episode)?.status === 'pending'"
                                class="size-3"
                            />
                            {{ STATUS_LABELS[statusFor(episode)!.status] }}
                        </Badge>
                        <Button
                            v-if="statusFor(episode)?.download_url"
                            as-child
                            variant="secondary"
                            size="sm"
                        >
                            <a
                                :href="statusFor(episode)!.download_url!"
                                :download="`episode-${episode.number}.png`"
                                >Télécharger</a
                            >
                        </Button>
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
