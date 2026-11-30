<?php

namespace App\Console\Commands;

use App\Enums\ReturnStatus;
use App\Models\Returns\ReturnRequest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

final class PruneReturnDraftsCommand extends Command
{
    protected $signature = 'returns:prune-drafts {--hours=48 : Age in hours to prune}';

    protected $description = 'Prune abandoned return request drafts and clean up uploaded evidence';

    public function handle(): int
    {
        $hours = (int) $this->option('hours');
        $threshold = now()->subHours($hours);

        $staleDrafts = ReturnRequest::where('status', ReturnStatus::Draft)
            ->where('created_at', '<', $threshold)
            ->with('images')
            ->get();

        $count = 0;
        foreach ($staleDrafts as $draft) {
            foreach ($draft->images as $image) {
                if ($image->path && Storage::disk('public')->exists($image->path)) {
                    Storage::disk('public')->delete($image->path);
                }
            }
            Storage::disk('public')->deleteDirectory("returns/{$draft->id}");
            $draft->delete();
            $count++;
        }

        $this->info("Pruned {$count} stale return request draft(s).");

        return self::SUCCESS;
    }
}
