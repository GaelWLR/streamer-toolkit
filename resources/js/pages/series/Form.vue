<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Head } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { index, store, update } from '@/routes/series';
import type {
    ColorRoles,
    FontOption,
    FontRoles,
    LayoutOption,
    Series,
} from '@/types';

type Props = {
    layouts: LayoutOption[];
    fonts: FontOption[];
    series?: Series;
};

const props = defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: 'Séries', href: index() },
            {
                title: props.series ? 'Modifier la série' : 'Créer une série',
                href: '#',
            },
        ],
    }),
});

function rolesFor(
    roles: string[],
    previous: Record<string, string>,
    fallback: (role: string) => string,
): Record<string, string> {
    return Object.fromEntries(
        roles.map((role) => [role, previous[role] ?? fallback(role)]),
    );
}

const defaultColor = () => '#000000';
const defaultFont = () => props.fonts[0]?.key ?? '';
const titlePlaceholder = 'Blue Prince — Épisode {{ number }}';
const descriptionPlaceholder =
    'Épisode {{ number }} de Blue Prince.\n\nRetrouvez la série complète en playlist.';

const initialLayout =
    props.layouts.find(
        (layout) =>
            layout.slug ===
            (props.series?.layout_slug ?? props.layouts[0]?.slug),
    ) ?? props.layouts[0];

const form = useForm({
    name: props.series?.name ?? '',
    title: props.series?.title ?? '',
    layout_slug: initialLayout?.slug ?? '',
    color_roles: rolesFor(
        initialLayout?.colorRoles ?? [],
        props.series?.color_roles ?? {},
        defaultColor,
    ) as ColorRoles,
    font_roles: rolesFor(
        initialLayout?.fontRoles ?? [],
        props.series?.font_roles ?? {},
        defaultFont,
    ) as FontRoles,
    video_title_template: props.series?.video_title_template ?? '',
    video_description_template: props.series?.video_description_template ?? '',
});

const selectedLayout = computed(() =>
    props.layouts.find((layout) => layout.slug === form.layout_slug),
);

watch(
    () => form.layout_slug,
    () => {
        if (!selectedLayout.value) {
            return;
        }

        form.color_roles = rolesFor(
            selectedLayout.value.colorRoles,
            form.color_roles,
            defaultColor,
        );
        form.font_roles = rolesFor(
            selectedLayout.value.fontRoles,
            form.font_roles,
            defaultFont,
        );
    },
);

function submit() {
    if (props.series) {
        form.put(update(props.series).url);
    } else {
        form.post(store().url);
    }
}
</script>

<template>
    <Head :title="series ? 'Modifier la série' : 'Créer une série'" />

    <div class="flex flex-col gap-6">
        <Heading
            :title="series ? 'Modifier la série' : 'Créer une série'"
            description="Choisissez la mise en page et le thème de la série"
        />

        <form class="flex max-w-2xl flex-col gap-6" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="name">Nom</Label>
                <Input id="name" v-model="form.name" />
                <InputError :message="form.errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="title">Titre affiché</Label>
                <Input id="title" v-model="form.title" />
                <InputError :message="form.errors.title" />
            </div>

            <div class="grid gap-2">
                <Label for="layout_slug">Mise en page</Label>
                <Select v-model="form.layout_slug">
                    <SelectTrigger id="layout_slug" class="w-full">
                        <SelectValue placeholder="Choisir une mise en page" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="layout in layouts"
                            :key="layout.slug"
                            :value="layout.slug"
                        >
                            {{ layout.slug }} ({{ layout.width }}×{{
                                layout.height
                            }})
                        </SelectItem>
                    </SelectContent>
                </Select>
                <InputError :message="form.errors.layout_slug" />
            </div>

            <div
                v-if="selectedLayout && selectedLayout.colorRoles.length"
                class="grid gap-4"
            >
                <Heading variant="small" title="Couleurs" />
                <div
                    v-for="role in selectedLayout.colorRoles"
                    :key="role"
                    class="grid gap-2"
                >
                    <Label :for="`color-${role}`">{{ role }}</Label>
                    <div class="flex items-center gap-2">
                        <input
                            :id="`color-${role}`"
                            v-model="form.color_roles[role]"
                            type="color"
                            class="h-9 w-12 shrink-0 rounded-md border border-input p-1"
                        />
                        <Input
                            v-model="form.color_roles[role]"
                            class="flex-1"
                        />
                    </div>
                    <InputError :message="form.errors[`color_roles.${role}`]" />
                </div>
            </div>

            <div
                v-if="selectedLayout && selectedLayout.fontRoles.length"
                class="grid gap-4"
            >
                <Heading variant="small" title="Polices" />
                <div
                    v-for="role in selectedLayout.fontRoles"
                    :key="role"
                    class="grid gap-2"
                >
                    <Label :for="`font-${role}`">{{ role }}</Label>
                    <Select v-model="form.font_roles[role]">
                        <SelectTrigger :id="`font-${role}`" class="w-full">
                            <SelectValue placeholder="Choisir une police" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="font in fonts"
                                :key="font.key"
                                :value="font.key"
                            >
                                {{ font.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError :message="form.errors[`font_roles.${role}`]" />
                </div>
            </div>

            <div class="grid gap-2">
                <Label for="video_title_template">Titre de la vidéo</Label>
                <Input
                    id="video_title_template"
                    v-model="form.video_title_template"
                    :placeholder="titlePlaceholder"
                />
                <p class="text-sm text-muted-foreground">
                    Variable disponible : <code v-pre>{{ number }}</code>
                </p>
                <InputError :message="form.errors.video_title_template" />
            </div>

            <div class="grid gap-2">
                <Label for="video_description_template"
                    >Description de la vidéo</Label
                >
                <Textarea
                    id="video_description_template"
                    v-model="form.video_description_template"
                    rows="4"
                    :placeholder="descriptionPlaceholder"
                />
                <p class="text-sm text-muted-foreground">
                    Variable disponible : <code v-pre>{{ number }}</code>
                </p>
                <InputError :message="form.errors.video_description_template" />
            </div>

            <div class="flex items-center gap-4">
                <Button type="submit" :disabled="form.processing">
                    Enregistrer
                </Button>
            </div>
        </form>
    </div>
</template>
