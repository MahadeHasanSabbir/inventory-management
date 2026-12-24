<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocked_ips', function (Blueprint $table) {
            $table->id();
            // One address, or a range as "address/bits".
            $table->string('address', 49)->unique();
            $table->string('reason', 20);
            $table->string('note')->nullable();
            // Null: until someone lifts it.
            $table->timestamp('blocked_until')->nullable()->index();
            $table->foreignId('blocked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_ips');
    }
};
