<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class BatchImportController extends Controller
{
    public function getStatus(Request $request)
    {
        $lastImportedId = Cache::get('last_imported_post_id', 0);
        $lastImportTime = Cache::get('last_import_time');
        $totalImported = Cache::get('total_imported_count', 0);

        $schedulerStatus = $this->checkSchedulerStatus();

        return response()->json([
            'success' => true,
            'data' => [
                'batch_import' => [
                    'last_imported_id' => $lastImportedId,
                    'last_import_time' => $lastImportTime,
                    'total_imported_posts' => $totalImported,
                    'batch_size' => 50,
                    'interval' => '3 minutes',
                    'next_import_estimated' => $lastImportTime ?
                        \Carbon\Carbon::parse($lastImportTime)->addMinutes(3)->format('Y-m-d H:i:s') : null
                ],
                'scheduler_status' => $schedulerStatus,
                'system' => [
                    'total_posts_in_system' => \App\Models\Post::count(),
                    'external_posts_count' => \App\Models\Post::whereNotNull('external_id')->count()
                ]
            ]
        ]);
    }

    public function triggerImport(Request $request)
    {
        $type = $request->get('type', 'incremental');
        $batchSize = $request->get('batch_size', 50);

        try {
            if ($type === 'incremental') {
                Artisan::call('posts:import-external', [
                    '--incremental' => true,
                    '--batch-size' => $batchSize
                ]);
            } else {
                Artisan::call('posts:import-external', [
                    '--batch-size' => $batchSize
                ]);
            }

            $output = Artisan::output();

            return response()->json([
                'success' => true,
                'message' => 'Batch import triggered successfully',
                'type' => $type,
                'batch_size' => $batchSize,
                'output' => $output
            ]);

        } catch (\Exception $e) {
            Log::error('Manual batch import failed', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to trigger batch import',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getStatistics(Request $request)
    {
        $today = now()->format('Y-m-d');
        $lastWeek = now()->subDays(7)->format('Y-m-d');

        $stats = [
            'daily' => [
                'imported' => \App\Models\Post::whereDate('created_at', $today)
                    ->whereNotNull('external_id')
                    ->count(),
                'total' => \App\Models\Post::whereDate('created_at', $today)->count()
            ],
            'weekly' => [
                'imported' => \App\Models\Post::whereDate('created_at', '>=', $lastWeek)
                    ->whereNotNull('external_id')
                    ->count(),
                'total' => \App\Models\Post::whereDate('created_at', '>=', $lastWeek)->count()
            ],
            'overall' => [
                'imported' => \App\Models\Post::whereNotNull('external_id')->count(),
                'total' => \App\Models\Post::count(),
                'import_ratio' => \App\Models\Post::count() > 0 ?
                    round((\App\Models\Post::whereNotNull('external_id')->count() / \App\Models\Post::count()) * 100, 2) : 0
            ]
        ];

        return response()->json([
            'success' => true,
            'data' => $stats
        ]);
    }

    private function checkSchedulerStatus(): array
    {
        $lastExecutionTime = Cache::get('scheduler_last_run');

        return [
            'last_execution' => $lastExecutionTime,
            'status' => $lastExecutionTime && now()->diffInMinutes($lastExecutionTime) < 10 ? 'running' : 'unknown',
            'next_expected' => now()->addMinutes(3)->format('Y-m-d H:i:s')
        ];
    }
}
