<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prompts', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('version')->unique();
            $table->string('label', 120);
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->unique()->constrained();
            $table->foreignId('prompt_id')->constrained();
            $table->string('status', 16);
            $table->timestamp('status_at', 3);
            // Goes up by one each time a worker takes the page, a check or a failure holds it, or a person decides about it. Only
            // the newest ticket counts.
            $table->unsignedInteger('ticket')->default(0);
            $table->string('worker', 40)->nullable();
            $table->unsignedTinyInteger('deaths')->default(0)->comment('workers in a row that never finished this step');
            $table->unsignedSmallInteger('drafts_written')->default(0);
            $table->unsignedTinyInteger('score')->nullable();
            $table->string('held_because', 200)->nullable();
            $table->unsignedInteger('revision')->default(0)->comment('the revision that is live, 0 if none');
            $table->unsignedInteger('sent_revision')->default(0)->comment('the last one that was sent, whether or not it arrived');
            $table->char('sent_hash', 64)->nullable()->comment('its text');
            $table->timestamp('live_at', 3)->nullable();
            // Null while the next job hasn't reached the queue yet: pages:rescue looks for it.
            $table->timestamp('job_sent_at', 3)->nullable();
            $table->timestamps(3);

            // The dashboard lists one status at a time, newest first.
            $table->index(['status', 'status_at', 'id']);
        });

        Schema::create('drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->foreignId('prompt_id')->nullable()->constrained();
            $table->string('written_by', 80);
            $table->json('copy');
            $table->unsignedTinyInteger('score')->nullable();
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->unsignedInteger('took_ms')->default(0);
            $table->timestamps(3);
            // Two workers can never both save "draft 2" of a page.
            $table->unique(['page_id', 'number']);
        });

        Schema::create('findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('draft_id')->constrained()->cascadeOnDelete();
            $table->string('check', 40);
            $table->string('level', 16);
            $table->string('field', 40);
            $table->unsignedInteger('at')->default(0);
            $table->unsignedInteger('length')->default(0);
            $table->string('said', 200)->nullable();
            $table->string('should_be', 200)->nullable();
            $table->string('message', 300);
        });

        Schema::create('photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('number');
            $table->string('file', 120)->nullable();
            $table->string('made_by', 80);
            $table->string('wish', 400);
            $table->json('seen')->nullable()->comment('what the second model saw in it');
            $table->string('problem', 200)->nullable()->comment('why it can’t be used, null when it can');
            $table->unsignedInteger('took_ms')->default(0);
            $table->timestamps(3);
            $table->unique(['page_id', 'number']);
        });

        // Pages that read alike share at least one band. Looking a band up needs no scan over all other pages.
        Schema::create('fingerprints', function (Blueprint $table) {
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('band');
            $table->char('hash', 16);
            $table->primary(['page_id', 'band']);
            $table->index(['band', 'hash', 'page_id']);
        });

        Schema::create('publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->foreignId('draft_id')->constrained();
            $table->char('content_hash', 64);
            $table->string('url', 200);
            $table->timestamp('published_at', 3);
            $table->unique(['page_id', 'revision']);
        });

        Schema::create('page_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->string('what', 24);
            $table->string('who', 80)->nullable();
            $table->unsignedInteger('ticket')->default(0);
            $table->json('detail')->nullable();
            $table->timestamp('created_at', 3);
            $table->index(['page_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['page_events', 'publications', 'fingerprints', 'photos', 'findings', 'drafts', 'pages', 'prompts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
