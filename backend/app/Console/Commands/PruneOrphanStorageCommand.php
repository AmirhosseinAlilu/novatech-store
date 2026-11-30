<?php

namespace App\Console\Commands;

use App\Models\BlogPost;
use App\Models\ProductImage;
use App\Models\ReviewImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneOrphanStorageCommand extends Command
{
    protected $signature = 'storage:prune-orphans {--dry-run : Report orphans without deleting}';
    protected $description = 'Find and remove orphaned files from public storage that have no corresponding database record';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $disk = Storage::disk('public');

        $this->info($dryRun ? 'Scanning for orphaned files (DRY RUN)...' : 'Scanning and pruning orphaned files...');

        // 1. Collect all known valid referenced paths from DB
        $referenced = collect();

        // Product images
        $referenced = $referenced->merge(ProductImage::query()->pluck('path')->filter());

        // Blog featured images
        $referenced = $referenced->merge(BlogPost::query()->pluck('featured_image_path')->filter());

        // Blog post content blocks
        BlogPost::query()->whereNotNull('blocks')->chunk(100, function ($posts) use (&$referenced) {
            foreach ($posts as $post) {
                $blocks = (array) $post->blocks;
                foreach ($blocks as $block) {
                    if (is_array($block) && ($block['type'] ?? '') === 'image' && ! empty($block['data']['path'])) {
                        $referenced->push($block['data']['path']);
                    }
                }
            }
        });

        // Review images (path and thumb_path)
        $reviewPaths = ReviewImage::query()->pluck('path')->filter();
        $reviewThumbs = ReviewImage::query()->pluck('thumb_path')->filter();
        $referenced = $referenced->merge($reviewPaths)->merge($reviewThumbs);

        $referencedSet = array_flip($referenced->unique()->values()->all());

        // 2. Scan directories
        $directories = ['blog', 'reviews', 'products', 'catalog'];
        $scannedCount = 0;
        $orphanCount = 0;
        $reclaimedBytes = 0;

        foreach ($directories as $dir) {
            if (! $disk->exists($dir)) {
                continue;
            }

            $allFiles = $disk->allFiles($dir);
            foreach ($allFiles as $filePath) {
                if (basename($filePath) === '.gitignore' || str_starts_with(basename($filePath), '.')) {
                    continue;
                }

                $scannedCount++;

                // Check if file is in referenced set
                if (! isset($referencedSet[$filePath])) {
                    $orphanCount++;
                    $fileSize = (int) ($disk->size($filePath) ?? 0);
                    $reclaimedBytes += $fileSize;

                    if ($dryRun) {
                        $this->line(sprintf('  [DRY RUN] Would delete: %s (%d KB)', $filePath, round($fileSize / 1024)));
                    } else {
                        $disk->delete($filePath);
                        $this->line(sprintf('  Deleted orphan: %s (%d KB)', $filePath, round($fileSize / 1024)));
                    }
                }
            }
        }

        $this->newLine();
        $this->info(sprintf(
            'Scan complete: %d files scanned. %d orphans %s. Reclaimed space: %d KB.',
            $scannedCount,
            $orphanCount,
            $dryRun ? 'identified' : 'pruned',
            round($reclaimedBytes / 1024)
        ));

        return self::SUCCESS;
    }
}
