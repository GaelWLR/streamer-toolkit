<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { create, edit, index, show } from '@/routes/series';
import type { Series } from '@/types';

type Props = {
    series: Series[];
};

defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Séries', href: index() }],
    },
});
</script>

<template>
    <Head title="Séries" />

    <div class="flex flex-col gap-6">
        <div class="flex items-center justify-between gap-4">
            <Heading
                title="Séries"
                description="Gérez les séries de vignettes et leur thème"
            />
            <Button as-child>
                <Link :href="create()">Créer une série</Link>
            </Button>
        </div>

        <div
            v-if="series.length"
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
        >
            <Card v-for="item in series" :key="item.id">
                <CardHeader>
                    <CardTitle>{{ item.name }}</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-sm text-muted-foreground">
                        {{ item.episodes_count }} épisode(s)
                    </p>
                </CardContent>
                <CardFooter class="gap-2">
                    <Button as-child variant="secondary">
                        <Link :href="show(item)">Voir la série</Link>
                    </Button>
                    <Button as-child variant="outline">
                        <Link :href="edit(item)">Modifier</Link>
                    </Button>
                </CardFooter>
            </Card>
        </div>

        <Card v-else>
            <CardHeader>
                <CardTitle>Aucune série pour le moment</CardTitle>
            </CardHeader>
            <CardContent>
                <Button as-child>
                    <Link :href="create()">Créer une série</Link>
                </Button>
            </CardContent>
        </Card>
    </div>
</template>
