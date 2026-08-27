<?php

use App\Jobs\RenderThumbnail;
use App\Models\Episode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

it('queues render jobs without overriding the configured connection', function () {
    Queue::fake();

    RenderThumbnail::dispatch(Episode::factory()->create());

    Queue::assertPushed(fn (RenderThumbnail $job) => $job->connection === null && $job->queue === null);
});
