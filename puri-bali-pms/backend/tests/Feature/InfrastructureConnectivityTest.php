<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InfrastructureConnectivityTest extends TestCase
{
    public function test_mysql_84_innodb_connection_and_utf8mb4_charset(): void
    {
        $row = DB::connection('mysql')->selectOne(
            'SELECT @@default_storage_engine AS engine, @@character_set_database AS charset'
        );

        $this->assertSame('InnoDB', $row->engine);
        $this->assertSame('utf8mb4', $row->charset);
        $this->assertTrue(Schema::hasTable('migrations'));
        $this->assertTrue(Schema::hasTable('system_diagnostics'));
    }

    public function test_redis_connectivity_and_cache_read_write_roundtrip(): void
    {
        $pong = Redis::connection('default')->ping();
        $this->assertNotEmpty($pong);

        $key = 'wave0_test_' . uniqid('', true);
        Cache::store('redis')->put($key, 'verified', 30);
        $this->assertSame('verified', Cache::store('redis')->get($key));
        Cache::store('redis')->forget($key);
    }
}
