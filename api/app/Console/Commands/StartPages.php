<?php

namespace App\Console\Commands;

use App\Desk\Desk;
use App\Enums\PageStatus;
use App\Models\Page;
use App\Models\Prompt;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

final class StartPages extends Command
{
    protected $signature = 'pages:start
        {--prompt= : Write them with this version of the prompt}
        {--from=1 : The first page}
        {--to= : The last page}
        {--again : Also the pages that are held or live already}';

    protected $description = 'Put pages in the queue to be written';

    public function handle(Desk $desk): int
    {
        $pages = Page::query()
            ->where('id', '>=', (int) $this->option('from'))
            ->when($this->option('to'), fn (Builder $query, $to) => $query->where('id', '<=', (int) $to))
            ->when(! $this->option('again'), fn (Builder $query) => $query->where('status', PageStatus::New));

        if ($this->option('prompt') !== null) {
            $prompt = Prompt::query()->where('version', (int) $this->option('prompt'))->firstOrFail();
            (clone $pages)->update(['prompt_id' => $prompt->id]);
        }

        $started = 0;
        $pages->select('id')->chunkById(500, function ($chunk) use ($desk, &$started): void {
            $ids = $chunk->pluck('id')->all();
            $started += $this->option('again') ? $desk->start(...$ids) : $desk->startNew(...$ids);
        });
        $this->info("{$started} pages are on their way.");

        return self::SUCCESS;
    }
}
