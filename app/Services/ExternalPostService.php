<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ExternalPostService
{
    protected $baseUrl = 'https://jsonplaceholder.typicode.com';

    public function fetchPosts($limit = 50, $page = 1)
    {
        try {
            $response = Http::timeout(30)->get("{$this->baseUrl}/posts", [
                '_limit' => $limit,
                '_page' => $page
            ]);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'data' => $response->json(),
                    'page' => $page,
                    'limit' => $limit
                ];
            }

            Log::error('External API request failed', [
                'status' => $response->status(),
                'body' => $response->body()
            ]);

            return [
                'success' => false,
                'error' => 'API request failed',
                'data' => []
            ];

        } catch (\Exception $e) {
            Log::error('External API exception', [
                'message' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'data' => []
            ];
        }
    }

    public function fetchIncrementalPosts($lastImportedId = 0, $limit = 50)
    {
        try {
            $response = Http::timeout(30)->get("{$this->baseUrl}/posts", [
                '_limit' => $limit,
                'id_gte' => $lastImportedId + 1
            ]);

            if ($response->successful()) {
                $posts = $response->json();

                return [
                    'success' => true,
                    'data' => $posts,
                    'total_fetched' => count($posts),
                    'last_id' => $lastImportedId
                ];
            }

            return [
                'success' => false,
                'error' => 'API request failed',
                'data' => []
            ];

        } catch (\Exception $e) {
            Log::error('Incremental fetch failed', [
                'message' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'data' => []
            ];
        }
    }

    public function checkForNewPosts($lastImportedId = 0)
    {
        try {
            $response = Http::timeout(30)->get("{$this->baseUrl}/posts", [
                '_limit' => 1,
                'id_gte' => $lastImportedId + 1,
                '_sort' => 'id',
                '_order' => 'desc'
            ]);

            if ($response->successful()) {
                $posts = $response->json();
                $hasNewPosts = !empty($posts);

                return [
                    'success' => true,
                    'has_new_posts' => $hasNewPosts,
                    'total_available' => $hasNewPosts ? 'unknown' : 0
                ];
            }

            return [
                'success' => false,
                'has_new_posts' => false
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'has_new_posts' => false,
                'error' => $e->getMessage()
            ];
        }
    }
}
