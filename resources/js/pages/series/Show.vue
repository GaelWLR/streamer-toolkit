<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { index, show } from '@/routes/series';
import type { Series } from '@/types';

type Props = {
    series: Series;
};

defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: 'Séries', href: index() },
            { title: props.series.name, href: show(props.series) },
        ],
    }),
});
</script>

<template>
    <Head :title="series.name" />

    <div class="flex flex-col gap-6">
        <Heading :title="series.name" :description="series.title" />

        <Button as-child variant="secondary" class="w-fit">
            <Link :href="index()">Retour aux séries</Link>
        </Button>
    </div>
</template>
