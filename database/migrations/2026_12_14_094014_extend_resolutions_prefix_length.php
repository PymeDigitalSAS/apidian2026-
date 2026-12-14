<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class ExtendResolutionsPrefixLength extends Migration
{
    /**
     * Prefijos ERP como CGPND (5) no caben en char(4).
     */
    public function up()
    {
        Schema::table('resolutions', function (Blueprint $table) {
            $table->string('prefix', 10)->nullable()->change();
        });
    }

    public function down()
    {
        Schema::table('resolutions', function (Blueprint $table) {
            $table->char('prefix', 4)->nullable()->change();
        });
    }
}
