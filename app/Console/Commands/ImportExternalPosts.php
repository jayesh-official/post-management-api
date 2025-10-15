<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Models\User;
use App\Services\ExternalPostService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class ImportExternalPosts extends Command
{
    protected $signature = 'posts:import-external
                            {--incremental : Use incremental import}
                            {--batch-size=50 : Number of records to import per batch}';

    protected $description = 'Import posts from external API in batches';

    protected $externalPostService;
    protected $batchSize;

    public function __construct(ExternalPostService $externalPostService)
    {
        parent::__construct();
        $this->externalPostService = $externalPostService;
    }

    public function handle()
    {
        $this->batchSize = (int) $this->option('batch-size');
        $incremental = $this->option('incremental');

        $this->info("Starting external posts import...");
        $this->info("Mode: " . ($incremental ? "Incremental" : "Full"));
        $this->info("Batch size: {$this->batchSize}");

        // Update scheduler last run time
        Cache::put('scheduler_last_run', now(), now()->addMinutes(10));

        if ($incremental) {
            $this->incrementalImport();
        } else {
            $this->fullImport();
        }

        $this->info("Import process completed.");
        return 0;
    }

    protected function fullImport()
    {
        $page = 1;
        $totalImported = 0;

        do {
            $this->info("Fetching batch page {$page}...");

            $result = $this->externalPostService->fetchPosts($this->batchSize, $page);

            if (!$result['success']) {
                $this->error("Failed to fetch posts for page {$page}");
                break;
            }

            $posts = $result['data'];

            if (empty($posts)) {
                $this->info("No more posts to import.");
                break;
            }

            $importedInBatch = $this->processBatch($posts, $page);
            $totalImported += $importedInBatch;

            $this->info("Imported {$importedInBatch} posts from page {$page}");

            $page++;

            sleep(1);

        } while (!empty($posts));

        // Update total count
        $currentTotal = Cache::get('total_imported_count', 0);
        Cache::put('total_imported_count', $currentTotal + $totalImported, now()->addDays(30));

        $this->info("Full import completed. Total imported: {$totalImported}");
    }

    protected function incrementalImport()
    {
        $lastImportedId = $this->getLastImportedId();

        $this->info("Last imported post ID: " . ($lastImportedId ?: 'None'));

        $checkResult = $this->externalPostService->checkForNewPosts($lastImportedId);

        if (!$checkResult['success']) {
            $this->error("Failed to check for new posts");
            return;
        }

        if (!$checkResult['has_new_posts']) {
            $this->info("No new posts available for import.");
            return;
        }

        $this->info("New posts available. Starting incremental import...");

        $batchNumber = 1;
        $totalImported = 0;

        do {
            $this->info("Fetching incremental batch {$batchNumber}...");

            $result = $this->externalPostService->fetchIncrementalPosts(
                $lastImportedId,
                $this->batchSize
            );

            if (!$result['success']) {
                $this->error("Failed to fetch incremental posts for batch {$batchNumber}");
                break;
            }

            $posts = $result['data'];

            if (empty($posts)) {
                $this->info("No more new posts to import.");
                break;
            }

            $importedInBatch = $this->processBatch($posts, $batchNumber, true);
            $totalImported += $importedInBatch;

            if ($importedInBatch > 0) {
                $newLastId = $this->getMaxIdFromBatch($posts);
                $this->updateLastImportedId($newLastId);
                $lastImportedId = $newLastId;
            }

            $this->info("Imported {$importedInBatch} new posts in batch {$batchNumber}");
            $this->info("Last imported ID updated to: {$lastImportedId}");

            $batchNumber++;

            sleep(1);

        } while (!empty($posts) && count($posts) >= $this->batchSize);

        // Update total count and last import time
        $currentTotal = Cache::get('total_imported_count', 0);
        Cache::put('total_imported_count', $currentTotal + $totalImported, now()->addDays(30));
        Cache::put('last_import_time', now(), now()->addDays(30));

        $this->info("Incremental import completed. Total new posts imported: {$totalImported}");
    }

    protected function processBatch(array $posts, $batchNumber, $isIncremental = false): int
    {
        $importedCount = 0;
        $systemUser = $this->getSystemUser();

        foreach ($posts as $externalPost) {
            try {
                $existingPost = Post::where('external_id', $externalPost['id'])->first();

                if ($existingPost) {
                    if ($isIncremental) {
                        $this->warn("Post with external ID {$externalPost['id']} already exists, skipping...");
                    }
                    continue;
                }

                Post::create([
                    'title' => $this->truncateTitle($externalPost['title']),
                    'content' => $externalPost['body'],
                    'author' => 'External Author ' . $externalPost['userId'],
                    'category' => $this->getCategoryFromUserId($externalPost['userId']),
                    'external_id' => $externalPost['id'],
                    'user_id' => $systemUser->id,
                    'published_at' => now()->subDays(rand(1, 30)),
                ]);

                $importedCount++;
                $this->info("✅ Imported post: {$externalPost['title']}");

            } catch (\Exception $e) {
                Log::error('Failed to import post', [
                    'external_id' => $externalPost['id'],
                    'batch' => $batchNumber,
                    'error' => $e->getMessage()
                ]);
                $this->error("❌ Failed to import post {$externalPost['id']}: {$e->getMessage()}");
            }
        }

        Log::info('Batch import completed', [
            'batch_number' => $batchNumber,
            'batch_size' => count($posts),
            'imported_count' => $importedCount,
            'incremental' => $isIncremental,
            'timestamp' => now()
        ]);

        return $importedCount;
    }

    protected function getSystemUser()
    {
        return User::firstOrCreate(
            ['email' => 'system@example.com'],
            [
                'name' => 'System Import User',
                'password' => bcrypt(uniqid() . time())
            ]
        );
    }

    protected function getLastImportedId(): int
    {
        return Cache::get('last_imported_post_id', 0);
    }

    protected function updateLastImportedId($id): void
    {
        Cache::put('last_imported_post_id', $id, now()->addDays(30));
    }

    protected function getMaxIdFromBatch(array $posts): int
    {
        return max(array_column($posts, 'id'));
    }

    protected function truncateTitle(string $title): string
    {
        return strlen($title) > 255 ? substr($title, 0, 252) . '...' : $title;
    }

    protected function getCategoryFromUserId(int $userId): string
    {
        $categories = ['Technology', 'Science', 'Arts', 'Business', 'Health', 'Education'];
        return $categories[$userId % count($categories)];
    }
}
