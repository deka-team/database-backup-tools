<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

class Database extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'name',
        'database',
        'host',
        'username',
        'password',
        'is_active',
        'is_selective',
        'tables',
        'views',
        'backup_filter_enabled',
        'backup_filters',
        'meta',
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'is_active' => 'bool',
        'is_selective' => 'bool',
        'backup_filter_enabled' => 'bool',
        'tables' => 'json',
        'views' => 'json',
        'backup_filters' => 'json',
        'meta' => 'json',
        'password' => 'encrypted',
    ];

    public function scopeActive(Builder $query)
    {
        $query->where('is_active', true);
    }

    public function getHost(): string
    {
        $dbHostAndPort = parse_url($this->host);

        return ($dbHostAndPort['host'] ?? $dbHostAndPort['path']) ?: "127.0.0.1";
    }

    public function getPort(): int
    {
        $dbHostAndPort = parse_url($this->host);

        return (int) ($dbHostAndPort['port'] ?? 3306);
    }

    public function hasOwnCredentials(): bool
    {
        return filled($this->host) && filled($this->username) && filled($this->password);
    }

    public function testConnection(): bool
    {
        if (! $this->hasOwnCredentials()) {
            return false;
        }

        $host = $this->getHost();
        $port = $this->getPort();
        $database = $this->database;
        $username = $this->username;
        $password = $this->password;

        try {
            $config = [
                'driver'    => 'mysql',
                'host'      => $host,
                'port'      => $port,
                'database'  => $database,
                'username'  => $username,
                'password'  => $password,
            ];

            Config::set('database.connections.temp', $config);
            DB::connection('temp')->getPdo();

            return true;
        } catch (\Exception $e) {
            return false;
        } finally {
            // Clean up the temporary connection
            DB::purge('temp');
        }
    }

    public function latestBackupUrl(): Attribute
    {
        return Attribute::make(
            get: fn () => optional($this->backups->sortByDesc('created_at')->first())->url,
        );
    }

    public function backups(): HasMany
    {
        return $this->hasMany(Backup::class);
    }
}
