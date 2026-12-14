<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\MySqlSuiteTestCase;

final class DistributorConcurrencyMySqlTest extends MySqlSuiteTestCase
{
    private ?string $actorId = null;

    private ?string $roleId = null;

    private ?string $assignmentId = null;

    private array $cookies = [];

    private array $distributorIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicit isolated MySQL test profile.');
        }
        config(['app.key' => 'base64:'.base64_encode(str_repeat('r', 32)), 'cache.default' => 'array']);
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        $this->assertSame('dental_test', config('database.connections.mysql.username'));
        $this->assertSame(0, DB::table('admin_owner_bootstrap')->count(), 'This process race fixture requires an otherwise clean admin schema.');
        $now = now();
        $this->actorId = (string) DB::table('admin_users')->insertGetId([
            'username' => 'f07-race-'.Str::lower(Str::random(12)), 'display_name' => 'F07 race fixture',
            'password_hash' => password_hash('Synthetic race fixture only', PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->roleId = (string) DB::table('admin_roles')->insertGetId([
            'code' => 'fixture-'.Str::lower(Str::random(12)), 'name' => 'Purchasing fixture only',
            'permission_codes' => json_encode(['PERM-05', 'PERM-06', 'F07-API-001', 'F07-API-002', 'F07-API-003', 'F07-API-004'], JSON_THROW_ON_ERROR),
            'version' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->assignmentId = (string) DB::table('admin_role_assignments')->insertGetId([
            'admin_user_id' => $this->actorId, 'role_id' => $this->roleId, 'assigned_by' => $this->actorId,
            'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $handle = app(AdminIdentity::class)->secret();
        $csrf = app(AdminIdentity::class)->secret();
        DB::table('admin_sessions')->insert([
            'handle_hash' => app(AdminIdentity::class)->digest('session', $handle), 'admin_user_id' => $this->actorId,
            'auth_version' => 1, 'stage' => 'active', 'issued_at' => $now, 'last_activity_at' => $now,
            'absolute_expires_at' => $now->copy()->addHours(8), 'mfa_verified_at' => null,
            'revoked_at' => null, 'csrf_state' => Crypt::encryptString($csrf),
        ]);
        $this->cookies = [AdminIdentity::COOKIE => $handle, AdminIdentity::CSRF => $csrf];
    }

    protected function tearDown(): void
    {
        if ($this->actorId !== null && isset($this->app)) {
            DB::transaction(function (): void {
                if ($this->distributorIds !== []) {
                    DB::table('audit_events')->where('subject_type', 'distributor')
                        ->whereIn('subject_id', array_map('intval', $this->distributorIds))->delete();
                    DB::table('distributors')->whereIn('id', $this->distributorIds)->delete();
                }
                DB::table('idempotency_records')->where('actor_scope', 'admin:'.$this->actorId)
                    ->where('operation', 'F07-API-003')->delete();
                DB::table('audit_events')->where('actor_admin_id', $this->actorId)->delete();
                DB::table('admin_sessions')->where('admin_user_id', $this->actorId)->delete();
                DB::table('admin_role_assignments')->where('admin_user_id', $this->actorId)->delete();
                if ($this->roleId !== null) {
                    DB::table('admin_roles')->where('id', $this->roleId)->delete();
                }
                DB::table('admin_users')->where('id', $this->actorId)->delete();
            });
        }
        parent::tearDown();
    }

    public function test_independent_processes_serialize_duplicate_create_patch_and_grant_revocation(): void
    {
        $sameKey = (string) Str::uuid();
        $body = ['legal_name' => 'Same intent fixture', 'contact_details' => null];
        $same = $this->race([$this->worker('POST', '/api/v1/admin/distributors', $body, ['HTTP_IDEMPOTENCY_KEY' => $sameKey]),
            $this->worker('POST', '/api/v1/admin/distributors', $body, ['HTTP_IDEMPOTENCY_KEY' => $sameKey])]);
        $this->assertSame([201, 201], collect($same)->pluck('status')->sort()->values()->all(), json_encode($same, JSON_THROW_ON_ERROR));
        $sameId = (string) $same[0]['body']['data']['id'];
        $this->distributorIds[] = $sameId;
        $this->assertSame($sameId, (string) $same[1]['body']['data']['id']);
        $this->assertSame(1, DB::table('distributors')->where('id', $sameId)->count());
        $this->assertSame(1, DB::table('idempotency_records')->where('actor_scope', 'admin:'.$this->actorId)
            ->where('operation', 'F07-API-003')->where('request_key', strtolower($sameKey))->count());
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'purchasing.distributor_created')->where('subject_id', $sameId)->count());

        $conflictKey = (string) Str::uuid();
        $conflicts = $this->race([$this->worker('POST', '/api/v1/admin/distributors', ['legal_name' => 'Conflict A'], ['HTTP_IDEMPOTENCY_KEY' => $conflictKey]),
            $this->worker('POST', '/api/v1/admin/distributors', ['legal_name' => 'Conflict B'], ['HTTP_IDEMPOTENCY_KEY' => $conflictKey])]);
        $this->assertSame([201, 409], collect($conflicts)->pluck('status')->sort()->values()->all(), json_encode($conflicts, JSON_THROW_ON_ERROR));
        $conflictWinner = collect($conflicts)->firstWhere('status', 201);
        $conflictId = (string) $conflictWinner['body']['data']['id'];
        $this->distributorIds[] = $conflictId;
        $this->assertSame('IDEMPOTENCY_CONFLICT', collect($conflicts)->firstWhere('status', 409)['body']['code']);
        $this->assertSame(1, DB::table('distributors')->where('id', $conflictId)->count());
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'purchasing.distributor_created')->where('subject_id', $conflictId)->count());

        $etag = (string) $conflictWinner['headers']['ETag'];
        $patches = $this->race([$this->worker('PATCH', '/api/v1/admin/distributors/'.$conflictId,
            ['legal_name' => 'Patch A'], ['HTTP_IF_MATCH' => $etag]),
            $this->worker('PATCH', '/api/v1/admin/distributors/'.$conflictId,
                ['legal_name' => 'Patch B'], ['HTTP_IF_MATCH' => $etag])]);
        $this->assertSame([200, 412], collect($patches)->pluck('status')->sort()->values()->all(), json_encode($patches, JSON_THROW_ON_ERROR));
        $this->assertSame(2, (int) DB::table('distributors')->where('id', $conflictId)->value('version'));
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'purchasing.distributor_updated')->where('subject_id', $conflictId)->count());

        $revocationKey = (string) Str::uuid();
        $revocationRace = $this->raceWithGrantRevocation(
            $this->worker('POST', '/api/v1/admin/distributors', ['legal_name' => 'Grant lock fixture'],
                ['HTTP_IDEMPOTENCY_KEY' => $revocationKey], 'grant'),
        );
        $this->assertSame(201, $revocationRace['command']['status'], json_encode($revocationRace, JSON_THROW_ON_ERROR));
        $revokedId = (string) $revocationRace['command']['body']['data']['id'];
        $this->distributorIds[] = $revokedId;
        $this->assertSame(1, $revocationRace['revocation']['updated']);
        $replay = $this->race([$this->worker('POST', '/api/v1/admin/distributors', ['legal_name' => 'Grant lock fixture'],
            ['HTTP_IDEMPOTENCY_KEY' => $revocationKey])]);
        $this->assertSame(403, $replay[0]['status']);
        $this->assertSame(1, DB::table('distributors')->where('id', $revokedId)->count());
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'purchasing.distributor_created')->where('subject_id', $revokedId)->count());
    }

    private function worker(string $method, string $path, array $body, array $headers = [], string $barrier = 'session'): array
    {
        return ['method' => $method, 'path' => $path, 'body' => $body, 'headers' => $headers,
            'cookies' => $this->cookies, 'csrf' => $this->cookies[AdminIdentity::CSRF], 'barrier_point' => $barrier];
    }

    private function race(array $requests): array
    {
        $workers = $this->startWorkers($requests);
        file_put_contents($workers['barrierPath'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);

        return $this->collectWorkers($workers);
    }

    private function raceWithGrantRevocation(array $request): array
    {
        $workers = $this->startWorkers([$request], 'grant');
        $this->waitForMarkers($workers['barrierPath'], '1.grant', 1);
        $started = $workers['barrierPath'].DIRECTORY_SEPARATOR.'revocation-started';
        $process = proc_open([PHP_BINARY, __DIR__.'/../Support/distributor_grant_revoker.php', $this->assignmentId, $this->actorId, $started],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
        $this->assertIsResource($process);
        fclose($pipes[0]);
        $this->waitForMarkers($workers['barrierPath'], 'revocation-started', 1);
        usleep(200_000);
        $state = proc_get_status($process);
        $this->assertTrue($state['running'], 'Revocation waits for the operation grant row lock.');
        file_put_contents($workers['barrierPath'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
        $command = $this->collectWorkers($workers)[0];
        $revocationOutput = stream_get_contents($pipes[1]);
        $revocationError = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        $this->assertSame(0, $exit, $revocationError);

        return ['command' => $command, 'revocation' => json_decode($revocationOutput, true, flags: JSON_THROW_ON_ERROR)];
    }

    private function startWorkers(array $requests, string $barrier = 'session'): array
    {
        if (! function_exists('proc_open')) {
            $this->fail('Independent PHP processes are required for F07 concurrency evidence.');
        }
        $input = sys_get_temp_dir().DIRECTORY_SEPARATOR.'f07-distributor-input-'.bin2hex(random_bytes(8)).'.json';
        $barrierPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'f07-distributor-barrier-'.bin2hex(random_bytes(8));
        mkdir($barrierPath);
        file_put_contents($input, json_encode(['workers' => array_combine(range(1, count($requests)), $requests)], JSON_THROW_ON_ERROR));
        $processes = [];
        $pipes = [];
        foreach (array_keys($requests) as $index => $_) {
            $id = $index + 1;
            $process = proc_open([PHP_BINARY, __DIR__.'/../Support/distributor_worker.php', $input, $barrierPath, (string) $id],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $workerPipes, dirname(__DIR__, 2));
            $this->assertIsResource($process);
            fclose($workerPipes[0]);
            $processes[$id] = $process;
            $pipes[$id] = $workerPipes;
        }
        try {
            $this->waitForMarkers($barrierPath, '*.'.$barrier, count($requests), true);
        } catch (\Throwable $exception) {
            file_put_contents($barrierPath.DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
            $this->releaseWorkers(compact('input', 'barrierPath', 'processes', 'pipes'));
            throw $exception;
        }

        return compact('input', 'barrierPath', 'processes', 'pipes');
    }

    private function waitForMarkers(string $directory, string $pattern, int $count, bool $glob = false): void
    {
        $deadline = microtime(true) + 30;
        do {
            $matches = $glob ? (glob($directory.DIRECTORY_SEPARATOR.$pattern) ?: [])
                : (is_file($directory.DIRECTORY_SEPARATOR.$pattern) ? [$pattern] : []);
            if (count($matches) >= $count) {
                return;
            }
            usleep(1000);
        } while (microtime(true) < $deadline);
        $this->fail('Independent process did not reach its MySQL synchronization barrier: '.$pattern);
    }

    private function collectWorkers(array $workers): array
    {
        $results = [];
        try {
            foreach ($workers['processes'] as $id => $process) {
                $stdout = stream_get_contents($workers['pipes'][$id][1]);
                $stderr = stream_get_contents($workers['pipes'][$id][2]);
                fclose($workers['pipes'][$id][1]);
                fclose($workers['pipes'][$id][2]);
                $exit = proc_close($process);
                $this->assertSame(0, $exit, 'Worker '.$id.' failed: '.$stderr.' '.$stdout);
                $results[] = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
            }
        } finally {
            @unlink($workers['input']);
            foreach (glob($workers['barrierPath'].DIRECTORY_SEPARATOR.'*') ?: [] as $path) {
                @unlink($path);
            }
            @rmdir($workers['barrierPath']);
        }

        return $results;
    }

    private function releaseWorkers(array $workers): void
    {
        foreach ($workers['processes'] as $id => $process) {
            stream_get_contents($workers['pipes'][$id][1]);
            stream_get_contents($workers['pipes'][$id][2]);
            fclose($workers['pipes'][$id][1]);
            fclose($workers['pipes'][$id][2]);
            proc_close($process);
        }
        @unlink($workers['input']);
        foreach (glob($workers['barrierPath'].DIRECTORY_SEPARATOR.'*') ?: [] as $path) {
            @unlink($path);
        }
        @rmdir($workers['barrierPath']);
    }
}
