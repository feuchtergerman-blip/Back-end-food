<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateRestaurantTagsTable extends Migration
{
    public function up()
    {
        Schema::create('restaurant_tags', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('restaurant_id');
            $table->string('name', 30);
            $table->timestamps();

            $table->foreign('restaurant_id')
                  ->references('id')
                  ->on('restaurants')
                  ->onDelete('cascade');

            $table->unique(['restaurant_id', 'name']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('restaurant_tags');
    }
}
