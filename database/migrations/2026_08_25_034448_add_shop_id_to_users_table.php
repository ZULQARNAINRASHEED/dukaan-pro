<?php


use Illuminate\Database\Migrations\Migration;

use Illuminate\Database\Schema\Blueprint;

use Illuminate\Support\Facades\Schema;


return new class extends Migration

{

    /**
     * Run the migrations.
     *
     */

    public function up(): void

    {

        Schema::table('users', function (Blueprint $table) {

            $table->unsignedBigInteger('shop_id')->nullable()->after('id');

            $table->foreign('shop_id')
                  ->references('id')
                  ->on('shops')
                  ->cascadeOnDelete();

        });

    }


    /**
     * Reverse the migrations.
     *
     */

    public function down(): void

    {

        Schema::table('users', function (Blueprint $table) {

            $table->dropForeign(['shop_id']);

            $table->dropColumn('shop_id');

        });

    }

};
