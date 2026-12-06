<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('waffle.storage.connection');
    }

    public function up(): void
    {
        Schema::create('waffle_events', function (Blueprint $table) {
            $table->id();
            $table->timestamp('created_at')->index();
            $table->string('ip', 45)->index();              // IP asli klien (lihat client_ip)
            $table->string('remote_ip', 45)->nullable();   // koneksi langsung (proxy/CDN bila ada)
            $table->string('ip_source', 32)->nullable();   // remote_addr | x-forwarded-for | cf-connecting-ip | spoofed ...
            $table->string('method', 10);
            $table->string('path', 2048);
            $table->string('action', 16)->index();   // flag | block | ban | error | oversize
            $table->string('mode', 16);              // shadow | enforce
            $table->string('would', 16)->nullable(); // pada shadow: block | ban bila mode enforce
            $table->string('class', 32)->nullable()->index();
            $table->unsignedSmallInteger('score')->default(0);
            $table->json('findings');                // [{location, param, class, score, rules, value}]
            $table->string('user_agent', 512)->nullable();
            $table->float('reputation')->default(0);
        });

        Schema::create('waffle_bans', function (Blueprint $table) {
            $table->id();
            $table->string('ip', 64)->index();              // IPv4, jaringan IPv6 /64, atau CIDR
            $table->string('reason', 255);
            $table->string('source', 16);            // auto | manual
            $table->unsignedInteger('offense')->default(1);
            $table->timestamp('expires_at')->nullable()->index(); // null = permanen
            $table->timestamp('lifted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('waffle_settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->json('value');
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waffle_settings');
        Schema::dropIfExists('waffle_bans');
        Schema::dropIfExists('waffle_events');
    }
};
