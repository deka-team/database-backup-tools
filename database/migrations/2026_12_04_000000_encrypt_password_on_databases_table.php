<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('databases', function (Blueprint $table) {
            $table->text('password')->nullable()->change();
        });

        DB::table('databases')
            ->whereNotNull('password')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    if ($this->decrypt($row->password) !== null) {
                        continue;
                    }

                    DB::table('databases')
                        ->where('id', $row->id)
                        ->update(['password' => Crypt::encryptString($row->password)]);
                }
            }, 'id');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('databases')
            ->whereNotNull('password')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $plain = $this->decrypt($row->password);

                    if ($plain === null) {
                        continue;
                    }

                    DB::table('databases')
                        ->where('id', $row->id)
                        ->update(['password' => $plain]);
                }
            }, 'id');

        Schema::table('databases', function (Blueprint $table) {
            $table->string('password')->nullable()->change();
        });
    }

    /**
     * Decrypt a stored value, or return null when it is not an encrypted payload.
     */
    private function decrypt(string $value): ?string
    {
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }
};
