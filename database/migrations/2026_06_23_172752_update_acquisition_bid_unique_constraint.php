<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration

{

    public function up(): void

    {

        Schema::table('acquisition_bids', function (Blueprint $table) {

            $table->dropUnique('acquisition_bids_course_bidding_unique');

            $table->unique(

                ['course_id', 'bidding_firm_id', 'target_firm_id'],

                'acquisition_bids_course_bidding_target_unique'

            );

        });

    }

    public function down(): void

    {

        Schema::table('acquisition_bids', function (Blueprint $table) {

            $table->dropUnique('acquisition_bids_course_bidding_target_unique');

            $table->unique(

                ['course_id', 'bidding_firm_id'],

                'acquisition_bids_course_bidding_unique'

            );

        });

    }

};
