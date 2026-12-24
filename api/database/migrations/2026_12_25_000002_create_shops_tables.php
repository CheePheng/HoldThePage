<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The fact sheet of every shop. One fact lives in one place: a price belongs to a machine size or a service, never to a
 * sentence, so a draft can be compared with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('website', 120);
            $table->timestamps();
        });

        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained();
            $table->string('slug', 80)->unique();
            $table->string('name', 80);
            $table->string('town', 60);
            $table->string('street', 120);
            $table->string('nearby', 120);
            $table->string('phone', 20);
            $table->unsignedSmallInteger('opens_at')->comment('minutes after midnight');
            $table->unsignedSmallInteger('closes_at')->comment('minutes after midnight, 1440 is midnight');
            $table->unsignedTinyInteger('wash_minutes');
            $table->unsignedTinyInteger('dryers');
            $table->unsignedTinyInteger('dryer_minutes')->comment('minutes of drying for RM 1');
            $table->unsignedTinyInteger('parking_bays');
            $table->boolean('wifi');
            $table->boolean('takes_cards');
            $table->boolean('takes_ewallet');
            $table->string('cat_name', 40);
            $table->string('cat_coat', 60);
            $table->string('anything_else', 200)->nullable()->comment('the last field of the form that every manager filled in');
            $table->string('client_note', 200)->nullable()->comment('what the client answered when we asked about a missing fact');
            $table->timestamps();
        });

        Schema::create('washers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('kg');
            $table->unsignedTinyInteger('how_many');
            $table->unsignedInteger('price_sen')->nullable()->comment('empty when the client forgot it');
            $table->unique(['shop_id', 'kg']);
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 60);
            $table->string('unit', 40);
        });

        Schema::create('service_shop', function (Blueprint $table) {
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained();
            $table->unsignedInteger('price_sen');
            $table->primary(['shop_id', 'service_id']);
        });
    }

    public function down(): void
    {
        foreach (['service_shop', 'services', 'washers', 'shops', 'clients'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
