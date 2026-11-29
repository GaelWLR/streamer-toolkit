<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';

const name = usePage().props.name;
</script>

<template>
    <Head />

    <div
        class="flex min-h-svh flex-col bg-background text-foreground lg:h-svh lg:min-h-0"
    >
        <header class="flex shrink-0 items-center justify-between p-4 md:p-6">
            <span class="font-display text-xl tracking-wide uppercase">{{
                name
            }}</span>

            <nav class="flex items-center gap-2">
                <Button v-if="$page.props.auth.user" as-child>
                    <Link :href="dashboard()">Tableau de bord</Link>
                </Button>
                <template v-else>
                    <Button as-child variant="ghost">
                        <Link :href="login()">Connexion</Link>
                    </Button>
                    <Button as-child>
                        <Link :href="register()">Créer un compte</Link>
                    </Button>
                </template>
            </nav>
        </header>

        <main
            class="mx-auto grid min-h-0 w-full max-w-7xl flex-1 items-center gap-10 p-4 md:p-6 lg:grid-cols-2 lg:gap-12"
        >
            <div class="flex flex-col gap-6">
                <h1
                    class="font-display text-4xl leading-[0.95] tracking-wide uppercase sm:text-5xl xl:text-6xl"
                >
                    Une miniature<br />
                    par épisode,<br />
                    en une fois.
                </h1>

                <p class="max-w-xl text-muted-foreground lg:text-lg">
                    Définissez la présentation d'une série une seule fois.
                    Déposez les images de fond de vos épisodes, et
                    {{ name }} génère toutes les miniatures. Changez une
                    couleur, une police ou la mise en page : seules les
                    miniatures concernées sont refaites.
                </p>
            </div>

            <div
                class="@container relative aspect-video w-full overflow-hidden rounded-xl border bg-muted"
                aria-hidden="true"
            >
                <div
                    class="absolute inset-0 bg-foreground/90"
                    style="clip-path: polygon(0 0, 60% 0, 6% 100%, 0 100%)"
                ></div>
                <div
                    class="absolute inset-0 flex flex-col justify-start p-[4%] font-display text-background uppercase"
                >
                    <span class="text-[9cqw] leading-none tracking-wide">{{
                        name
                    }}</span>
                    <span class="mt-[3%] text-[3cqw] leading-none opacity-80"
                        >Épisode</span
                    >
                    <span class="text-[12cqw] leading-none">01</span>
                </div>
            </div>
        </main>
    </div>
</template>
