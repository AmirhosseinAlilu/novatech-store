<?php

namespace App\Services\Search;

use App\Exceptions\Search\MeiliIndexNotFoundException;
use App\Exceptions\Search\MeiliRejectedException;
use App\Exceptions\Search\MeiliUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class MeiliClient
{
    private string $host;
    private ?string $searchKey;
    private ?string $adminKey;

    public function __construct(
        ?string $host = null,
        ?string $searchKey = null,
        ?string $adminKey = null,
    ) {
        $this->host = rtrim($host ?? (string) config('search.meili.host', 'http://127.0.0.1:7700'), '/');
        $this->searchKey = $searchKey ?? config('search.meili.search_key');
        $this->adminKey = $adminKey ?? config('search.meili.admin_key');
    }

    public function health(): array
    {
        return $this->request('GET', '/health', [], [], 'search');
    }

    public function version(): array
    {
        return $this->request('GET', '/version', [], [], 'search');
    }

    public function search(string $index, string $q, array $params = []): array
    {
        $body = array_merge(['q' => $q], $params);
        $timeout = (float) config('search.meili.timeouts.search', 0.3);

        return $this->request('POST', "/indexes/{$index}/search", $body, [], 'search', $timeout);
    }

    public function multiSearch(array $queries): array
    {
        $timeout = (float) config('search.meili.timeouts.search', 0.3);

        return $this->request('POST', '/multi-search', ['queries' => $queries], [], 'search', $timeout);
    }

    public function getDocuments(string $index, array $params = []): array
    {
        $timeout = (float) config('search.meili.timeouts.admin', 5.0);

        return $this->request('GET', "/indexes/{$index}/documents", [], $params, 'admin', $timeout);
    }

    public function addDocuments(string $index, array $documents, ?string $primaryKey = 'id'): array
    {
        $query = $primaryKey !== null ? ['primaryKey' => $primaryKey] : [];
        $timeout = (float) config('search.meili.timeouts.batch', 15.0);

        return $this->request('POST', "/indexes/{$index}/documents", $documents, $query, 'admin', $timeout);
    }

    public function deleteDocuments(string $index, array $ids): array
    {
        $timeout = (float) config('search.meili.timeouts.admin', 5.0);

        return $this->request('POST', "/indexes/{$index}/documents/delete-batch", $ids, [], 'admin', $timeout);
    }

    public function createIndex(string $index, ?string $primaryKey = 'id'): array
    {
        $body = ['uid' => $index];
        if ($primaryKey !== null) {
            $body['primaryKey'] = $primaryKey;
        }
        $timeout = (float) config('search.meili.timeouts.admin', 5.0);

        return $this->request('POST', '/indexes', $body, [], 'admin', $timeout);
    }

    public function deleteIndex(string $index): array
    {
        $timeout = (float) config('search.meili.timeouts.admin', 5.0);

        return $this->request('DELETE', "/indexes/{$index}", [], [], 'admin', $timeout);
    }

    public function updateSettings(string $index, array $settings): array
    {
        $timeout = (float) config('search.meili.timeouts.admin', 5.0);

        return $this->request('PATCH', "/indexes/{$index}/settings", $settings, [], 'admin', $timeout);
    }

    public function getSettings(string $index): array
    {
        $timeout = (float) config('search.meili.timeouts.admin', 5.0);

        return $this->request('GET', "/indexes/{$index}/settings", [], [], 'admin', $timeout);
    }

    public function swapIndexes(array $pairs): array
    {
        $timeout = (float) config('search.meili.timeouts.admin', 5.0);

        return $this->request('POST', '/swap-indexes', $pairs, [], 'admin', $timeout);
    }

    public function getTask(int $uid): array
    {
        $timeout = (float) config('search.meili.timeouts.admin', 5.0);

        return $this->request('GET', "/tasks/{$uid}", [], [], 'admin', $timeout);
    }

    public function waitForTask(int $uid, int $timeoutMs = 5000): array
    {
        $start = hrtime(true);
        $intervalMs = 100;

        while (true) {
            $task = $this->getTask($uid);
            $status = $task['status'] ?? 'unknown';

            if (in_array($status, ['succeeded', 'failed', 'canceled'], true)) {
                return $task;
            }

            $elapsedMs = (hrtime(true) - $start) / 1e6;
            if ($elapsedMs >= $timeoutMs) {
                return $task;
            }

            usleep($intervalMs * 1000);
            $intervalMs = min(500, (int) ($intervalMs * 1.5));
        }
    }

    public function listTasks(array $filters = []): array
    {
        $timeout = (float) config('search.meili.timeouts.admin', 5.0);

        return $this->request('GET', '/tasks', [], $filters, 'admin', $timeout);
    }

    public function stats(?string $index = null): array
    {
        $timeout = (float) config('search.meili.timeouts.admin', 5.0);
        $path = $index !== null ? "/indexes/{$index}/stats" : '/stats';

        return $this->request('GET', $path, [], [], 'admin', $timeout);
    }

    public function createKey(array $payload, ?string $masterKey = null): array
    {
        $timeout = (float) config('search.meili.timeouts.admin', 5.0);
        $token = $masterKey ?? $this->adminKey;

        return $this->requestWithToken('POST', '/keys', $payload, [], $token, $timeout);
    }

    public function keys(?string $masterKey = null): array
    {
        $timeout = (float) config('search.meili.timeouts.admin', 5.0);
        $token = $masterKey ?? $this->adminKey;

        return $this->requestWithToken('GET', '/keys', [], [], $token, $timeout);
    }

    private function request(
        string $method,
        string $path,
        array $body = [],
        array $query = [],
        string $keyType = 'search',
        ?float $timeout = null
    ): array {
        $token = $keyType === 'admin' ? $this->adminKey : $this->searchKey;

        return $this->requestWithToken($method, $path, $body, $query, $token, $timeout);
    }

    private function requestWithToken(
        string $method,
        string $path,
        array $body = [],
        array $query = [],
        ?string $token = null,
        ?float $timeout = null
    ): array {
        $url = $this->host . $path;
        $timeout = $timeout ?? (float) config('search.meili.timeouts.admin', 5.0);
        $connectTimeout = (float) config('search.meili.timeouts.connect', 0.1);

        try {
            $req = Http::timeout($timeout)
                ->connectTimeout($connectTimeout)
                ->acceptJson()
                ->asJson();

            if ($token !== null && $token !== '') {
                $req->withToken($token);
            }

            if (request()?->header('X-Request-ID')) {
                $req->withHeader('X-Request-ID', request()->header('X-Request-ID'));
            }

            /** @var Response $response */
            $response = match (strtoupper($method)) {
                'GET' => $req->get($url, $query),
                'POST' => $req->post($url . ($query ? '?' . http_build_query($query) : ''), $body),
                'PATCH' => $req->patch($url . ($query ? '?' . http_build_query($query) : ''), $body),
                'DELETE' => $req->delete($url, $query),
                default => throw new MeiliRejectedException("Unsupported HTTP method {$method}"),
            };

            return $this->handleResponse($response);
        } catch (ConnectionException $e) {
            throw new MeiliUnavailableException($this->redact("Meilisearch connection error: " . $e->getMessage()), 0, $e);
        } catch (Throwable $e) {
            if ($e instanceof MeiliIndexNotFoundException || $e instanceof MeiliRejectedException || $e instanceof MeiliUnavailableException) {
                throw $e;
            }
            throw new MeiliUnavailableException($this->redact("Meilisearch unavailable: " . $e->getMessage()), 0, $e);
        }
    }

    private function handleResponse(Response $response): array
    {
        $status = $response->status();
        $json = $response->json();

        if ($response->successful()) {
            return is_array($json) ? $json : [];
        }

        $errorMsg = is_array($json) ? ($json['message'] ?? $response->body()) : $response->body();
        $errorCode = is_array($json) ? ($json['code'] ?? null) : null;
        $redactedMsg = $this->redact("Meilisearch error [{$status}]: {$errorMsg}");

        if ($status === 404 && ($errorCode === 'index_not_found' || str_contains($errorMsg, 'not found'))) {
            throw new MeiliIndexNotFoundException($redactedMsg, $status);
        }

        if ($status >= 400 && $status < 500) {
            throw new MeiliRejectedException($redactedMsg, $status);
        }

        throw new MeiliUnavailableException($redactedMsg, $status);
    }

    public function redact(string $text): string
    {
        $patterns = [];

        if ($this->searchKey !== null && $this->searchKey !== '') {
            $patterns[] = $this->searchKey;
        }
        if ($this->adminKey !== null && $this->adminKey !== '') {
            $patterns[] = $this->adminKey;
        }

        $masterKey = config('search.meili.master_key') ?? ($_SERVER['MEILI_MASTER_KEY'] ?? null);
        if ($masterKey !== null && $masterKey !== '') {
            $patterns[] = $masterKey;
        }

        foreach ($patterns as $pattern) {
            $text = str_replace($pattern, '[REDACTED]', $text);
        }

        // Also redact any Bearer token patterns defensively
        $text = preg_replace('/Bearer\s+[A-Za-z0-9_\-\.!]{16,}/', 'Bearer [REDACTED]', $text);

        return $text;
    }
}
