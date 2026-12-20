<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mêmes tables que la version Python : une base rsvp.db existante est reprise telle quelle
 * (chaque table n'est créée que si elle manque).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->create('rsvps', function (Blueprint $table) {
            $table->id();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->boolean('attending');
            $table->integer('adults')->default(1);
            $table->integer('children')->default(0);
            foreach (['gluten', 'lactose', 'nuts', 'vegetarian', 'vegan'] as $diet) {
                $table->boolean($diet)->default(false);
            }
            $table->text('other_allergies')->nullable();
            $table->text('message')->nullable();
            $table->dateTime('created_at', 6)->nullable();
        });
        $this->create('guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rsvp_id')->index()->constrained('rsvps');
            $table->integer('position')->default(0);
            $table->string('name', 60);
            $table->boolean('is_child')->default(false);
            foreach (['gluten', 'lactose', 'vegetarian', 'vegan', 'no_pork', 'nuts'] as $diet) {
                $table->boolean($diet)->default(false);
            }
            $table->text('note')->nullable();
        });
        $this->create('reply_meta', function (Blueprint $table) {
            $table->foreignId('rsvp_id')->primary()->constrained('rsvps');
            $table->string('edit_token', 64)->unique();
            $table->dateTime('updated_at', 6)->nullable();
        });
        $this->create('settings', function (Blueprint $table) {
            $table->string('key', 50)->primary();
            $table->string('value', 200);
        });
        $this->create('page_texts', function (Blueprint $table) {
            $table->string('key', 50)->primary();
            $table->text('value')->default('');
            $table->dateTime('updated_at', 6)->nullable();
        });
        $this->create('submission_receipts', function (Blueprint $table) {
            $table->string('token', 64)->primary();
        });
        $this->create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('username', 60)->unique();
            $table->string('password_hash', 200);
            $table->string('created_by', 60)->default('');
            $table->dateTime('created_at', 6)->nullable();
        });
    }

    private function create(string $name, Closure $columns): void
    {
        if (! Schema::hasTable($name)) {
            Schema::create($name, $columns);
        }
    }

    public function down(): void
    {
        // Volontairement vide : on ne supprime jamais les réponses des invités.
    }
};
