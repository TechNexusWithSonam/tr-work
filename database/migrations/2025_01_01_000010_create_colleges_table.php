<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('colleges', function (Blueprint $table) {
            $table->id();
            $table->integer('centre_code');
            $table->string('college_code', 20);
            $table->string('college_name')->nullable();
            $table->timestamps();

            $table->unique(['centre_code', 'college_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('colleges');
    }
};
